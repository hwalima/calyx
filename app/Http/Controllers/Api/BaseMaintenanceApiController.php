<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketTopic;
use App\Services\TicketService;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;

/**
 * The mobile app's old maintenance-request endpoints, answered from the merged Maintenance list.
 * Responses keep the old shape and status codes (1 complete, 2 in progress, 3 pending).
 */
abstract class BaseMaintenanceApiController extends Controller
{
    use ResponseTrait;

    protected TicketService $tickets;

    public function __construct()
    {
        $this->tickets = new TicketService();
    }

    protected function shape(Ticket $t): array
    {
        return [
            'id' => $t->id,
            'request_id' => $t->number(),
            'property_id' => $t->property_id,
            'unit_id' => $t->unit_id,
            'property_name' => $t->property?->name,
            'unit_name' => $t->unit?->unit_name,
            'issue_id' => $t->topic_id,
            'issue_name' => $t->topic?->name ?? $t->title,
            'title' => $t->title,
            'details' => $t->details,
            'status' => match ((int) $t->status) {
                TICKET_STATUS_RESOLVED, TICKET_STATUS_CLOSE => MAINTENANCE_REQUEST_STATUS_COMPLETE,
                TICKET_STATUS_INPROGRESS => MAINTENANCE_REQUEST_STATUS_INPROGRESS,
                default => MAINTENANCE_REQUEST_STATUS_PENDING,
            },
            'amount' => $t->cost,
            'created_date' => optional($t->created_at)->toDateString(),
            'resolved_date' => optional($t->resolved_at)->toDateString(),
            'attach' => $t->attachments->map(fn ($f) => assetUrl($f->folder_name . '/' . $f->file_name))->values(),
            'invoice' => $t->costFiles->map(fn ($f) => assetUrl($f->folder_name . '/' . $f->file_name))->values(),
        ];
    }

    protected function listShaped()
    {
        return $this->tickets->visible()
            ->with(['property:id,name', 'unit:id,unit_name', 'topic', 'attachments', 'costFiles'])
            ->latest('id')->limit(500)->get()
            ->map(fn ($t) => $this->shape($t))->values();
    }

    public function getInfo(Request $request, $id = null)
    {
        $ticket = $this->tickets->visible()->with(['property:id,name', 'unit:id,unit_name', 'topic', 'attachments', 'costFiles'])
            ->find((int) ($id ?? $request->id));
        return $ticket ? $this->success($this->shape($ticket)) : $this->error([], __('That request is not available.'));
    }

    /** Old fields: id, status (1/2/3), amount, and an "invoice" file. */
    public function statusChange(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'status' => 'required|in:1,2,3',
            'amount' => 'nullable|numeric|min:0|max:99999999',
            'invoice' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx',
        ]);
        $ticket = $this->tickets->visible()->find((int) $request->id);
        if (!$ticket) {
            return $this->error([], __('That request is not available.'));
        }

        if ($request->has('amount') || $request->hasFile('invoice')) {
            $costRequest = new Request(['id' => $ticket->id, 'cost' => $request->has('amount') ? $request->amount : $ticket->cost, 'cost_note' => $ticket->cost_note]);
            if ($request->hasFile('invoice')) {
                $costRequest->files->set('cost_files', [$request->file('invoice')]);
            }
            $saved = $this->tickets->setCost($costRequest);
            if (!($saved->getData()->status ?? false)) {
                return $saved;
            }
        }

        $wanted = match ((int) $request->status) {
            MAINTENANCE_REQUEST_STATUS_COMPLETE => TICKET_STATUS_RESOLVED,
            MAINTENANCE_REQUEST_STATUS_INPROGRESS => TICKET_STATUS_INPROGRESS,
            default => TICKET_STATUS_REOPEN,
        };
        if ((int) $ticket->status === $wanted || ($wanted === TICKET_STATUS_REOPEN && $ticket->isActive())) {
            return $this->success([], __(STATUS_UPDATED_SUCCESSFULLY));
        }
        return $this->tickets->statusChange(new Request(['id' => $ticket->id, 'status' => $wanted]));
    }

    /** Old fields: property_id, unit_id, issue_id (now a category id), details, amount, attach. */
    public function store(Request $request)
    {
        $request->validate([
            'property_id' => 'required|integer',
            'unit_id' => 'nullable|integer',
            'issue_id' => 'nullable|integer',
            'details' => 'required|string|max:5000',
            'amount' => 'nullable|numeric|min:0|max:99999999',
            'attach' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx',
        ]);
        $topic = $request->issue_id ? TicketTopic::where('owner_user_id', getOwnerUserId())->find((int) $request->issue_id) : null;
        $data = new Request([
            'property_id' => $request->property_id,
            'unit_id' => $request->unit_id,
            'topic_id' => $topic?->id,
            'title' => $topic?->name ?? __('Maintenance request'),
            'details' => $request->details,
            'cost' => $request->amount,
            'priority' => Ticket::PRIORITY_NORMAL,
        ]);
        if ($request->hasFile('attach')) {
            $data->files->set('attachments', [$request->file('attach')]);
        }
        return $this->tickets->store($data);
    }
}
