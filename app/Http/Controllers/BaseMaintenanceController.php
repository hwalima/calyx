<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketReplyRequest;
use App\Http\Requests\TicketRequest;
use App\Models\Ticket;
use App\Services\ChatService;
use App\Services\TicketService;
use App\Support\SimpleXlsx;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One set of Maintenance pages shared by owners (and their team), tenants and maintainers.
 * TicketService decides what each of them may see and do.
 */
abstract class BaseMaintenanceController extends Controller
{
    use ResponseTrait;

    protected string $area = 'owner';

    protected TicketService $tickets;

    public function __construct()
    {
        $this->tickets = new TicketService();
        // Team members need either of the two permissions the old Tickets and Maintenance pages used.
        $this->middleware(function ($request, $next) {
            if ($this->area === 'owner') {
                $user = auth()->user();
                abort_unless($user && ($user->can('Manage Maintains') || $user->can('Manage Ticket')), 403);
            }
            return $next($request);
        });
    }

    private function nav(): array
    {
        return ['navMaintenanceMMActiveClass' => 'mm-active', 'navMaintenanceActiveClass' => 'active'];
    }

    public function index(Request $request)
    {
        [$tickets, $filter, $search, $period] = $this->tickets->list($request);
        $landlord = $this->area !== 'tenant';
        $options = $this->tickets->propertyOptions();

        return view('maintenance.index', $this->nav() + [
            'area' => $this->area,
            'pageTitle' => $landlord ? __('Maintenance') : __('My Maintenance'),
            'tickets' => $tickets,
            'filter' => $filter,
            'search' => $search,
            'period' => $period,
            'periods' => TicketService::periods(),
            'counts' => $this->tickets->counts(),
            'filters' => TicketService::filters($landlord),
            'propertyOptions' => $options,
            'topics' => $this->tickets->topics(),
            'landlord' => $landlord,
            'canExport' => $landlord,
        ]);
    }

    public function details($id)
    {
        $ticket = $this->tickets->find($id);
        $landlord = $this->area !== 'tenant';

        $tenantInfo = null;
        if ($landlord && $ticket->user_id) {
            $tenantInfo = DB::table('users')->where('id', $ticket->user_id)->first(['id', 'email', 'contact_number']);
        }

        return view('maintenance.show', $this->nav() + [
            'area' => $this->area,
            'pageTitle' => __('Maintenance :no', ['no' => $ticket->number()]) . ' · ' . Str::limit($ticket->title, 40),
            'ticket' => $ticket,
            'replies' => $this->tickets->replies($ticket),
            'landlord' => $landlord,
            'allowed' => $this->tickets->allowedStatuses($ticket),
            'canDelete' => $this->tickets->canDelete($ticket),
            'tenantInfo' => $tenantInfo,
            'topics' => $landlord ? $this->tickets->topics() : collect(),
            'statuses' => Ticket::statuses(),
            'priorities' => Ticket::priorities(),
        ]);
    }

    public function store(TicketRequest $request)
    {
        return $this->tickets->store($request);
    }

