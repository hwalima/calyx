<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AiService;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiSettingController extends Controller
{
    use ResponseTrait;

    public function index()
    {
        $data['pageTitle'] = __('AI Setting');
        $data['subAiSettingActiveClass'] = 'active';
        $data['providers'] = AiService::PROVIDERS;
        $data['provider'] = AiService::provider();
        $data['model'] = AiService::model();
        $data['baseUrl'] = getOption('ai_base_url', '');
        $data['maskedKey'] = AiService::maskedKey();
        $data['enabled'] = AiService::isEnabled();
        $data['maxTokens'] = (int) getOption('ai_max_tokens', 1500);
        return view('admin.setting.ai-setting', $data);
    }

    public function update(Request $request)
    {
        $request->validate([
            'ai_provider' => ['required', Rule::in(array_keys(AiService::PROVIDERS))],
            'ai_model' => 'required|string|max:191',
            'ai_base_url' => 'nullable|required_if:ai_provider,custom|url|max:191',
            'ai_api_key' => 'nullable|string|max:500',
            'ai_max_tokens' => 'nullable|integer|min:200|max:8000',
        ]);

        $values = [
            'ai_enabled' => $request->boolean('ai_enabled') ? 1 : 0,
            'ai_provider' => $request->ai_provider,
            'ai_model' => trim($request->ai_model),
            'ai_base_url' => $request->ai_provider === 'custom' ? rtrim($request->ai_base_url, '/') : '',
            'ai_max_tokens' => $request->ai_max_tokens ?: 1500,
        ];
        foreach ($values as $key => $value) {
            $option = Setting::firstOrCreate(['option_key' => $key]);
            $option->option_value = $value;
            $option->save();
        }

        // A blank key field keeps the saved key; "remove" clears it.
        if ($request->boolean('ai_remove_key')) {
            AiService::saveKey(null);
        } elseif (filled($request->ai_api_key)) {
            AiService::saveKey($request->ai_api_key);
        }

        return redirect()->route('admin.setting.ai.setting')->with('success', __('AI settings saved'));
    }

    /** Fetch the provider's model list, using the key typed in the form or the saved one. */
    public function models(Request $request)
    {
        $request->validate([
            'provider' => ['required', Rule::in(array_keys(AiService::PROVIDERS))],
            'base_url' => 'nullable|url',
        ]);
        $baseUrl = AiService::baseUrl($request->provider, $request->base_url);
        if ($baseUrl === '') {
            return $this->error([], __('Enter the API address first.'));
        }
        $key = filled($request->api_key) ? trim($request->api_key) : AiService::apiKey();

        try {
            $models = (new AiService())->listModels($request->provider, $baseUrl, $key);
            return $this->success(['models' => $models], trans_choice(':count model found|:count models found', count($models)));
        } catch (Exception $e) {
            return $this->error([], $e->getMessage());
        }
    }

    /** Send a short prompt with the saved settings to prove they work. */
    public function test()
    {
        try {
            $started = microtime(true);
            $reply = (new AiService())->chat([
                ['role' => 'system', 'content' => 'You are a connection check. Answer in one short sentence.'],
                ['role' => 'user', 'content' => 'Say that the Calyx AI connection works.'],
            ], ['max_tokens' => 400, 'timeout' => 90]);
            $seconds = round(microtime(true) - $started, 1);
            return $this->success(['reply' => $reply, 'seconds' => $seconds], __('Connected in :s seconds', ['s' => $seconds]));
        } catch (Exception $e) {
            return $this->error([], $e->getMessage());
        }
    }
}
