<?php

namespace App\Services;

use App\Models\FileManager;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketTopic;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tickets: questions and problems a tenant raises with their landlord.
 *
 * Who sees what:
 *  - a tenant sees only the tickets they opened themselves;
 *  - an owner and their team see every ticket of that owner;
 *  - a maintainer sees the owner's tickets for the properties they look after.
 * Every read and write goes through visible(), so an id from the browser can never reach someone else's ticket.
 */
class TicketService
{
    use ResponseTrait;

    public const PER_PAGE = 20;

    /* ------------------------------------------------------------------ access */

    public function role(): int
    {
        return (int) auth()->user()->role;
    }

    public function isTenant(): bool
    {
        return $this->role() === USER_ROLE_TENANT;
    }

    public function isMaintainer(): bool
    {
        return $this->role() === USER_ROLE_MAINTAINER;
    }

    /** Owner, team member or maintainer: the people who answer tickets. */
    public function isLandlordSide(): bool
    {
        return !$this->isTenant();
    }

    public function area(): string
    {
        return match ($this->role()) {
            USER_ROLE_TENANT => 'tenant',
            USER_ROLE_MAINTAINER => 'maintainer',
            default => 'owner',
        };
    }

    public function maintainerPropertyIds(): array
    {
        return DB::table('properties')->where('maintainer_id', auth()->id())->whereNull('deleted_at')->pluck('id')->all();
    }

    public function visible(): Builder
    {
        $query = Ticket::query()->where('tickets.owner_user_id', getOwnerUserId());
        if ($this->isTenant()) {
            $query->where('tickets.user_id', auth()->id());
        } elseif ($this->isMaintainer()) {
            $query->whereIn('tickets.property_id', $this->maintainerPropertyIds());
        }
        return $query;
    }

    public function find($id): Ticket
    {
        return $this->visible()->with(['user', 'topic', 'property:id,name', 'unit:id,unit_name', 'attachments'])->findOrFail((int) $id);
    }

    /* ------------------------------------------------------------------ lists */

    /** Filter groups shown as tabs on the list page. */
    public static function filters(bool $landlord): array
    {
        $filters = [
            'active' => __('Active'),
            'waiting' => $landlord ? __('Needs reply') : __('Awaiting landlord'),
            'progress' => __('In progress'),
            'resolved' => __('Resolved'),
            'closed' => __('Closed'),
            'all' => __('All'),
        ];
        return $filters;
    }

    private function applyFilter(Builder $query, string $filter): Builder
    {
        $active = [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN, TICKET_STATUS_INPROGRESS];
        return match ($filter) {
            'active' => $query->whereIn('tickets.status', $active),
            'waiting' => $query->whereIn('tickets.status', $active)->where(function ($q) {
                $q->whereNull('tickets.last_reply_user_id')->orWhereColumn('tickets.last_reply_user_id', 'tickets.user_id');
            }),
            'progress' => $query->where('tickets.status', TICKET_STATUS_INPROGRESS),
            'resolved' => $query->where('tickets.status', TICKET_STATUS_RESOLVED),
            'closed' => $query->where('tickets.status', TICKET_STATUS_CLOSE),
            default => $query,
        };
    }

    public function counts(): array
    {
        $out = [];
        foreach (array_keys(self::filters(true)) as $key) {
            $out[$key] = $this->applyFilter($this->visible(), $key)->count();
        }
        return $out;
    }

    public function list($request)
    {
        $filter = array_key_exists((string) $request->get('filter'), self::filters(true)) ? $request->get('filter') : 'active';
        $search = trim((string) $request->get('q'));

        $query = $this->applyFilter($this->visible(), $filter)
            ->with(['user:id,first_name,last_name,role', 'topic', 'property:id,name', 'unit:id,unit_name'])
            ->withCount('attachments')
            ->when($request->filled('property_id') && !$this->isTenant(), fn ($q) => $q->where('tickets.property_id', (int) $request->property_id))
            ->when($request->filled('priority'), fn ($q) => $q->where('tickets.priority', (int) $request->priority))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';
                $q->where(function ($q) use ($like, $search) {
                    $q->where('tickets.title', 'like', $like)
                        ->orWhere('tickets.details', 'like', $like)
                        ->orWhere('tickets.ticket_no', 'like', '%' . ltrim($search, '#0') . '%')
                        ->orWhereHas('user', fn ($u) => $u->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', $like));
                });
            })
            ->orderByRaw('CASE WHEN tickets.status IN (?, ?, ?) THEN 0 ELSE 1 END', [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN, TICKET_STATUS_INPROGRESS])
            ->orderByDesc('tickets.priority')
            ->orderByDesc(DB::raw('COALESCE(tickets.last_activity_at, tickets.created_at)'));