    public function reply(TicketReplyRequest $request)
    {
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

    public function category(Request $request)
    {
        $request->validate(['id' => 'required|integer', 'topic_id' => 'nullable|integer']);
        return $this->tickets->setCategory($request);
    }

    public function cost(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'cost' => 'nullable|numeric|min:0|max:99999999',
            'cost_note' => 'nullable|string|max:191',
            'remove_files' => 'nullable|array',
            'remove_files.*' => 'integer',
            'cost_files' => 'nullable|array|max:5',
            'cost_files.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx',
        ], [
            'cost.numeric' => __('The cost must be a number.'),
            'cost.min' => __('The cost cannot be negative.'),
            'cost_files.*.max' => __('Each file must be 10 MB or smaller.'),
            'cost_files.*.mimes' => __('Attach photos, PDFs or Office files only.'),
        ]);
        return $this->tickets->setCost($request);
    }

    public function delete($id)
    {
        return $this->tickets->deleteById($id);
    }

    /* ------------------------------------------------------------------ exports */

    /** Printable, branded list: the browser's "Save as PDF" makes the PDF. */
    public function exportPdf(Request $request)
    {
        abort_if($this->area === 'tenant', 403);
        [$rows, $filter, $search, $period] = $this->tickets->exportRows($request);
        $query = $request->only('filter', 'q', 'property_id', 'priority', 'topic_id', 'period');

        return view('maintenance.print', [
            'doc' => 'report',
            'owner' => $this->ownerInfo(getOwnerUserId()),
            'backUrl' => route($this->area . '.maintenance.index', $query),
            'excelUrl' => route($this->area . '.maintenance.export.excel', $query),
            'rows' => $rows,
            'scope' => $this->scopeText($request, $filter, $search, $period),
            'totals' => $this->totals($rows),
            'limited' => $rows->count() >= TicketService::EXPORT_LIMIT,
        ]);
    }

    public function exportExcel(Request $request)
    {
        abort_if($this->area === 'tenant', 403);
        [$rows, $filter, $search, $period] = $this->tickets->exportRows($request);
        $t = $this->totals($rows);
        $bold = fn (...$cols) => array_map(fn ($c) => ['v' => $c, 's' => 'bold'], $cols);
        $money = fn ($v) => $v === null ? null : ['v' => (float) $v, 's' => 'money'];

        $sheet = [
            [['v' => __('Maintenance'), 's' => 'title']],
            [['v' => $this->scopeText($request, $filter, $search, $period), 's' => 'muted']],
            [['v' => __(':n requests · :open still open · cost recorded :cost', ['n' => $t['count'], 'open' => $t['open'], 'cost' => cxMoney($t['cost'])]), 's' => 'muted']],
            [],
            $bold(__('No.'), __('Raised'), __('Title'), __('Category'), __('Property'), __('Unit'), __('Tenant'), __('Raised by'), __('Priority'), __('Status'), __('Completed / closed'), __('Cost'), __('Cost note'), __('Details')),
        ];
        foreach ($rows as $r) {
            $sheet[] = [
                $r->number(),
                ChatService::local($r->created_at)->format('Y-m-d'),
                $r->title,
                $r->topic?->name ?? __('General'),
                $r->property?->name,
                $r->unit?->unit_name,
                $r->user?->name,
                $r->creator?->name,
                $r->priorityLabel(),
                $r->statusLabel(),
                $r->resolved_at ? ChatService::local($r->resolved_at)->format('Y-m-d') : null,
                $money($r->cost),
                $r->cost_note,
                Str::limit(preg_replace('/\s+/', ' ', (string) $r->details), 500),
            ];
        }
        $sheet[] = [];
        $sheet[] = [['v' => __('Total cost'), 's' => 'bold'], null, null, null, null, null, null, null, null, null, null, ['v' => (float) $t['cost'], 's' => 'money_bold']];

        $file = tempnam(sys_get_temp_dir(), 'mt');
        (new SimpleXlsx())
            ->addSheet(__('Maintenance'), $sheet, [9, 11, 34, 16, 20, 10, 20, 20, 9, 12, 14, 13, 24, 60], 5)
            ->save($file);

        return response()->download($file, 'maintenance-' . now()->format('Y-m-d') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function totals($rows): array
    {
        return [
            'count' => $rows->count(),
            'open' => $rows->filter(fn ($r) => $r->isActive())->count(),
            'done' => $rows->where('status', TICKET_STATUS_RESOLVED)->count(),
            'cost' => (float) $rows->sum(fn ($r) => (float) $r->cost),
            'priced' => $rows->filter(fn ($r) => $r->cost !== null)->count(),
        ];
    }

    /** "Active · Rose Road · This month · matching “geyser”" */
    private function scopeText(Request $request, string $filter, string $search, ?string $period): string
    {
        $parts = [TicketService::filters(true)[$filter] ?? __('All')];
        if ($request->filled('property_id')) {
            $parts[] = DB::table('properties')->where('owner_user_id', getOwnerUserId())->where('id', (int) $request->property_id)->value('name');
        } else {
            $parts[] = __('All properties');
        }
        if ($request->filled('topic_id')) {
            $parts[] = $request->topic_id === 'none' ? __('General') : DB::table('ticket_topics')->where('owner_user_id', getOwnerUserId())->where('id', (int) $request->topic_id)->value('name');
        }
        if ($request->filled('priority')) {
            $parts[] = __(':p priority', ['p' => Ticket::priorities()[(int) $request->priority][0] ?? '']);
        }
        $parts[] = $period ? TicketService::periods()[$period][0] : __('Any time');
        if ($search !== '') {
            $parts[] = __('matching “:q”', ['q' => $search]);
        }
        return implode(' · ', array_filter($parts));
    }

    private function ownerInfo(int $ownerUserId): object
    {
        $o = DB::table('owners')
            ->leftJoin('file_managers', 'owners.logo_id', '=', 'file_managers.id')
            ->leftJoin('users', 'users.id', '=', 'owners.user_id')
            ->where('owners.user_id', $ownerUserId)
            ->select(['owners.print_name', 'owners.print_address', 'owners.print_contact', 'file_managers.folder_name', 'file_managers.file_name', 'users.email'])
            ->first();
        return (object) [
            'name' => $o->print_name ?? null ?: getOption('app_name'),
            'address' => $o->print_address ?? null ?: getOption('app_location'),
            'contact' => $o->print_contact ?? null ?: getOption('app_contact_number'),
            'email' => $o->email ?? null,
            'logo' => !empty($o->file_name) ? assetUrl($o->folder_name . '/' . $o->file_name) : getSettingImage('app_logo'),
        ];
    }

    /* ------------------------------------------------------------------ old addresses */

    /** Old Tickets links (bookmarks, notifications) land on the same record here. */
    public function legacyTicket($id = null)
    {
        return redirect()->route($this->area . '.maintenance.' . ($id ? 'details' : 'index'), $id ? [$id] : []);
    }

    /** Old maintenance-request links: find the record it was copied into. */
    public function legacyRequest($id = null)
    {
        $ticketId = $id ? $this->tickets->visible()->where('legacy_maintenance_id', (int) $id)->value('id') : null;
        return $ticketId
            ? redirect()->route($this->area . '.maintenance.details', $ticketId)
            : redirect()->route($this->area . '.maintenance.index');
    }
}
