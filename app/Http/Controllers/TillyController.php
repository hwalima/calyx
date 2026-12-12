<?php

namespace App\Http\Controllers;

use App\Services\AiService;
use App\Services\AiInsightService;
use App\Services\TillyService;
use Exception;
use Illuminate\Http\Request;

class TillyController extends Controller
{
    public function __construct(private TillyService $tilly)
    {
    }

    public function ask(Request $request)
    {
        $user = auth()->user();
        if (!TillyService::availableFor($user)) {
            return response()->json(['status' => false, 'message' => __('Tilly is not available right now.')], 403);
        }

        $data = $request->validate([
            'question' => 'required|string|max:1000',
            'history' => 'nullable|array|max:20',
            'history.*.role' => 'required|in:user,assistant',
            'history.*.content' => 'required|string|max:4000',
        ]);

        $messages = [['role' => 'system', 'content' => $this->tilly->systemPrompt($user)]];
        foreach (array_slice($data['history'] ?? [], -12) as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $data['question']];

        try {
            $answer = app(AiService::class)->chat($messages, ['max_tokens' => min(1000, (int) getOption('ai_max_tokens', 1500)), 'temperature' => 0.4]);
            return response()->json(['status' => true, 'text' => $answer, 'html' => app(AiInsightService::class)->toHtml($answer)]);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
