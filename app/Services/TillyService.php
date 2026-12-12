<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Tilly, the Calyx assistant. Builds what Tilly knows about the signed-in user:
 * the pages they can open, and figures about their own account.
 * As with AI Insights, no names, emails or phone numbers of other people are sent.
 */
class TillyService
{
    public function __construct(private AiInsightService $insights)
    {
    }

    public static function roleKey($user): ?string
    {
        return match ((int) ($user->role ?? 0)) {
            USER_ROLE_ADMIN => 'admin',
            USER_ROLE_OWNER, USER_ROLE_TEAM_MEMBER => 'owner',
            USER_ROLE_TENANT => 'tenant',
            default => null,
        };
    }

    public static function availableFor($user): bool
    {
        return self::roleKey($user) !== null && AiService::isReady();
    }

    public function systemPrompt($user): string
    {
        $role = self::roleKey($user);
        $language = optional(selectedLanguage())->name ?: 'English';
        $who = [
            'tenant' => 'a tenant renting a home through Calyx',
            'owner' => 'a property owner (landlord) managing rentals in Calyx',
            'admin' => 'the administrator of the Calyx platform',
        ][$role];

        $pages = collect($this->pages($user))
            ->map(fn ($p) => "- [{$p['label']}]({$p['url']}): {$p['about']}")
            ->implode("\n");

        return implode("\n", [
            "You are Tilly, the friendly assistant inside Calyx Properties, a property management app. You are talking to $who. Their first name is " . ($user->first_name ?: 'there') . '.',
            'Help them get things done in Calyx and understand their figures. Be warm, brief and practical: a short answer first, then steps if needed. Use Markdown: short paragraphs, bullet or numbered lists, **bold** for key numbers.',
            'When pointing to a page, link it using only the links in PAGES below. Never invent links or menu items.',
            'Use only the figures in DATA. Never invent numbers, names or dates. If something is not in DATA, say you cannot see it and point to the page where they can check.',
            'You cannot take actions (pay, edit, delete, send) yourself; explain how they can do it.',
            $role === 'tenant'
                ? 'For anything about their lease terms, deposits or disputes, suggest they contact their landlord through Chats or a Ticket. For emergencies (fire, gas leak, flooding, break-ins) tell them to contact emergency services first.'
                : 'Give advice a property professional would; for legal or tax questions say it is general guidance and suggest checking with a qualified professional.',
            "Reply in $language. Today is " . Carbon::today()->toDateString() . '.',
            '',
            'PAGES:',
            $pages,
            '',
            'DATA:',
            json_encode($this->data($user), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ]);
    }

    public function greeting($user): string
    {
        $name = $user->first_name ?: '';
        return match (self::roleKey($user)) {
            'tenant' => __('Hi :name, I\'m Tilly. I can help with your rent, invoices, maintenance requests and finding your way around.', ['name' => $name]),
            'admin' => __('Hi :name, I\'m Tilly. Ask me about owners, subscriptions and revenue, or how to find something in Calyx.', ['name' => $name]),
            default => __('Hi :name, I\'m Tilly. Ask me about your properties, rent, costs and maintenance, or how to do something in Calyx.', ['name' => $name]),
        };
    }

    public function suggestions($user): array
    {
        return match (self::roleKey($user)) {
            'tenant' => [__('When is my next rent due?'), __('Do I owe anything?'), __('How do I report a repair?'), __('How do I pay an invoice?')],
            'admin' => [__('How is subscription revenue trending?'), __('Which owners need follow-up?'), __('How do I add a package?')],
            default => [__('What needs my attention this week?'), __('Who is behind on rent?'), __('How do I add a new tenant?'), __('How do I create an invoice?')],
        };
    }

    /* ------------------------------------------------------------------ */

    private function data($user): array
    {
        return match (self::roleKey($user)) {
            'admin' => $this->insights->adminSnapshot(),
            'owner' => ((int) $user->role === USER_ROLE_TEAM_MEMBER && !$user->can('Manage Report'))
                ? ['note' => 'This staff account cannot see portfolio figures. Help with how to use Calyx only.']
                : $this->insights->ownerSnapshot((int) getOwnerUserId()),
            'tenant' => $this->tenantSnapshot($user),
        };
    }

    public function tenantSnapshot($user): array
    {
        $today = Carbon::today();
        $tenant = DB::table('tenants')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->where('tenants.user_id', $user->id)->whereNull('tenants.deleted_at')
            ->orderByRaw('tenants.status = ? desc', [TENANT_STATUS_ACTIVE])
            ->first([
                'tenants.id', 'tenants.unit_id', 'tenants.status', 'tenants.general_rent', 'tenants.due_date', 'tenants.rent_type',
                'tenants.lease_start_date', 'tenants.lease_end_date', 'tenants.security_deposit',
                'tenants.late_fee', 'properties.name as property', 'property_units.unit_name as unit',
            ]);

        if (!$tenant) {
            return ['scope' => 'tenant', 'today' => $today->toDateString(), 'note' => 'No tenancy is linked to this account yet.'];
        }

        $invoices = DB::table('invoices')->where('tenant_id', $tenant->id)->whereNull('deleted_at')
            ->orderByDesc('due_date')->limit(12)
            ->get(['invoice_no', 'name', 'month', 'due_date', 'amount', 'tax_amount', 'late_fee', 'status']);
        $statusName = fn ($i) => match (true) {
            (int) $i->status === INVOICE_STATUS_PAID => 'paid',
            (int) $i->status === INVOICE_STATUS_OVER_DUE, $i->due_date && Carbon::parse($i->due_date)->lt($today) => 'overdue',
            default => 'not yet due',
        };
        $unpaid = $invoices->where('status', '!=', INVOICE_STATUS_PAID);

        $maintenance = DB::table('maintenance_requests')
            ->leftJoin('maintenance_issues', 'maintenance_issues.id', '=', 'maintenance_requests.issue_id')
            ->where('maintenance_requests.unit_id', $tenant->unit_id ?? 0)
            ->whereNull('maintenance_requests.deleted_at')
            ->orderByDesc('maintenance_requests.created_at')->limit(8)
            ->get(['maintenance_issues.name as issue', 'maintenance_requests.status', 'maintenance_requests.created_at', 'maintenance_requests.resolved_date']);

        $tickets = DB::table('tickets')->where('user_id', $user->id)->whereNull('deleted_at')
            ->orderByDesc('created_at')->limit(8)->get(['ticket_no', 'title', 'status', 'created_at']);

        return [
            'scope' => 'this tenant\'s own account',
            'today' => $today->toDateString(),
            'currency' => $this->currency(),
            'tenancy' => [
                'status' => (int) $tenant->status === TENANT_STATUS_ACTIVE ? 'active' : 'not active',
                'property' => $tenant->property,
                'unit' => $tenant->unit,
                'monthly_rent' => (float) $tenant->general_rent,
                'rent_due_day_of_month' => $tenant->due_date,
                'lease_start' => $tenant->lease_start_date,
                'lease_end' => $tenant->lease_end_date,
                'security_deposit' => (float) $tenant->security_deposit,
                'late_fee' => (float) $tenant->late_fee,
            ],
            'balance' => [
                'unpaid_invoices' => $unpaid->count(),
                'unpaid_total' => round($unpaid->sum(fn ($i) => $i->amount + $i->tax_amount + $i->late_fee), 2),
                'overdue_invoices' => $unpaid->filter(fn ($i) => (int) $i->status === INVOICE_STATUS_OVER_DUE || ($i->due_date && Carbon::parse($i->due_date)->lt($today)))->count(),
            ],
            'recent_invoices' => $invoices->map(fn ($i) => [
                'invoice' => $i->invoice_no, 'for' => $i->name, 'month' => $i->month, 'due' => $i->due_date,
                'total' => round($i->amount + $i->tax_amount + $i->late_fee, 2), 'status' => $statusName($i),
            ])->all(),
            'my_maintenance_requests' => $maintenance->map(fn ($m) => [
                'issue' => $m->issue, 'reported' => substr((string) $m->created_at, 0, 10), 'resolved' => $m->resolved_date,
                'status' => match ((int) $m->status) {
                    MAINTENANCE_REQUEST_STATUS_COMPLETE => 'completed',
                    MAINTENANCE_REQUEST_STATUS_INPROGRESS => 'in progress',
                    default => 'pending',
                },
            ])->all(),
            'my_tickets' => $tickets->map(fn ($t) => [
                'ticket' => $t->ticket_no, 'title' => $t->title, 'opened' => substr((string) $t->created_at, 0, 10),
                'status' => match ((int) $t->status) {
                    TICKET_STATUS_CLOSE, TICKET_STATUS_RESOLVED => 'closed',
                    TICKET_STATUS_INPROGRESS => 'in progress',
                    default => 'open',
                },
            ])->all(),
        ];
    }

    /** Pages Tilly may link to, per role. Only routes that exist are included. */
    public function pages($user): array
    {
        $pages = match (self::roleKey($user)) {
            'tenant' => [
                ['tenant.dashboard', 'Dashboard', 'overview of rent, invoices and notices'],
                ['tenant.invoice.index', 'Invoices', 'see invoices and pay rent online'],
                ['tenant.maintenance-request.index', 'Maintenance Request', 'report a repair and follow its progress'],
                ['tenant.ticket.index', 'My Tickets', 'ask the landlord a question or raise a problem'],
                ['tenant.chats.index', 'Chats', 'message the landlord'],
                ['tenant.document.index', 'Documents', 'upload and view personal documents'],
                ['tenant.agreement.index', 'Agreement', 'view and sign the lease agreement'],
                ['tenant.information.index', 'Information', 'useful local information from the landlord'],
            ],
            'admin' => [
                ['admin.dashboard', 'Dashboard', 'platform overview'],
                ['admin.ai.index', 'AI Insights', 'AI report on the platform'],
                ['admin.owner.index', 'Owners', 'add, edit or remove property owners'],
                ['admin.packages.index', 'Packages', 'create and edit subscription packages'],
                ['admin.subscriptions.orders', 'All Orders', 'subscription orders and payments, approve bank payments'],
                ['admin.packages.owner', 'Owner Packages', 'which package each owner is on'],
                ['admin.setting.general-setting', 'Settings', 'app name, logo, currency, email, payment gateways'],
                ['admin.setting.ai.setting', 'AI Setting', 'AI provider, model and key'],
                ['admin.language.index', 'Languages', 'languages and translations'],
            ],
            default => [
                ['owner.dashboard', 'Dashboard', 'portfolio overview'],
                ['owner.ai.index', 'AI Insights', 'AI portfolio report'],
                ['owner.property.allProperty', 'All Properties', 'view, add, edit or delete properties'],
                ['owner.property.add', 'Add Property', 'add a new property and its units'],
                ['owner.property.allUnit', 'All Units', 'every unit and who rents it'],
                ['owner.tenant.index', 'Tenants', 'view tenants, add a tenant, close a tenancy'],
                ['owner.tenant.create', 'Add Tenant', 'add a new tenant to a unit'],
                ['owner.invoice.index', 'Invoices', 'create, send and track invoices, mark as paid'],
                ['owner.invoice.recurring-setting.index', 'Recurring Invoices', 'set up automatic monthly rent invoices'],
                ['owner.expense.index', 'Expenses', 'record property expenses'],
                ['owner.maintenance-request.index', 'Maintenance Requests', 'repairs reported by tenants'],
                ['owner.maintainer.index', 'Maintenance Persons', 'people who do repairs'],
                ['owner.ticket.index', 'Tickets', 'questions and issues from tenants'],
                ['owner.noticeboard.index', 'Notice Board', 'post notices to tenants'],
                ['owner.documents.index', 'Documents', 'tenant documents'],
                ['owner.agreement.index', 'Agreements', 'lease agreements'],
                ['owner.reports.earning', 'Reports', 'earnings, expenses, occupancy and more'],
                ['owner.subscription.index', 'My Subscription', 'Calyx plan and billing'],
            ],
        };
        $pages[] = ['profile', 'My Profile', 'personal details and photo'];
        $pages[] = ['change-password', 'Change Password', 'change login password'];

        return collect($pages)
            ->filter(fn ($p) => Route::has($p[0]))
            ->map(fn ($p) => ['label' => $p[1], 'url' => route($p[0]), 'about' => $p[2]])
            ->values()->all();
    }

    private function currency(): string
    {
        $currency = DB::table('currencies')->whereNull('deleted_at')->where('current_currency', ACTIVE)->first(['currency_code', 'symbol']);
        return $currency ? trim($currency->currency_code . ' (' . trim($currency->symbol) . ')') : 'the app currency';
    }
}
