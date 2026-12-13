<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketReplyRequest;
use App\Http\Requests\TicketRequest;
use App\Models\Ticket;
use App\Services\TicketService;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One set of ticket pages shared by owners (and their team), tenants and maintainers.
 * TicketService decides what each of them may see and do.
 */
abstract class BaseTicketController extends Controller
{
    use ResponseTrait;

    protected string $area = 'owner';

    protected TicketService $tickets;

    public function __construct()
    {
        $this->tickets = new TicketService();
    }

    protected function ticketsEnabled(): bool
    {
        if (isAddonInstalled('PROTYSAAS') > 1) {
            return ownerCurrentPackage(getOwnerUserId())?->ticket_support == ACTIVE;
        }
        return true;
    }

    public function index(Request $request)
    {
        abort_unless($this->ticketsEnabled(), 403);
        [$tickets, $filter, $search] = $this->tickets->list($request);

        $properties = collect();
        if ($this->area !== 'tenant') {
            $properties = DB::table('properties')->where('owner_user_id', getOwnerUserId())->whereNull('deleted_at')
                ->when($this->area === 'maintainer', fn ($q) => $q->whereIn('id', $this->tickets->maintainerPropertyIds()))
                ->orderBy('name')->get(['id', 'name']);
        }

        return view('tickets.index', [
            'area' => $this->area,
            'pageTitle' => $this->area === 'tenant' ? __('My Tickets') : __('Tickets'),
            'navTicketMMActiveClass' => 'mm-active',
            'navTicketActiveClass' => 'active',
            'tickets' => $tickets,
            'filter' => $filter,
            'search' => $search,
            'counts' => $this->tickets->counts(),
            'filters' => TicketService::filters($this->area !== 'tenant'),
            'properties' => $properties,
            'topics' => $this->area === 'tenant' ? $this->tickets->topics() : collect(),
            'landlord' => $this->area !== 'tenant',
        ]);
    }

    public function details($id)
    {
        abort_unless($this->ticketsEnabled(), 403);
        $ticket = $this->tickets->find($id);

        $tenantInfo = null;
        if ($this->area !== 'tenant') {
            $tenantInfo = DB::table('users')->where('id', $ticket->user_id)->first(['id', 'email', 'contact_number']);
        }

        return view('tickets.show', [
            'area' => $this->area,
            'pageTitle' => __('Ticket :no', ['no' => $ticket->number()]) . ' · ' . \Illuminate\Support\Str::limit($ticket->title, 40),
            'navTicketMMActiveClass' => 'mm-active',
            'navTicketActiveClass' => 'active',
            'ticket' => $ticket,
            'replies' => $this->tickets->replies($ticket),
            'landlord' => $this->area !== 'tenant',
            'allowed' => $this->tickets->allowedStatuses($ticket),
            'canDelete' => $this->tickets->canDelete($ticket),
            'tenantInfo' => $tenantInfo,
            'statuses' => Ticket::statuses(),
            'priorities' => Ticket::priorities(),
        ]);
    }

    public function store(TicketRequest $request)
    {
        abort_unless($this->area === 'tenant' && $this->ticketsEnabled(), 403);
        return $this->tickets->store($request);
    }

    public function reply(TicketReplyRequest $request)
    {
        abort_unless($this->ticketsEnabled(), 403);
        return $this->tickets->reply($request);
    }

    public function statusChange(Request $request)
    {
        $request->validate(['id' => 'required|integer', 'status' => 'required|integer']);
        return $this->tickets->statusChange($request);
    }

    public function priority(Request $request)
    {
        $request->validate(['id' => 'required|integer', 'priority' => 'required|integer']);
        return $this->tickets->setPriority($request);
    }

    public function delete($id)
    {
        return $this->tickets->deleteById($id);
    }
}
