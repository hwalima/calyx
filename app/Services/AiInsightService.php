<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds the figures the AI analyses and turns its answers into safe HTML.
 *
 * Only aggregates leave the server: counts, sums, dates and property/package names.
 * Tenant and owner names, emails and phone numbers are never included.
 */
class AiInsightService
{
    private const MONTHS = 6;

    /* ------------------------------------------------------------------ */
    /*  Snapshots                                                          */
    /* ------------------------------------------------------------------ */

    public function ownerSnapshot(int $ownerId): array
    {
        $today = Carbon::today();
        $from = $today->copy()->startOfMonth()->subMonths(self::MONTHS - 1);

        $properties = DB::table('properties')
            ->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->get(['id', 'name', 'property_type']);
        $propertyIds = $properties->pluck('id');

        $units = DB::table('property_units')
            ->whereIn('property_id', $propertyIds)->whereNull('deleted_at')
            ->get(['id', 'property_id', 'general_rent']);

        $activeTenants = DB::table('tenants')
            ->where('owner_user_id', $ownerId)->where('status', TENANT_STATUS_ACTIVE)->whereNull('deleted_at')
            ->get(['id', 'property_id', 'unit_id', 'general_rent', 'lease_end_date']);

        $invoiceBase = DB::table('invoices')->where('owner_user_id', $ownerId)->whereNull('deleted_at');
        $invoiceTotal = DB::raw('COALESCE(SUM(amount + COALESCE(tax_amount,0) + COALESCE(late_fee,0)),0) as total');

        $invoicesByMonth = (clone $invoiceBase)
            ->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, status, COUNT(*) as count")
            ->addSelect($invoiceTotal)
            ->groupBy('month', 'status')->orderBy('month')->get();

        $overdue = (clone $invoiceBase)
            ->where(function ($q) use ($today) {
                $q->where('status', INVOICE_STATUS_OVER_DUE)
                    ->orWhere(fn ($q) => $q->where('status', INVOICE_STATUS_PENDING)->whereDate('due_date', '<', $today));
            })
            ->selectRaw('COUNT(*) as count, MIN(due_date) as oldest_due, property_id')
            ->addSelect($invoiceTotal)
            ->groupBy('property_id')->get();

        $expensesByMonth = DB::table('expenses')
            ->where('owner_user_id', $ownerId)->whereNull('deleted_at')->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COALESCE(SUM(total_amount),0) as total, COUNT(*) as count")
            ->groupBy('month')->orderBy('month')->get();

        $expensesByType = DB::table('expenses')
            ->leftJoin('expense_types', 'expense_types.id', '=', 'expenses.expense_type_id')
            ->where('expenses.owner_user_id', $ownerId)->whereNull('expenses.deleted_at')
            ->where('expenses.created_at', '>=', $from)
            ->selectRaw("COALESCE(expense_types.name, 'Other') as type, COALESCE(SUM(expenses.total_amount),0) as total")
            ->groupBy('type')->orderByDesc('total')->limit(8)->get();

        $expensesByProperty = DB::table('expenses')
            ->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->where('created_at', '>=', $today->copy()->subDays(90))
            ->selectRaw('property_id, COALESCE(SUM(total_amount),0) as total')
            ->groupBy('property_id')->pluck('total', 'property_id');

        $maintenance = DB::table('maintenance_requests')
            ->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->get(['property_id', 'status', 'created_at', 'resolved_date']);
        $openMaintenance = $maintenance->where('status', '!=', MAINTENANCE_REQUEST_STATUS_COMPLETE);
        $resolved = $maintenance->where('status', MAINTENANCE_REQUEST_STATUS_COMPLETE)->filter(fn ($m) => $m->resolved_date);
        $avgResolveDays = $resolved->count()
            ? round($resolved->avg(fn ($m) => Carbon::parse($m->created_at)->diffInDays(Carbon::parse($m->resolved_date))), 1)
            : null;

        $tickets = DB::table('tickets')
            ->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count', 'status');

        $leasesEnding = $activeTenants->filter(function ($t) use ($today) {
            return $t->lease_end_date && Carbon::parse($t->lease_end_date)->between($today, $today->copy()->addDays(60));
        });

        $perProperty = $properties->map(function ($p) use ($units, $activeTenants, $overdue, $expensesByProperty, $openMaintenance) {
            $pUnits = $units->where('property_id', $p->id);
            $pTenants = $activeTenants->where('property_id', $p->id);
            $pOverdue = $overdue->firstWhere('property_id', $p->id);
            return [
                'property' => $p->name,
                'type' => (int) $p->property_type === PROPERTY_TYPE_LEASE ? 'leased' : 'owned',
                'units' => $pUnits->count(),
                'occupied_units' => $pTenants->pluck('unit_id')->unique()->count(),
                'monthly_rent_roll' => round((float) $pTenants->sum('general_rent'), 2),
                'listed_rent_of_vacant_units' => round((float) $pUnits->whereNotIn('id', $pTenants->pluck('unit_id'))->sum('general_rent'), 2),
                'overdue_invoices' => (int) ($pOverdue->count ?? 0),
                'overdue_amount' => round((float) ($pOverdue->total ?? 0), 2),
                'expenses_last_90_days' => round((float) ($expensesByProperty[$p->id] ?? 0), 2),
                'open_maintenance_requests' => $openMaintenance->where('property_id', $p->id)->count(),
            ];
        })->values()->all();

        $unitCount = $units->count();
        $occupied = $activeTenants->pluck('unit_id')->unique()->count();

        return [
            'scope' => 'owner portfolio',
            'today' => $today->toDateString(),
            'currency' => $this->currency(),
            'portfolio' => [
                'properties' => $properties->count(),
                'units' => $unitCount,
                'occupied_units' => $occupied,
                'vacant_units' => max($unitCount - $occupied, 0),
                'occupancy_percent' => $unitCount ? round($occupied / $unitCount * 100, 1) : 0,
                'active_tenants' => $activeTenants->count(),
                'monthly_rent_roll' => round((float) $activeTenants->sum('general_rent'), 2),
                'leases_ending_next_60_days' => $leasesEnding->count(),
            ],
            'invoices_by_month' => $this->invoiceMonths($invoicesByMonth, $from),
            'overdue_now' => [
                'invoices' => (int) $overdue->sum('count'),
                'amount' => round((float) $overdue->sum('total'), 2),
                'oldest_due_date' => $overdue->min('oldest_due'),
            ],
            'expenses_by_month' => $expensesByMonth->map(fn ($e) => ['month' => $e->month, 'total' => round((float) $e->total, 2), 'count' => (int) $e->count])->all(),
            'expenses_by_type_last_6_months' => $expensesByType->map(fn ($e) => ['type' => $e->type, 'total' => round((float) $e->total, 2)])->all(),
            'maintenance' => [
                'open' => $openMaintenance->count(),
                'open_older_than_14_days' => $openMaintenance->filter(fn ($m) => Carbon::parse($m->created_at)->lt(Carbon::today()->subDays(14)))->count(),
                'in_progress' => $maintenance->where('status', MAINTENANCE_REQUEST_STATUS_INPROGRESS)->count(),
                'completed_total' => $resolved->count(),
                'average_days_to_resolve' => $avgResolveDays,
            ],
            'support_tickets' => [
                'open' => (int) (($tickets[TICKET_STATUS_OPEN] ?? 0) + ($tickets[TICKET_STATUS_REOPEN] ?? 0)),
                'in_progress' => (int) ($tickets[TICKET_STATUS_INPROGRESS] ?? 0),
            ],
            'properties' => $perProperty,
        ];
    }

