<?php

namespace App\Services;

use App\Models\Setting;
use Exception;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Talks to an OpenAI-compatible chat API (NVIDIA, OpenAI, OpenRouter, Groq or a custom endpoint).
 * Provider, model and key are chosen by the admin under Settings > AI. The key is stored encrypted.
 */
class AiService
{
    public const PROVIDERS = [
        'nvidia' => [
            'name' => 'NVIDIA',
            'base_url' => 'https://integrate.api.nvidia.com/v1',
            'default_model' => 'nvidia/nemotron-3-ultra-550b-a55b',
            'key_hint' => 'nvapi-…',
        ],
        'openai' => [
            'name' => 'OpenAI',
            'base_url' => 'https://api.openai.com/v1',
            'default_model' => '',
            'key_hint' => 'sk-…',
        ],
        'openrouter' => [
            'name' => 'OpenRouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'default_model' => '',
            'key_hint' => 'sk-or-…',
        ],
        'groq' => [
            'name' => 'Groq',
            'base_url' => 'https://api.groq.com/openai/v1',
            'default_model' => '',
            'key_hint' => 'gsk_…',
        ],
        'custom' => [
            'name' => 'Other (OpenAI-compatible)',
            'base_url' => '',
            'default_model' => '',
            'key_hint' => '',
        ],
    ];

    public static function provider(): string
    {
        $provider = getOption('ai_provider', 'nvidia');
        return array_key_exists($provider, self::PROVIDERS) ? $provider : 'nvidia';
    }

    public static function baseUrl(?string $provider = null, ?string $custom = null): string
    {
        $provider = $provider ?: self::provider();
        $url = $provider === 'custom'
            ? ($custom ?? getOption('ai_base_url', ''))
            : self::PROVIDERS[$provider]['base_url'];
        return rtrim((string) $url, '/');
    }

    public static function model(): string
    {
        return (string) getOption('ai_model', self::PROVIDERS[self::provider()]['default_model']);
    }

    public static function apiKey(): string
    {
        $stored = getOption('ai_api_key', '');
        if (!$stored) {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (Exception $e) {
            return '';
        }
    }

    public static function hasKey(): bool
    {
        return self::apiKey() !== '';
    }

    /** Last four characters only, for showing which key is saved. */
    public static function maskedKey(): string
    {
        $key = self::apiKey();
        return $key === '' ? '' : '••••' . substr($key, -4);
    }

    public static function isEnabled(): bool
    {
        return (int) getOption('ai_enabled', 0) === 1;
    }

    public static function isReady(): bool
    {
        return self::isEnabled() && self::hasKey() && self::model() !== '' && self::baseUrl() !== '';
    }

    public static function saveKey(?string $plain): void
    {
        $option = Setting::firstOrCreate(['option_key' => 'ai_api_key']);
        $option->option_value = $plain ? Crypt::encryptString(trim($plain)) : '';
        $option->save();
    }

    /**
     * Model ids the provider offers, sorted. Chat models first is not something every
     * provider exposes, so this returns everything and the admin picks.
     */
    public function listModels(string $provider, string $baseUrl, string $key): array
    {
        $request = Http::timeout(20)->acceptJson();
        if ($key !== '') {
            $request = $request->withToken($key);
        }
        $response = $request->get($baseUrl . '/models');
        if (!$response->successful()) {
            throw new Exception($this->errorMessage($response));
        }
        $ids = collect($response->json('data', []))->pluck('id')->filter()->unique()->sort()->values()->all();
        if (!$ids) {
            throw new Exception(__('The provider returned no models.'));
        }
        return $ids;
    }

    /**
     * Send a conversation and return the reply text.
     *
     * @param array $messages [['role' => 'system'|'user'|'assistant', 'content' => '...'], ...]
     */
    public function chat(array $messages, array $options = []): string
    {
        if (!self::isReady()) {
            throw new Exception(__('AI is not set up yet. An administrator can turn it on under Settings > AI.'));
        }

        @set_time_limit(180);

        $response = Http::timeout($options['timeout'] ?? 150)
            ->connectTimeout(15)
            ->acceptJson()
            ->withToken(self::apiKey())
            ->post(self::baseUrl() . '/chat/completions', [
                'model' => $options['model'] ?? self::model(),
                'messages' => $messages,
                'temperature' => $options['temperature'] ?? 0.3,
                'max_tokens' => $options['max_tokens'] ?? (int) getOption('ai_max_tokens', 1500),
                'stream' => false,
            ]);

        if (!$response->successful()) {
            throw new Exception($this->errorMessage($response));
        }

        $content = (string) $response->json('choices.0.message.content', '');
        // Reasoning models may include their working; only the answer is shown.
        $content = trim(preg_replace('/<think>.*?<\/think>/is', '', $content));
        if ($content === '') {
            throw new Exception(__('The AI returned an empty answer. Try again, or raise the answer length in Settings > AI.'));
        }
        return $content;
    }

    private function errorMessage($response): string
    {
        $detail = $response->json('error.message')
            ?? $response->json('detail')
            ?? $response->json('message')
            ?? $response->json('error');
        if (is_array($detail)) {
            $detail = json_encode($detail);
        }
        $status = $response->status();
        $hint = match (true) {
            $status === 401, $status === 403 => __('The provider rejected the API key.'),
            $status === 404 => __('The provider could not find that model or address.'),
            $status === 429 => __('The provider is rate limiting requests. Wait a minute and try again.'),
            $status >= 500 => __('The provider had a problem answering. Try again shortly.'),
            default => __('The AI request failed.'),
        };
        return trim($hint . ' ' . ($detail ? '(' . \Illuminate\Support\Str::limit(strip_tags((string) $detail), 200) . ')' : "($status)"));
    }
}