        if ($filter === 'resolved' || $filter === 'closed' || $filter === 'all') {
            $query->reorder()->orderByDesc(DB::raw('COALESCE(tickets.last_activity_at, tickets.created_at)'));
        }

        return [$query->paginate(self::PER_PAGE)->withQueryString(), $filter, $search];
    }

    /** Latest tickets for the dashboard widget: active ones first. */
    public function getAll()
    {
        return $this->visible()
            ->with(['user', 'topic'])
            ->orderByRaw('CASE WHEN status IN (?, ?, ?) THEN 0 ELSE 1 END', [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN, TICKET_STATUS_INPROGRESS])
            ->orderByDesc(DB::raw('COALESCE(last_activity_at, created_at)'))
            ->limit(8)
            ->get()
            ->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function replies(Ticket $ticket)
    {
        return TicketReply::query()
            ->where('ticket_id', $ticket->id)
            ->with(['user:id,first_name,last_name,role', 'attachments'])
            ->orderBy('id')
            ->get();
    }

    /* ------------------------------------------------- older API endpoints (mobile app) */

    public function getAllByPropertyId($ids)
    {
        return $this->withImageUrls($this->visible()->whereIn('property_id', (array) $ids)->latest('id')->get());
    }

    /** Kept for the tenant API: a tenant now sees the tickets they opened, not every ticket ever raised on their unit. */
    public function getAllByUnitId($unitId)
    {
        return $this->withImageUrls($this->visible()->latest('id')->get())->makeHidden(['owner_user_id']);
    }

    public function searchByUnitId($request, $unitId)
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string) $request->search) . '%';
        return $this->visible()
            ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('details', 'like', $like))
            ->when($request->status, fn ($q) => $q->where('status', (int) $request->status))
            ->latest('id')
            ->get();
    }

    public function getById($id)
    {
        $ticket = $this->find($id);
        $ticket->topic_name = $ticket->topic?->name ?? __('General');
        $ticket->property_name = $ticket->property?->name;
        $ticket->unit_name = $ticket->unit?->unit_name;
        $ticket->first_name = $ticket->user?->first_name;
        $ticket->last_name = $ticket->user?->last_name;
        foreach ($ticket->attachments as $attachment) {
            $attachment->image = assetUrl($attachment->folder_name . '/' . $attachment->file_name);
        }
        return $ticket->makeHidden(['created_at', 'updated_at', 'deleted_at', 'owner_user_id']);
    }

    public function getRepliesByTicketId($id)
    {
        $ticket = $this->find($id);
        $replies = $this->replies($ticket);
        foreach ($replies as $reply) {
            $reply->first_name = $reply->user?->first_name;
            $reply->last_name = $reply->user?->last_name;
            $reply->role = $reply->user?->role;
            foreach ($reply->attachments as $attachment) {
                $attachment->image = assetUrl($attachment->folder_name . '/' . $attachment->file_name);
            }
        }
        return $replies->makeHidden(['updated_at', 'deleted_at']);
    }

    private function withImageUrls($tickets)
    {
        foreach ($tickets as $ticket) {
            foreach ($ticket->attachments as $attachment) {
                $attachment->image = assetUrl($attachment->folder_name . '/' . $attachment->file_name);
            }
        }
        return $tickets->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    /* ------------------------------------------------------------------ writes */

    public function store($request)
    {
        if (!$this->isTenant()) {
            return $this->error([], __('Only tenants can open a ticket.'));
        }
        $tenant = auth()->user()->tenant;
        if (!$tenant || !$tenant->property_id) {
            return $this->error([], __('Your account is not linked to a property yet. Please contact your landlord.'));
        }

        DB::beginTransaction();
        try {
            $isNew = !$request->filled('id');
            if ($isNew) {
                $ticket = new Ticket();
                $ticket->user_id = auth()->id();
                $ticket->owner_user_id = getOwnerUserId();
                $ticket->property_id = $tenant->property_id;
                $ticket->unit_id = $tenant->unit_id;
                $ticket->status = TICKET_STATUS_OPEN;
            } else {
                // Editing is only for the tenant's own ticket, and only before anyone has answered.
                $ticket = $this->visible()->findOrFail((int) $request->id);
                if ($ticket->reply_count > 0 || !$ticket->isActive()) {
                    throw new Exception(__('This ticket already has replies. Add a reply instead of editing it.'));
                }
            }
            $ticket->title = trim($request->title);
            $ticket->details = trim($request->details);
            $ticket->topic_id = $request->topic_id ?: null;
            $ticket->priority = (int) ($request->priority ?: Ticket::PRIORITY_NORMAL);
            $ticket->save();

            $this->attachFiles($request, $ticket->id, 'Ticket', 'App\Models\Ticket');
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return $this->error([], $this->message($e));
        }

        if ($isNew) {
            $this->notify(
                (int) $ticket->owner_user_id,
                __('New ticket #:no from :name', ['no' => ltrim($ticket->number(), '#'), 'name' => auth()->user()->name]),
                $ticket->title,
                route('owner.ticket.details', $ticket->id)
            );
        }
        return $this->success(['id' => $ticket->id, 'url' => route($this->area() . '.ticket.details', $ticket->id)], $isNew ? __('Ticket sent to your landlord.') : __(UPDATED_SUCCESSFULLY));
    }

    public function reply($request)
    {
        DB::beginTransaction();
        try {
            $ticket = $this->visible()->lockForUpdate()->findOrFail((int) $request->ticket_id);

            $reply = TicketReply::create([
                'ticket_id' => $ticket->id,
                'user_id' => auth()->id(),
                'reply' => trim((string) $request->reply),
            ]);
            $this->attachFiles($request, $reply->id, 'TicketReply', 'App\Models\TicketReply');

            $old = (int) $ticket->status;
            if ($this->isTenant()) {
                // The tenant writing again on a finished ticket means it is not finished.
                if (in_array($old, [TICKET_STATUS_CLOSE, TICKET_STATUS_RESOLVED], true)) {
                    $this->setStatus($ticket, TICKET_STATUS_REOPEN);
                }
            } else {
                $wanted = (int) $request->get('status');
                if (in_array($wanted, [TICKET_STATUS_INPROGRESS, TICKET_STATUS_RESOLVED, TICKET_STATUS_CLOSE], true)) {
                    $this->setStatus($ticket, $wanted);
                } elseif (in_array($old, [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN], true)) {
                    // First answer from the landlord's side picks the ticket up.
                    $this->setStatus($ticket, TICKET_STATUS_INPROGRESS);
                }
            }
            $ticket->reply_count = (int) $ticket->reply_count + 1;
            $ticket->last_reply_user_id = auth()->id();
            $ticket->last_activity_at = now();
            $ticket->save();
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return $this->error([], $this->message($e));
        }

        $title = __('New reply on ticket #:no', ['no' => ltrim($ticket->number(), '#')]);
        $body = trim((string) $request->reply) !== '' ? \Illuminate\Support\Str::limit(trim($request->reply), 120) : __('Sent an attachment');
        if ($this->isTenant()) {
            $this->notify((int) $ticket->owner_user_id, $title, $body, route('owner.ticket.details', $ticket->id));
        } else {
            $this->notify((int) $ticket->user_id, $title, $body, route('tenant.ticket.details', $ticket->id));
            if ((int) $ticket->status !== $old) {
                $this->notify((int) $ticket->user_id, __('Ticket #:no is now :status', ['no' => ltrim($ticket->number(), '#'), 'status' => $ticket->statusLabel()]), $ticket->title, route('tenant.ticket.details', $ticket->id));
            }
        }
        return $this->success(['status' => (int) $ticket->status, 'reply_id' => $reply->id], __(SENT_SUCCESSFULLY));
    }

    /** Which statuses the current user may move this ticket to. */
    public function allowedStatuses(Ticket $ticket): array
    {
        $status = (int) $ticket->status;
        if ($this->isTenant()) {
            return $ticket->isActive() ? [TICKET_STATUS_CLOSE] : [TICKET_STATUS_REOPEN];
        }
        $all = [TICKET_STATUS_INPROGRESS, TICKET_STATUS_RESOLVED, TICKET_STATUS_CLOSE];
        if (!$ticket->isActive()) {
            $all[] = TICKET_STATUS_REOPEN;
        }
        return array_values(array_diff($all, [$status]));
    }

    public function statusChange($request)
    {
        DB::beginTransaction();
        try {
            $ticket = $this->visible()->lockForUpdate()->findOrFail((int) $request->id);
            $wanted = (int) $request->status;
            if (!in_array($wanted, $this->allowedStatuses($ticket), true)) {
                throw new Exception(__('That status change is not allowed.'));
            }
            $this->setStatus($ticket, $wanted);
            $ticket->last_activity_at = now();
            $ticket->save();
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return $this->error([], $this->message($e));
        }

        $title = __('Ticket #:no is now :status', ['no' => ltrim($ticket->number(), '#'), 'status' => $ticket->statusLabel()]);
        if ($this->isTenant()) {
            $this->notify((int) $ticket->owner_user_id, $title, $ticket->title, route('owner.ticket.details', $ticket->id));
        } else {
            $this->notify((int) $ticket->user_id, $title, $ticket->title, route('tenant.ticket.details', $ticket->id));
        }
        return $this->success(['status' => $wanted, 'label' => $ticket->statusLabel()], __(STATUS_UPDATED_SUCCESSFULLY));
    }

    public function setPriority($request)
    {
        if ($this->isTenant()) {
            return $this->error([], __('Only your landlord can change the priority.'));
        }
        $priority = (int) $request->priority;
        if (!array_key_exists($priority, Ticket::priorities())) {
            return $this->error([], __('Pick a priority from the list.'));
        }
        $ticket = $this->visible()->findOrFail((int) $request->id);
        $ticket->priority = $priority;
        $ticket->save();
        return $this->success(['priority' => $priority], __(UPDATED_SUCCESSFULLY));
    }

    private function setStatus(Ticket $ticket, int $status): void
    {
        $ticket->status = $status;
        if (in_array($status, [TICKET_STATUS_RESOLVED, TICKET_STATUS_CLOSE], true)) {
            $ticket->resolved_at = $ticket->resolved_at ?: now();
        } else {
            $ticket->resolved_at = null;
        }
    }

    /** A tenant may withdraw their own ticket until someone else has written on it; an owner or team member may delete any of theirs. */
    public function canDelete(Ticket $ticket): bool
    {
        if ($this->isMaintainer()) {
            return false;
        }
        if ($this->isTenant()) {
            return !TicketReply::where('ticket_id', $ticket->id)->where('user_id', '!=', auth()->id())->exists();
        }
        return true;
    }

    private function destroy($id): void
    {
        $ticket = $this->visible()->findOrFail((int) $id);
        if (!$this->canDelete($ticket)) {
            throw new Exception(__('Your landlord has already replied, so this ticket can only be closed.'));
        }
        $ticket->delete();
    }

    public function delete($id)
    {
        try {
            $this->destroy($id);
            return redirect()->route($this->area() . '.ticket.index')->with('success', __(DELETED_SUCCESSFULLY));
        } catch (Exception $e) {
            return redirect()->back()->with('error', $this->message($e));
        }
    }

    public function deleteById($id)
    {
        try {
            $this->destroy($id);
            return $this->success(['url' => route($this->area() . '.ticket.index')], __(DELETED_SUCCESSFULLY));
        } catch (Exception $e) {
            return $this->error([], $this->message($e));
        }
    }

    /* ------------------------------------------------------------------ helpers */

    /** Our own messages are shown as they are; anything unexpected is logged and shown as a generic error. */
    private function message(Exception $e): string
    {
        if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            return __('That ticket is not available.');
        }
        if (get_class($e) === Exception::class) {
            return $e->getMessage();
        }
        Log::error('Ticket error: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        return __(SOMETHING_WENT_WRONG);
    }

    public function topics()
    {
        return TicketTopic::where('owner_user_id', getOwnerUserId())->where('status', ACTIVE)->orderBy('name')->get(['id', 'name']);
    }

    private function attachFiles($request, int $originId, string $folder, string $type): void
    {
        if (!$request->hasFile('attachments')) {
            return;
        }
        foreach ((array) $request->file('attachments') as $file) {
            $upload = (new FileManager())->upload($folder, $file);
            if (!$upload['status']) {
                throw new Exception(__('":name" could not be uploaded. Use a photo, PDF or Office file.', ['name' => $file->getClientOriginalName()]));
            }
            $upload['file']->origin_id = $originId;
            $upload['file']->origin_type = $type;
            $upload['file']->save();
        }
    }

    private function notify(int $userId, string $title, ?string $body, string $url): void
    {
        if (!$userId || $userId === (int) auth()->id()) {
            return;
        }
        try {
            addNotification($title, $body, $url, null, $userId, auth()->id());
        } catch (Exception $e) {
            Log::warning('Ticket notification failed: ' . $e->getMessage());
        }
    }

    /** Short "when" for lists, in the display timezone: 14:05, Yesterday, Tue, 3 Dec, 3 Dec 2025. */
    public static function when($at): string
    {
        if (!$at) {
            return '';
        }
        $local = \App\Services\ChatService::local(\Carbon\Carbon::parse($at));
        $today = \App\Services\ChatService::local(now())->startOfDay();
        if ($local->gte($today)) {
            return $local->format('H:i');
        }
        if ($local->gte($today->copy()->subDay())) {
            return __('Yesterday');
        }
        if ($local->gte($today->copy()->subDays(6))) {
            return $local->translatedFormat('D');
        }
        return $local->translatedFormat($local->year === $today->year ? 'j M' : 'j M Y');
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $out = '';
        foreach (array_slice(array_filter($parts), 0, 2) as $p) {
            $out .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        return $out ?: '?';
    }

    public static function roleLabel(?int $role): string
    {
        return match ((int) $role) {
            USER_ROLE_OWNER => __('Landlord'),
            USER_ROLE_TENANT => __('Tenant'),
            USER_ROLE_MAINTAINER => __('Maintainer'),
            USER_ROLE_TEAM_MEMBER => __('Team'),
            default => '',
        };
    }

    public static function isImage(?string $fileName): bool
    {
        return in_array(strtolower(pathinfo((string) $fileName, PATHINFO_EXTENSION)), imageExtensionList(), true);
    }
}
