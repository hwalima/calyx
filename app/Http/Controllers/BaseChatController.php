<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Services\ChatService;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;

/**
 * Chat screens shared by owners and tenants. Each side only sets $area ("owner" or
 * "tenant"), which picks the layout and the route names.
 */
abstract class BaseChatController extends Controller
{
    use ResponseTrait;

    protected string $area = 'owner';
    protected ChatService $chatService;

    public function __construct()
    {
        $this->chatService = new ChatService();
    }

    public function index(Request $request)
    {
        $this->chatService->touchPresence();
        $contacts = $this->chatService->contacts();
        $active = $contacts->firstWhere('id', (int) $request->get('receiver_id'));

        return view('chats.index', [
            'title' => __('Chats'),
            'pageTitle' => __('Chats'),
            'activeMessage' => 'active',
            'area' => $this->area,
            'contacts' => $contacts,
            'activeId' => $active->id ?? null,
            'limits' => [
                'image' => ChatService::IMAGE_MAX_KB * 1024,
                'file' => ChatService::FILE_MAX_KB * 1024,
                'audio' => ChatService::AUDIO_MAX_KB * 1024,
                'fileTypes' => '.' . str_replace(',', ',.', ChatService::FILE_MIMES),
            ],
        ]);
    }

    /** The latest page of a conversation, or an older page when before_id is given. */
    public function thread(Request $request)
    {
        $contact = $this->chatService->contact((int) $request->receiver_id);
        if (!$contact) {
            return $this->error([], __('That conversation is not available.'));
        }
        $page = $this->chatService->messages($contact->id, (int) $request->before_id ?: null);
        $this->chatService->markSeen($contact->id);

        return $this->success([
            'html' => $this->renderMessages($page['chats']),
            'has_more' => $page['has_more'],
            'first_id' => (int) optional($page['chats']->first())->id,
            'last_id' => (int) optional($page['chats']->last())->id,
            'seen_up_to' => $this->chatService->seenUpTo($contact->id),
            'presence' => $contact->presence,
            'total_unread' => $this->chatService->totalUnread(),
        ]);
    }

    /** New messages since after_id in the open chat, plus a fresh contact list. */
    public function poll(Request $request)
    {
        $this->chatService->touchPresence();
        $response = [];

        $contact = $request->receiver_id ? $this->chatService->contact((int) $request->receiver_id) : null;
        if ($contact) {
            $page = $this->chatService->messages($contact->id, null, (int) $request->after_id);
            if ($page['chats']->isNotEmpty()) {
                $this->chatService->markSeen($contact->id);
            }
            $response['html'] = $page['chats']->isNotEmpty() ? $this->renderMessages($page['chats'], $request->last_day) : '';
            $response['last_id'] = (int) optional($page['chats']->last())->id;
            $response['seen_up_to'] = $this->chatService->seenUpTo($contact->id);
            $response['presence'] = $contact->presence;
        }

        // Unread counts change after markSeen, so build the list afresh.
        $service = new ChatService();
        $response['contacts'] = View::make('chats.contacts', ['contacts' => $service->contacts(), 'activeId' => $contact->id ?? null])->render();
        $response['total_unread'] = $service->totalUnread();

        return $this->success($response);
    }

    public function send(Request $request)
    {
        try {
            $chat = $this->chatService->send($request);
        } catch (ValidationException $e) {
            return $this->error([], collect($e->errors())->flatten()->first());
        } catch (Exception $e) {
            return $this->error([], $e->getMessage());
        }

        return $this->success([
            'html' => $this->renderMessages(collect([$chat]), $request->last_day),
            'id' => $chat->id,
        ]);
    }

    /** A photo or document, only for the two people in the conversation. */
    public function attachment(Request $request, $id)
    {
        $chat = $this->chatService->attachment((int) $id);
        if (!$chat || !Storage::disk('local')->exists($chat->file_path)) {
            abort(404);
        }
        $inline = in_array($chat->type, [Chat::TYPE_IMAGE, Chat::TYPE_AUDIO], true) && !$request->boolean('download');
        $headers = [
            'Content-Type' => $chat->file_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $path = Storage::disk('local')->path($chat->file_path);
        $name = $chat->file_name ?: basename($chat->file_path);

        return $inline
            ? response()->file($path, $headers + ['Content-Disposition' => 'inline; filename="' . addslashes($name) . '"'])
            : response()->download($path, $name, $headers);
    }

    protected function renderMessages($chats, ?string $lastDay = null): string
    {
        return View::make('chats.messages', [
            'chats' => $chats,
            'area' => $this->area,
            'lastDay' => $lastDay,
        ])->render();
    }
}