    public function adminSnapshot(): array
    {
        $today = Carbon::today();
        $from = $today->copy()->startOfMonth()->subMonths(self::MONTHS - 1);

        $owners = DB::table('users')->where('role', USER_ROLE_OWNER)->whereNull('deleted_at');

        $newOwners = (clone $owners)->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count")
            ->groupBy('month')->orderBy('month')->pluck('count', 'month');

        $revenue = DB::table('subscription_orders')->whereNull('deleted_at')
            ->where('payment_status', ORDER_PAYMENT_STATUS_PAID)->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as orders, COALESCE(SUM(total),0) as total")
            ->groupBy('month')->orderBy('month')->get();

        $activePackages = DB::table('owner_packages')->whereNull('deleted_at')
            ->where('status', ACTIVE)->whereDate('end_date', '>=', $today);

        $byPackage = (clone $activePackages)
            ->selectRaw('name, is_trail, COUNT(*) as owners')
            ->groupBy('name', 'is_trail')->orderByDesc('owners')->get();

        $collected = DB::table('invoices')->whereNull('deleted_at')
            ->where('status', INVOICE_STATUS_PAID)->where('updated_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(updated_at, '%Y-%m') as month, COUNT(*) as invoices, COALESCE(SUM(amount + COALESCE(tax_amount,0)),0) as total")
            ->groupBy('month')->orderBy('month')->get();

        $units = DB::table('property_units')->whereNull('deleted_at')->count();
        $occupied = DB::table('tenants')->whereNull('deleted_at')->where('status', TENANT_STATUS_ACTIVE)->distinct()->count('unit_id');

        return [
            'scope' => 'whole Calyx platform (all property owners)',
            'today' => $today->toDateString(),
            'currency' => $this->currency(),
            'owners' => [
                'total' => (clone $owners)->count(),
                'active_last_30_days' => (clone $owners)->where('last_seen', '>=', $today->copy()->subDays(30))->count(),
                'new_by_month' => $this->fillMonths($newOwners->all(), $from),
                'with_active_subscription' => (clone $activePackages)->distinct()->count('user_id'),
                'on_trial' => (clone $activePackages)->where('is_trail', ACTIVE)->distinct()->count('user_id'),
                'subscriptions_ending_next_30_days' => (clone $activePackages)->whereDate('end_date', '<=', $today->copy()->addDays(30))->count(),
            ],
            'subscriptions_by_package' => $byPackage->map(fn ($p) => ['package' => $p->name, 'trial' => (bool) $p->is_trail, 'owners' => (int) $p->owners])->all(),
            'subscription_revenue_by_month' => $revenue->map(fn ($r) => ['month' => $r->month, 'orders' => (int) $r->orders, 'total' => round((float) $r->total, 2)])->all(),
            'pending_subscription_orders' => DB::table('subscription_orders')->whereNull('deleted_at')->where('payment_status', ORDER_PAYMENT_STATUS_PENDING)->count(),
            'platform_usage' => [
                'properties' => DB::table('properties')->whereNull('deleted_at')->count(),
                'units' => $units,
                'occupied_units' => $occupied,
                'occupancy_percent' => $units ? round($occupied / $units * 100, 1) : 0,
                'active_tenants' => DB::table('tenants')->whereNull('deleted_at')->where('status', TENANT_STATUS_ACTIVE)->count(),
                'open_maintenance_requests' => DB::table('maintenance_requests')->whereNull('deleted_at')->where('status', '!=', MAINTENANCE_REQUEST_STATUS_COMPLETE)->count(),
            ],
            'rent_collected_by_owners_by_month' => $collected->map(fn ($c) => ['month' => $c->month, 'invoices' => (int) $c->invoices, 'total' => round((float) $c->total, 2)])->all(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Prompts                                                            */
    /* ------------------------------------------------------------------ */

    public function systemPrompt(string $scope, array $snapshot): string
    {
        $who = $scope === 'admin'
            ? 'the administrator of Calyx Properties, a property management platform used by many property owners in Southern Africa'
            : 'a property owner who manages their rental portfolio in Calyx Properties';
        $language = optional(selectedLanguage())->name ?: 'English';

        return implode("\n", [
            "You are Calyx's analyst. You advise $who.",
            'Use only the figures in the JSON below. Never invent numbers. If something cannot be answered from the data, say what is missing.',
            'Money is in ' . $snapshot['currency'] . '. Write amounts with that currency. Today is ' . $snapshot['today'] . '.',
            'Be specific: name properties, months and amounts. Prefer short paragraphs and bullet lists. Use Markdown headings (##) for sections. No tables wider than 4 columns.',
            "Write in $language.",
            '',
            'DATA:',
            json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ]);
    }

    public function reportPrompt(string $scope): string
    {
        return $scope === 'admin'
            ? 'Write a short platform report with these sections: "Summary" (3 sentences), "Needs attention" (the most urgent issues, highest impact first), "Growth and revenue" (trends in owners and subscription revenue), "Next steps" (3 to 5 concrete actions for the admin). Keep it under 350 words.'
            : 'Write a short portfolio report with these sections: "Summary" (3 sentences), "Needs attention" (overdue rent, vacancies, slow maintenance, leases ending; highest impact first), "Money" (income vs expenses trend and the biggest cost types), "Next steps" (3 to 5 concrete actions). Keep it under 350 words.';
    }

    public function suggestions(string $scope): array
    {
        return $scope === 'admin'
            ? [__('Which packages bring in the most revenue?'), __('Are we losing owners? What does the trend show?'), __('Which subscriptions should we follow up on this month?')]
            : [__('Which property is costing me the most?'), __('How can I reduce my vacancies?'), __('Who should I follow up on for overdue rent first?'), __('What will next month look like?')];
    }

    /* ------------------------------------------------------------------ */
    /*  Helpers                                                            */
    /* ------------------------------------------------------------------ */

    public function cacheKey(string $scope, int $id): string
    {
        return "cx_ai_report_{$scope}_{$id}_" . (selectedLanguage()->code ?? 'en');
    }

    public function cached(string $scope, int $id): ?array
    {
        return Cache::get($this->cacheKey($scope, $id));
    }

    public function remember(string $scope, int $id, array $report): void
    {
        Cache::put($this->cacheKey($scope, $id), $report, now()->addHours(12));
    }

    /** Markdown from the model, rendered without any raw HTML or unsafe links. */
    public function toHtml(string $markdown): string
    {
        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);
    }

    private function currency(): string
    {
        $currency = DB::table('currencies')->whereNull('deleted_at')->where('current_currency', ACTIVE)->first(['currency_code', 'symbol']);
        if (!$currency) {
            return 'the app currency';
        }
        return trim($currency->currency_code . ' (' . trim($currency->symbol) . ')');
    }

    private function invoiceMonths($rows, Carbon $from): array
    {
        $months = [];
        for ($m = $from->copy(); $m->lte(Carbon::today()); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'issued' => 0, 'issued_count' => 0, 'paid' => 0, 'pending' => 0, 'overdue' => 0];
        }
        foreach ($rows as $r) {
            if (!isset($months[$r->month])) {
                continue;
            }
            $total = round((float) $r->total, 2);
            $months[$r->month]['issued'] += $total;
            $months[$r->month]['issued_count'] += (int) $r->count;
            $bucket = match ((int) $r->status) {
                INVOICE_STATUS_PAID => 'paid',
                INVOICE_STATUS_OVER_DUE => 'overdue',
                default => 'pending',
            };
            $months[$r->month][$bucket] += $total;
        }
        return array_values($months);
    }

    private function fillMonths(array $counts, Carbon $from): array
    {
        $out = [];
        for ($m = $from->copy(); $m->lte(Carbon::today()); $m->addMonth()) {
            $out[] = ['month' => $m->format('Y-m'), 'count' => (int) ($counts[$m->format('Y-m')] ?? 0)];
        }
        return $out;
    }
}
