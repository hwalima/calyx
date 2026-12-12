<?php

namespace App\Http\Controllers;

use App\Services\AiInsightService;
use App\Services\AiService;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Http\Request;

/**
 * AI Insights for the owner portal (their portfolio) and the admin portal (the whole platform).
 */
class AiInsightController extends Controller
{
    use ResponseTrait;

    public function __construct(private AiInsightService $insights, private AiService $ai)
    {
    }

    public function index()
    {
        [$scope, $id] = $this->scope();
        $data['pageTitle'] = __('AI Insights');
        $data['scope'] = $scope;
        $data['ready'] = AiService::isReady();
        $data['model'] = AiService::model();
        $data['providerName'] = AiService::PROVIDERS[AiService::provider()]['name'];
        $data['report'] = $this->insights->cached($scope, $id);
        $data['suggestions'] = $this->insights->suggestions($scope);
        $data['routes'] = [
            'report' => route($scope . '.ai.report'),
            'ask' => route($scope . '.ai.ask'),
        ];
        $data['navAiActiveClass'] = 'mm-active';
        return view($scope . '.ai.insights', $data);
    }

    public function report(Request $request)
    {
        [$scope, $id] = $this->scope();
        if (!$request->boolean('refresh') && ($cached = $this->insights->cached($scope, $id))) {
            return $this->success($cached, __('Report loaded'));
        }

        try {
            $snapshot = $this->snapshot($scope, $id);
            $markdown = $this->ai->chat([
                ['role' => 'system', 'content' => $this->insights->systemPrompt($scope, $snapshot)],
                ['role' => 'user', 'content' => $this->insights->reportPrompt($scope)],
            ]);
            $report = [
                'html' => $this->insights->toHtml($markdown),
                'generated_at' => now()->toIso8601String(),
                'generated_human' => now()->format('j M Y, H:i'),
            ];
            $this->insights->remember($scope, $id, $report);
            return $this->success($report, __('Report updated'));
        } catch (Exception $e) {
            return $this->error([], $e->getMessage());
        }
    }

    public function ask(Request $request)
    {
        $request->validate([
            'question' => 'required|string|max:1000',
            'history' => 'nullable|array|max:12',
            'history.*.role' => 'required_with:history|in:user,assistant',
            'history.*.content' => 'required_with:history|string|max:4000',
        ]);
        [$scope, $id] = $this->scope();

        try {
            $messages = [['role' => 'system', 'content' => $this->insights->systemPrompt($scope, $this->snapshot($scope, $id))]];
            foreach ($request->input('history', []) as $turn) {
                $messages[] = ['role' => $turn['role'], 'content' => $turn['content']];
            }
            $messages[] = ['role' => 'user', 'content' => $request->question];

            $markdown = $this->ai->chat($messages, ['max_tokens' => min((int) getOption('ai_max_tokens', 1500), 1200)]);
            return $this->success(['html' => $this->insights->toHtml($markdown), 'text' => $markdown], __('Answered'));
        } catch (Exception $e) {
            return $this->error([], $e->getMessage());
        }
    }

    /** @return array{0: string, 1: int} */
    private function scope(): array
    {
        $user = auth()->user();
        if (request()->routeIs('admin.*')) {
            abort_unless($user->role == USER_ROLE_ADMIN, 403);
            return ['admin', 0];
        }
        abort_unless(in_array($user->role, [USER_ROLE_OWNER, USER_ROLE_TEAM_MEMBER]), 403);
        abort_if($user->role == USER_ROLE_TEAM_MEMBER && !$user->can('Manage Report'), 403);
        return ['owner', (int) getOwnerUserId()];
    }

    private function snapshot(string $scope, int $id): array
    {
        return $scope === 'admin' ? $this->insights->adminSnapshot() : $this->insights->ownerSnapshot($id);
    }
}
