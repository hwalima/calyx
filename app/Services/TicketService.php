<?php

namespace App\Services;

use App\Models\FileManager;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketTopic;
use App\Traits\ResponseTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Maintenance: problems, repairs and questions about a property, stored in the tickets table.
 * (Tickets and maintenance requests used to be two modules; they are one now.)
 *
 * Who sees what:
 *  - a tenant sees the requests that concern them (they raised it, or the landlord shared it with them);
 *  - an owner and their team see every request of that owner;
 *  - a maintainer sees the owner's requests for the properties they look after.
 * Every read and write goes through visible(), so an id from the browser can never reach someone else's request.
 *
 * Anyone can raise one: a tenant for their own unit, the owner's side for any of their properties,
 * a maintainer for the properties they look after. The cost is optional and can be added later.
 */
class TicketService
{
    use ResponseTrait;

    public const PER_PAGE = 20;
    public const EXPORT_LIMIT = 5000;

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

    /** Owner, team member or maintainer: the people who handle requests. */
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
        return $this->visible()
            ->with(['user', 'creator:id,first_name,last_name,role', 'topic', 'property:id,name,maintainer_id', 'unit:id,unit_name', 'attachments', 'costFiles'])
            ->findOrFail((int) $id);
    }

    /** Properties the landlord side may raise a request for, with their units and current tenants. */
    public function propertyOptions(): array
    {
        if ($this->isTenant()) {
            return [];
        }
        $properties = DB::table('properties')->where('owner_user_id', getOwnerUserId())->whereNull('deleted_at')
            ->when($this->isMaintainer(), fn ($q) => $q->whereIn('id', $this->maintainerPropertyIds()))
            ->orderBy('name')->get(['id', 'name']);
        $units = DB::table('property_units')->whereIn('property_id', $properties->pluck('id'))->whereNull('deleted_at')
            ->orderBy('unit_name')->get(['id', 'property_id', 'unit_name']);
        $tenants = DB::table('tenants')->join('users', 'users.id', '=', 'tenants.user_id')
            ->whereIn('tenants.unit_id', $units->pluck('id'))->where('tenants.status', TENANT_STATUS_ACTIVE)->whereNull('tenants.deleted_at')
            ->orderByDesc('tenants.id')
            ->get(['tenants.unit_id', 'users.id as user_id', DB::raw("TRIM(CONCAT(users.first_name, ' ', users.last_name)) as name")])
            ->unique('unit_id')->keyBy('unit_id');

        return $properties->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'units' => $units->where('property_id', $p->id)->values()->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->unit_name,
                'tenant' => isset($tenants[$u->id]) ? $tenants[$u->id]->name : null,
            ])->all(),
        ])->all();
    }

    /* ------------------------------------------------------------------ lists */

    /** Filter groups shown as tabs on the list page. */
    public static function filters(bool $landlord): array
    {
        return [
            'active' => __('Active'),
            'waiting' => $landlord ? __('Needs reply') : __('Awaiting landlord'),
            'progress' => __('In progress'),
            'resolved' => __('Completed'),
            'closed' => __('Closed'),
            'all' => __('All'),
        ];
    }

    /** Period choices for the list and its exports: key => [label, from, to]. */
    public static function periods(): array
    {
        $today = Carbon::today();
        return [
            'this_month' => [__('This month'), $today->copy()->startOfMonth(), $today->copy()->endOfDay()],
            'last_month' => [__('Last month'), $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_3' => [__('Last 3 months'), $today->copy()->startOfMonth()->subMonths(2), $today->copy()->endOfDay()],
            'this_year' => [__('This year'), $today->copy()->startOfYear(), $today->copy()->endOfDay()],
            'last_year' => [__('Last year'), $today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()],
        ];
    }

    private function applyFilter(Builder $query, string $filter): Builder
    {
        $active = [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN, TICKET_STATUS_INPROGRESS];
        return match ($filter) {
            'active' => $query->whereIn('tickets.status', $active),
            'waiting' => $query->whereIn('tickets.status', $active)
                ->whereNotNull('tickets.user_id')
                ->whereRaw('COALESCE(tickets.last_reply_user_id, tickets.created_by) = tickets.user_id'),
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

    /** The list query with every filter from the page applied: [query, filter, search, period]. */
    private function filtered($request): array
    {
        $filter = array_key_exists((string) $request->get('filter'), self::filters(true)) ? $request->get('filter') : 'active';
        $search = trim((string) $request->get('q'));
        $periods = self::periods();
        $period = array_key_exists((string) $request->get('period'), $periods) ? $request->get('period') : null;

        $query = $this->applyFilter($this->visible(), $filter)
            ->with(['user:id,first_name,last_name,role', 'creator:id,first_name,last_name,role', 'topic', 'property:id,name', 'unit:id,unit_name'])
            ->when($request->filled('property_id') && !$this->isTenant(), fn ($q) => $q->where('tickets.property_id', (int) $request->property_id))
            ->when($request->filled('priority'), fn ($q) => $q->where('tickets.priority', (int) $request->priority))
            ->when($request->filled('topic_id'), fn ($q) => $request->topic_id === 'none'
                ? $q->whereNull('tickets.topic_id')
                : $q->where('tickets.topic_id', (int) $request->topic_id))
            ->when($period, fn ($q) => $q->whereBetween('tickets.created_at', [$periods[$period][1], $periods[$period][2]]))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';
                $q->where(function ($q) use ($like, $search) {
                    $q->where('tickets.title', 'like', $like)
                        ->orWhere('tickets.details', 'like', $like)
                        ->orWhere('tickets.ticket_no', 'like', '%' . ltrim($search, '#0') . '%')
                        ->orWhereHas('user', fn ($u) => $u->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', $like))
                        ->orWhereHas('property', fn ($p) => $p->where('name', 'like', $like));
                });
            });

        return [$query, $filter, $search, $period];
    }

    public function list($request)
    {
        [$query, $filter, $search, $period] = $this->filtered($request);
        $query->withCount('attachments');

        if ($filter === 'resolved' || $filter === 'closed' || $filter === 'all') {
            $query->orderByDesc(DB::raw('COALESCE(tickets.last_activity_at, tickets.created_at)'));
        } else {
            $query->orderByRaw('CASE WHEN tickets.status IN (?, ?, ?) THEN 0 ELSE 1 END', [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN, TICKET_STATUS_INPROGRESS])
                ->orderByDesc('tickets.priority')
                ->orderByDesc(DB::raw('COALESCE(tickets.last_activity_at, tickets.created_at)'));
        }

        return [$query->paginate(self::PER_PAGE)->withQueryString(), $filter, $search, $period];
    }

    /** Everything matching the page's filters, oldest first, for the PDF and Excel exports. */
    public function exportRows($request): array
    {
        [$query, $filter, $search, $period] = $this->filtered($request);
        $rows = $query->orderBy('tickets.created_at')->orderBy('tickets.id')->limit(self::EXPORT_LIMIT)->get();
        return [$rows, $filter, $search, $period];
    }

    /** Latest requests for the dashboard widget: active ones first. */
    public function getAll()
    {
        return $this->visible()
            ->with(['user', 'creator:id,first_name,last_name,role', 'topic', 'property:id,name', 'unit:id,unit_name'])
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

    /** Kept for the tenant API: a tenant sees the requests that concern them, not every one ever raised on their unit. */
    public function getAllByUnitId($unitId)
    {
        return $this->withImageUrls($this->visible()->latest('id')->get())->makeHidden(['owner_user_id', 'cost', 'cost_note']);
    }

    public function searchByUnitId($request, $unitId)
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string) $request->search) . '%';
        return $this->visible()
            ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('details', 'like', $like))
            ->when($request->status, fn ($q) => $q->where('status', (int) $request->status))
            ->latest('id')
            ->get()
            ->makeHidden(['cost', 'cost_note']);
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
        $hidden = ['created_at', 'updated_at', 'deleted_at', 'owner_user_id'];
        if ($this->isTenant()) {
            array_push($hidden, 'cost', 'cost_note', 'costFiles');
        }
        return $ticket->makeHidden($hidden);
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

    /** Raise a request (anyone), or let a tenant edit their own before anybody has answered. */
    public function store($request)
    {
        $me = auth()->user();
        $editing = $request->filled('id');

        DB::beginTransaction();
        try {
            if ($editing) {
                $ticket = $this->visible()->findOrFail((int) $request->id);
                if ((int) $ticket->created_by !== (int) $me->id || $ticket->reply_count > 0 || !$ticket->isActive()) {
                    throw new Exception(__('This request already has replies. Add a reply instead of editing it.'));
                }
            } else {
                $ticket = new Ticket();
                $ticket->owner_user_id = getOwnerUserId();
                $ticket->created_by = $me->id;
                $ticket->status = TICKET_STATUS_OPEN;

                if ($this->isTenant()) {
                    $tenant = $me->tenant;
                    if (!$tenant || !$tenant->property_id) {
                        throw new Exception(__('Your account is not linked to a property yet. Please contact your landlord.'));
                    }
                    $ticket->user_id = $me->id;
                    $ticket->property_id = $tenant->property_id;
                    $ticket->unit_id = $tenant->unit_id;
                } else {
                    [$propertyId, $unitId] = $this->checkPlace($request);
                    $ticket->property_id = $propertyId;
                    $ticket->unit_id = $unitId;
                    // Share with the tenant who lives there now, unless the landlord side keeps it internal.
                    $ticket->user_id = ($unitId && $request->boolean('share_tenant', true)) ? $this->currentTenantUserId($unitId) : null;
                }
            }

            $ticket->title = trim($request->title);
            $ticket->details = trim($request->details);
            $ticket->topic_id = $request->topic_id ?: null;
            $ticket->priority = (int) ($request->priority ?: Ticket::PRIORITY_NORMAL);
            if ($this->isLandlordSide() && !$editing) {
                $ticket->cost = $request->filled('cost') ? round((float) $request->cost, 2) : null;
                $ticket->cost_note = $request->filled('cost_note') ? trim($request->cost_note) : null;
            }
            $ticket->save();

            $this->attachFiles($request, 'attachments', $ticket->id, 'Ticket', 'App\Models\Ticket');
            if ($this->isLandlordSide()) {
                $this->attachFiles($request, 'cost_files', $ticket->id, 'TicketCost', 'App\Models\TicketCost');
            }
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return $this->error([], $this->message($e));
        }

        if (!$editing) {
            $this->notifyParticipants($ticket, __('New maintenance request :no from :name', ['no' => $ticket->number(), 'name' => $me->name]), $ticket->title);
        }
        return $this->success(
            ['id' => $ticket->id, 'url' => route($this->area() . '.maintenance.details', $ticket->id)],
            $editing ? __(UPDATED_SUCCESSFULLY) : ($this->isTenant() ? __('Request sent to your landlord.') : __('Maintenance request created.'))
        );
    }

    /** The property and unit chosen on the landlord side must be theirs (a maintainer's: assigned to them). */
    private function checkPlace($request): array
    {
        $propertyId = (int) $request->property_id;
        if (!$propertyId) {
            throw new Exception(__('Pick the property.'));
        }
        $property = DB::table('properties')->where('id', $propertyId)->where('owner_user_id', getOwnerUserId())->whereNull('deleted_at')->first(['id']);
        if (!$property || ($this->isMaintainer() && !in_array($propertyId, $this->maintainerPropertyIds()))) {
            throw new Exception(__('Pick one of your properties.'));
        }
        $unitId = (int) $request->unit_id ?: null;
        if ($unitId && !DB::table('property_units')->where('id', $unitId)->where('property_id', $propertyId)->whereNull('deleted_at')->exists()) {
            throw new Exception(__('That unit is not part of this property.'));
        }
        return [$propertyId, $unitId];
    }

    private function currentTenantUserId(int $unitId): ?int
    {
        $id = DB::table('tenants')->where('unit_id', $unitId)->where('status', TENANT_STATUS_ACTIVE)->whereNull('deleted_at')
            ->orderByDesc('id')->value('user_id');
        return $id ? (int) $id : null;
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
            $this->attachFiles($request, 'attachments', $reply->id, 'TicketReply', 'App\Models\TicketReply');

            $old = (int) $ticket->status;
            if ($this->isTenant()) {
                // The tenant writing again on a finished request means it is not finished.
                if (in_array($old, [TICKET_STATUS_CLOSE, TICKET_STATUS_RESOLVED], true)) {
                    $this->setStatus($ticket, TICKET_STATUS_REOPEN);
                }
            } else {
                $wanted = (int) $request->get('status');
                if (in_array($wanted, [TICKET_STATUS_INPROGRESS, TICKET_STATUS_RESOLVED, TICKET_STATUS_CLOSE], true)) {
                    $this->setStatus($ticket, $wanted);
                } elseif ($ticket->user_id && (int) $ticket->created_by === (int) $ticket->user_id && in_array($old, [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN], true)) {
                    // The first answer to a tenant's request picks it up.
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

        $body = trim((string) $request->reply) !== '' ? Str::limit(trim($request->reply), 120) : __('Sent an attachment');
        $this->notifyParticipants($ticket, __('New reply on maintenance :no', ['no' => $ticket->number()]), $body);
        if ((int) $ticket->status !== $old) {
            $this->notifyParticipants($ticket, __('Maintenance :no is now :status', ['no' => $ticket->number(), 'status' => $ticket->statusLabel()]), $ticket->title);
        }
        return $this->success(['status' => (int) $ticket->status, 'reply_id' => $reply->id], __(SENT_SUCCESSFULLY));
    }

    /** Which statuses the current user may move this request to. */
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

        $this->notifyParticipants($ticket, __('Maintenance :no is now :status', ['no' => $ticket->number(), 'status' => $ticket->statusLabel()]), $ticket->title);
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
        try {
            $ticket = $this->visible()->findOrFail((int) $request->id);
        } catch (Exception $e) {
            return $this->error([], $this->message($e));
        }
        $ticket->priority = $priority;
        $ticket->save();
        return $this->success(['priority' => $priority], __(UPDATED_SUCCESSFULLY));
    }

    public function setCategory($request)
    {
        if ($this->isTenant()) {
            return $this->error([], __('Only your landlord can change the category.'));
        }
        try {
            $ticket = $this->visible()->findOrFail((int) $request->id);
            $topicId = (int) $request->topic_id ?: null;
            if ($topicId && !TicketTopic::where('owner_user_id', getOwnerUserId())->whereKey($topicId)->exists()) {
                throw new Exception(__('Pick a category from the list.'));
            }
        } catch (Exception $e) {
            return $this->error([], $this->message($e));
        }
        $ticket->topic_id = $topicId;
        $ticket->save();
        return $this->success([], __(UPDATED_SUCCESSFULLY));
    }

    /** Add or change the cost (blank clears it), add quote/invoice files, or remove some. Landlord side only. */
    public function setCost($request)
    {
        if ($this->isTenant()) {
            return $this->error([], __('You cannot do this.'));
        }
        DB::beginTransaction();
        try {
            $ticket = $this->visible()->lockForUpdate()->findOrFail((int) $request->id);
            $ticket->cost = $request->filled('cost') ? round((float) $request->cost, 2) : null;
            $ticket->cost_note = $request->filled('cost_note') ? trim($request->cost_note) : null;
            $ticket->save();

            $remove = array_filter(array_map('intval', (array) $request->get('remove_files', [])));
            if ($remove) {
                FileManager::where('origin_type', 'App\Models\TicketCost')->where('origin_id', $ticket->id)->whereIn('id', $remove)
                    ->get()->each(function ($file) {
                        $file->removeFile();
                        $file->delete();
                    });
            }
            $existing = FileManager::where('origin_type', 'App\Models\TicketCost')->where('origin_id', $ticket->id)->count();
            if ($existing + count((array) $request->file('cost_files', [])) > 5) {
                throw new Exception(__('You can keep up to 5 quote or invoice files.'));
            }
            $this->attachFiles($request, 'cost_files', $ticket->id, 'TicketCost', 'App\Models\TicketCost');
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return $this->error([], $this->message($e));
        }
        return $this->success(['cost' => $ticket->cost], __('Cost saved.'));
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

    /**
     * Owner and team: always. Tenant or maintainer: only what they raised themselves, until someone else has written on it.
     */
    public function canDelete(Ticket $ticket): bool
    {
        if (!$this->isTenant() && !$this->isMaintainer()) {
            return true;
        }
        if ((int) $ticket->created_by !== (int) auth()->id()) {
            return false;
        }
        return !TicketReply::where('ticket_id', $ticket->id)->where('user_id', '!=', auth()->id())->exists();
    }

    private function destroy($id): void
    {
        $ticket = $this->visible()->findOrFail((int) $id);
        if (!$this->canDelete($ticket)) {
            throw new Exception(__('Someone has already replied, so this request can only be closed.'));
        }
        $ticket->delete();
    }

    public function deleteById($id)
    {
        try {
            $this->destroy($id);
            return $this->success(['url' => route($this->area() . '.maintenance.index')], __(DELETED_SUCCESSFULLY));
        } catch (Exception $e) {
            return $this->error([], $this->message($e));
        }
    }

    /* ------------------------------------------------------------------ helpers */

    /** Our own messages are shown as they are; anything unexpected is logged and shown as a generic error. */
    private function message(Exception $e): string
    {
        if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            return __('That request is not available.');
        }
        if (get_class($e) === Exception::class) {
            return $e->getMessage();
        }
        Log::error('Maintenance error: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        return __(SOMETHING_WENT_WRONG);
    }

    /** The owner's categories (ticket topics and the old maintenance issue types, merged). */
    public function topics()
    {
        return TicketTopic::where('owner_user_id', getOwnerUserId())->where('status', ACTIVE)->orderBy('name')->get(['id', 'name']);
    }

    private function attachFiles($request, string $field, int $originId, string $folder, string $type): void
    {
        if (!$request->hasFile($field)) {
            return;
        }
        foreach ((array) $request->file($field) as $file) {
            $upload = (new FileManager())->upload($folder, $file);
            if (!$upload['status']) {
                throw new Exception(__('":name" could not be uploaded. Use a photo, PDF or Office file.', ['name' => $file->getClientOriginalName()]));
            }
            $upload['file']->origin_id = $originId;
            $upload['file']->origin_type = $type;
            $upload['file']->save();
        }
    }

    /** Owner, the property's maintainer and the tenant concerned: everyone except whoever just acted. */
    private function notifyParticipants(Ticket $ticket, string $title, ?string $body): void
    {
        $people = [(int) $ticket->owner_user_id => 'owner'];
        $maintainer = (int) DB::table('properties')->where('id', $ticket->property_id)->value('maintainer_id');
        if ($maintainer) {
            $people[$maintainer] = 'maintainer';
        }
        if ($ticket->user_id) {
            $people[(int) $ticket->user_id] = 'tenant';
        }
        unset($people[(int) auth()->id()], $people[0]);
        foreach ($people as $userId => $area) {
            try {
                addNotification($title, $body, route($area . '.maintenance.details', $ticket->id), null, $userId, auth()->id());
            } catch (Exception $e) {
                Log::warning('Maintenance notification failed: ' . $e->getMessage());
            }
        }
    }

    /** Short "when" for lists, in the display timezone: 14:05, Yesterday, Tue, 3 Dec, 3 Dec 2025. */
    public static function when($at): string
    {
        if (!$at) {
            return '';
        }
        $local = ChatService::local(Carbon::parse($at));
        $today = ChatService::local(now())->startOfDay();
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

    /** Where the request is: "Rose Road / Unit 4", or the property alone for a common area. */
    public static function place(Ticket $ticket): string
    {
        return trim(($ticket->property?->name ?? '') . ($ticket->unit ? ' / ' . $ticket->unit->unit_name : ''), ' /');
    }
}
