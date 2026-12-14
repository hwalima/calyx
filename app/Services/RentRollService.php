<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceType;
use App\Models\Order;
use App\Models\Property;
use App\Models\Tenant;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The rent roll: a property's tenants down the side, the months of a year
 * across the top, and what was charged and paid in each month - the same
 * layout as the owner's spreadsheet - so wrong figures can be fixed in place.
 *
 * A month's figures are its invoices (charges) and their payments (orders).
 * A part payment is stored as a paid invoice for the amount received plus an
 * unpaid "balance" invoice for the rest (parent_invoice_id points back), so
 * arrears, statements, reminders and the dashboard all stay right unchanged.
 */
class RentRollService
{
    public const MANUAL_GATEWAYS = ['cash', 'bank'];

    private ?int $owner = null;

    /** Read lazily: the controller (and this service) is built before the auth middleware runs. */
    private function owner(): int
    {
        return $this->owner ??= (int) getOwnerUserId();
    }

    public function properties(): Collection
    {
        return Property::where('owner_user_id', $this->owner())->orderBy('name')->get(['id', 'name']);
    }

    /** Years that have invoices for the property, plus this year. */
    public function years(int $propertyId): array
    {
        $years = DB::table('invoices')->where('owner_user_id', $this->owner())->where('property_id', $propertyId)
            ->whereNull('deleted_at')->selectRaw('DISTINCT YEAR(created_at) y')->pluck('y')->map(fn ($y) => (int) $y);
        return $years->push((int) now()->year)->unique()->sortDesc()->values()->all();
    }

    public function gateways(): Collection
    {
        return Gateway::where('owner_user_id', $this->owner())->whereIn('slug', self::MANUAL_GATEWAYS)->get(['id', 'slug', 'title']);
    }

    public function types(): Collection
    {
        return InvoiceType::where('owner_user_id', $this->owner())->orderBy('name')->get(['id', 'name']);
    }

    /**
     * The grid for one property and year. Each row: the tenant, the balance
     * brought forward from earlier years, one cell per month, and totals.
     */
    public function grid(int $propertyId, int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = $start->copy()->endOfYear();

        $invoices = $this->invoices(fn ($q) => $q->where('invoices.property_id', $propertyId)
            ->where('invoices.created_at', '<=', $end));

        $byTenant = $invoices->groupBy('tenant_id');
        $tenantIds = $byTenant->keys()->merge(
            Tenant::where('owner_user_id', $this->owner())->where('property_id', $propertyId)
                ->where('status', TENANT_STATUS_ACTIVE)->pluck('id')
        )->unique();

        $tenants = Tenant::whereIn('tenants.id', $tenantIds)->where('tenants.owner_user_id', $this->owner())
            ->leftJoin('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->get(['tenants.id', 'tenants.status', 'tenants.general_rent', 'users.first_name', 'users.last_name', 'property_units.unit_name']);

        $rows = [];
        foreach ($tenants as $t) {
            $list = $byTenant->get($t->id, collect());
            $earlier = $list->filter(fn ($i) => $i->issued->lt($start));
            $thisYear = $list->filter(fn ($i) => $i->issued->gte($start));
            // Skip moved-out tenants with nothing this year and nothing owing.
            $bf = round($earlier->sum('outstanding'), 2);
            if ((int) $t->status !== TENANT_STATUS_ACTIVE && $thisYear->isEmpty() && $bf <= 0) {
                continue;
            }
            $cells = [];
            for ($m = 1; $m <= 12; $m++) {
                $inMonth = $thisYear->filter(fn ($i) => (int) $i->issued->month === $m);
                $charged = round($inMonth->sum('total'), 2);
                $paid = round($inMonth->sum('paid'), 2);
                $cells[$m] = [
                    'charged' => $charged,
                    'paid' => $paid,
                    'owing' => round($charged - $paid, 2),
                    'count' => $inMonth->whereNull('parent_invoice_id')->count(),
                    'state' => $inMonth->isEmpty() ? 'none' : ($paid >= $charged ? 'paid' : ($paid > 0 ? 'part' : 'unpaid')),
                    'future' => Carbon::create($year, $m, 1)->gt(now()),
                ];
            }
            $charged = round($thisYear->sum('total'), 2);
            $paid = round($thisYear->sum('paid'), 2);
            $rows[] = [
                'tenant_id' => $t->id,
                'name' => trim($t->first_name . ' ' . $t->last_name) ?: __('Tenant'),
                'unit' => $t->unit_name ?: '—',
                'active' => (int) $t->status === TENANT_STATUS_ACTIVE,
                'rent' => (float) $t->general_rent,
                'bf' => $bf,
                'cells' => $cells,
                'charged' => $charged,
                'paid' => $paid,
                'balance' => round($bf + $charged - $paid, 2),
            ];
        }
        usort($rows, fn ($a, $b) => ($b['active'] <=> $a['active']) ?: strnatcasecmp($a['unit'], $b['unit']) ?: strcasecmp($a['name'], $b['name']));

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = [
                'label' => Carbon::create($year, $m, 1)->format('M'),
                'charged' => round(collect($rows)->sum(fn ($r) => $r['cells'][$m]['charged']), 2),
                'paid' => round(collect($rows)->sum(fn ($r) => $r['cells'][$m]['paid']), 2),
            ];
        }

        return [
            'rows' => $rows,
            'months' => $months,
            'totals' => [
                'bf' => round(collect($rows)->sum('bf'), 2),
                'charged' => round(collect($rows)->sum('charged'), 2),
                'paid' => round(collect($rows)->sum('paid'), 2),
                'balance' => round(collect($rows)->sum('balance'), 2),
            ],
        ];
    }

    /** The charges in one tenant's month, for the editor. A balance invoice is folded into the charge it came from. */
    public function cell(int $tenantId, int $year, int $month): array
    {
        $tenant = $this->tenant($tenantId);
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $rows = $this->invoices(fn ($q) => $q->where('invoices.tenant_id', $tenant->id)
            ->whereBetween('invoices.created_at', [$from, $from->copy()->endOfMonth()]));

        $children = $rows->whereNotNull('parent_invoice_id')->groupBy('parent_invoice_id');
        $lines = [];
        foreach ($rows->whereNull('parent_invoice_id') as $inv) {
            $kids = $children->get($inv->id, collect());
            $paidAt = $inv->paid_at ?? $kids->first(fn ($k) => $k->paid > 0)?->paid_at;
            $lines[] = [
                'invoice_id' => $inv->id,
                'invoice_no' => $inv->invoice_no,
                'type_id' => $inv->type_id,
                'type' => $inv->type_name ?: __('Charge'),
                'description' => $inv->description,
                'charge' => round($inv->total + $kids->sum('total'), 2),
                'paid' => round($inv->paid + $kids->sum('paid'), 2),
                'paid_at' => $paidAt ? Carbon::parse($paidAt)->toDateString() : null,
                'gateway_id' => $inv->gateway_id ?: $kids->first(fn ($k) => $k->gateway_id)?->gateway_id,
                'late_fee' => round((float) $inv->late_fee, 2),
                'locked' => $this->lockReason($inv, $kids),
                'print_url' => route('owner.invoice.print', $inv->id),
            ];
        }
        // A balance invoice whose original was deleted elsewhere: show it on its own.
        foreach ($rows->whereNotNull('parent_invoice_id')->filter(fn ($c) => !$rows->contains('id', $c->parent_invoice_id)) as $orphan) {
            $lines[] = [
                'invoice_id' => $orphan->id, 'invoice_no' => $orphan->invoice_no, 'type_id' => $orphan->type_id,
                'type' => $orphan->type_name ?: __('Charge'), 'description' => $orphan->description,
                'charge' => $orphan->total, 'paid' => $orphan->paid,
                'paid_at' => $orphan->paid_at ? Carbon::parse($orphan->paid_at)->toDateString() : null,
                'gateway_id' => $orphan->gateway_id, 'late_fee' => round((float) $orphan->late_fee, 2),
                'locked' => $this->lockReason($orphan, collect()), 'print_url' => route('owner.invoice.print', $orphan->id),
            ];
        }

        return [
            'tenant' => ['id' => $tenant->id, 'name' => trim(optional($tenant->user)->first_name . ' ' . optional($tenant->user)->last_name), 'rent' => (float) $tenant->general_rent],
            'period' => $from->format('Y-m'),
            'label' => $from->format('F Y'),
            'lines' => $lines,
            'history' => $this->history($tenant->id, $from->format('Y-m')),
        ];
    }

    /**
     * Save the corrected charges for one tenant's month.
     * $lines: [{invoice_id?, type_id, description?, charge, paid, paid_at?, gateway_id?, remove?}]
     */
    public function save(int $tenantId, int $year, int $month, array $lines, ?string $note): array
    {
        $tenant = $this->tenant($tenantId);
        if (!$tenant->user_id) {
            throw new Exception(__('This tenant has no user account, so payments cannot be recorded.'));
        }
        $period = Carbon::create($year, $month, 1, 8);
        if ($period->copy()->startOfMonth()->gt(now()->endOfMonth())) {
            throw new Exception(__('You can only correct months up to this one.'));
        }
        $gateways = $this->gateways()->keyBy('id');
        $defaultGateway = $this->gateways()->firstWhere('slug', 'cash')?->id ?? $gateways->keys()->first();

        $changed = 0;
        DB::transaction(function () use ($tenant, $period, $lines, $note, $gateways, $defaultGateway, &$changed) {
            foreach ($lines as $line) {
                $remove = !empty($line['remove']);
                $charge = round((float) ($line['charge'] ?? 0), 2);
                $paid = round((float) ($line['paid'] ?? 0), 2);
                $gatewayId = (int) ($line['gateway_id'] ?? 0) ?: $defaultGateway;
                if (!$remove) {
                    if ($charge <= 0) {
                        throw new Exception(__('A charge must be more than zero. Use Remove to take a charge away.'));
                    }
                    if ($paid < 0 || $paid > $charge) {
                        throw new Exception(__('The amount paid must be between 0 and the charge (:amount).', ['amount' => cxMoney($charge)]));
                    }
                    if (!$gateways->has($gatewayId)) {
                        throw new Exception(__('Set up the Cash or Bank payment method first.'));
                    }
                }
                $paidAt = $paid > 0
                    ? (!empty($line['paid_at']) ? Carbon::parse($line['paid_at']) : $period->copy()->day(min(max((int) $tenant->due_date, 1), 28)))
                    : null;
                if ($paidAt && $paidAt->gt(now())) {
                    throw new Exception(__('The payment date cannot be in the future.'));
                }

                if (empty($line['invoice_id'])) {
                    if ($remove) {
                        continue;
                    }
                    $type = InvoiceType::where('owner_user_id', $this->owner())->findOrFail((int) $line['type_id']);
                    $desc = trim((string) ($line['description'] ?? '')) ?: $type->name . ' ' . $period->format('F Y');
                    $invoice = $this->newInvoice($tenant, $period, $charge, $type->id, $desc);
                    $this->apply($invoice, $charge, $paid, $paidAt, $gatewayId, $tenant);
                    $this->log($tenant, $invoice->id, $period, 'added', null, ['charge' => $charge, 'paid' => $paid, 'paid_at' => $paidAt?->toDateString(), 'type' => $type->name], $note);
                    $changed++;
                    continue;
                }

                $invoice = Invoice::where('owner_user_id', $this->owner())->where('tenant_id', $tenant->id)
                    ->lockForUpdate()->findOrFail((int) $line['invoice_id']);
                $kids = Invoice::where('parent_invoice_id', $invoice->id)->lockForUpdate()->get();
                $before = $this->figures($invoice, $kids);
                if ($reason = $this->lockReasonModel($invoice, $kids)) {
                    throw new Exception($reason);
                }

                if ($remove) {
                    foreach ($kids->push($invoice) as $inv) {
                        $this->dropOrder($inv);
                        $inv->delete();
                    }
                    $this->log($tenant, $invoice->id, $period, 'removed', $before, null, $note);
                    $changed++;
                    continue;
                }

                $after = ['charge' => $charge, 'paid' => $paid, 'paid_at' => $paidAt?->toDateString()];
                if ($before['charge'] == $after['charge'] && $before['paid'] == $after['paid']
                    && ($paid == 0 || $before['paid_at'] === $after['paid_at'])
                    && ($paid == 0 || (int) $before['gateway_id'] === $gatewayId)) {
                    continue; // nothing changed on this line
                }
                $this->apply($invoice, $charge, $paid, $paidAt, $gatewayId, $tenant, $kids);
                $this->log($tenant, $invoice->id, $period, 'changed', $before, $after, $note);
                $changed++;
            }
        });

        return ['changed' => $changed];
    }

    /** Make an invoice (and its balance invoice) say: charged $charge, of which $paid was paid on $paidAt. */
    private function apply(Invoice $invoice, float $charge, float $paid, ?Carbon $paidAt, int $gatewayId, Tenant $tenant, ?Collection $kids = null): void
    {
        foreach ($kids ?? collect() as $kid) {
            $this->dropOrder($kid);
            $kid->delete();
        }

        // The late fee is part of what is owed. Keep it on the invoice unless only part is paid,
        // in which case the paid invoice holds exactly what came in and the balance holds the rest.
        $late = round((float) $invoice->late_fee, 2);
        $base = max(round($charge - $late, 2), 0);
        if ($paid >= $charge || $paid <= 0) {
            $this->setAmount($invoice, $base, min($late, $charge));
            $paid > 0 ? $this->pay($invoice, $charge, $paidAt, $gatewayId, $tenant) : $this->unpay($invoice);
            return;
        }

        $this->setAmount($invoice, $paid, 0);
        $this->pay($invoice, $paid, $paidAt, $gatewayId, $tenant);
        $item = $invoice->invoiceItems()->first();
        $balance = $this->newInvoice($tenant, Carbon::parse($invoice->created_at), round($charge - $paid, 2),
            $item?->invoice_type_id ?? $this->types()->first()->id,
            __('Balance of :what', ['what' => $item?->description ?: $invoice->month]), $invoice);
        $this->unpay($balance);
    }

    private function setAmount(Invoice $invoice, float $amount, float $late): void
    {
        $invoice->amount = $amount;
        $invoice->tax_amount = 0;
        $invoice->late_fee = $late;
        $invoice->save();
        $item = $invoice->invoiceItems()->first();
        if ($item) {
            $item->amount = $amount;
            $item->tax_amount = 0;
            $item->save();
        }
    }

    private function pay(Invoice $invoice, float $total, Carbon $paidAt, int $gatewayId, Tenant $tenant): void
    {
        $currency = Currency::where('current_currency', ACTIVE)->value('currency_code') ?? 'ZAR';
        $order = $invoice->order_id ? Order::find($invoice->order_id) : null;
        $order = $order ?: new Order();
        $order->user_id = $tenant->user_id;
        $order->invoice_id = $invoice->id;
        $order->amount = $invoice->amount;
        $order->tax_amount = 0;
        $order->system_currency = $currency;
        $order->gateway_id = $gatewayId;
        $order->gateway_currency = $currency;
        $order->conversion_rate = 1;
        $order->subtotal = $total;
        $order->total = $total;
        $order->transaction_amount = $total;
        $order->payment_status = INVOICE_STATUS_PAID;
        $order->transaction_id = $order->transaction_id ?: 'ADJ' . strtoupper(substr(md5(uniqid('', true)), 0, 12));
        $order->timestamps = false;
        // Keep the time of an unchanged date so the statement order does not jump around.
        $order->created_at = $order->created_at && Carbon::parse($order->created_at)->isSameDay($paidAt)
            ? $order->created_at : $paidAt->copy()->setTime(12, 0);
        $order->updated_at = now();
        $order->save();

        $invoice->order_id = $order->id;
        $invoice->status = INVOICE_STATUS_PAID;
        $invoice->save();
    }

    private function unpay(Invoice $invoice): void
    {
        $order = $invoice->order_id ? Order::find($invoice->order_id) : null;
        // A payment the tenant reported that is still waiting for approval stays attached.
        if ($order && (int) $order->payment_status === INVOICE_STATUS_PAID) {
            $order->delete();
            $invoice->order_id = null;
        }
        $invoice->status = INVOICE_STATUS_PENDING;
        $invoice->save();
    }

    private function dropOrder(Invoice $invoice): void
    {
        if ($invoice->order_id && ($order = Order::find($invoice->order_id))) {
            $order->delete(); // soft delete keeps a trace
        }
    }

    private function newInvoice(Tenant $tenant, Carbon $issued, float $amount, int $typeId, string $description, ?Invoice $parent = null): Invoice
    {
        $issued = $issued->copy();
        $due = $parent ? Carbon::parse($parent->due_date) : $issued->copy()->day(min(max((int) $tenant->due_date, 1), 28));

        $invoice = new Invoice();
        $invoice->name = 'INV';
        $invoice->invoice_no = 'TMP-' . Str::uuid();
        $invoice->tenant_id = $tenant->id;
        $invoice->owner_user_id = $this->owner();
        $invoice->property_id = $parent->property_id ?? $tenant->property_id;
        $invoice->property_unit_id = $parent->property_unit_id ?? $tenant->unit_id;
        $invoice->parent_invoice_id = $parent?->id;
        $invoice->month = $parent->month ?? month($issued->month);
        $invoice->due_date = $due->toDateString();
        $invoice->amount = $amount;
        $invoice->tax_amount = 0;
        $invoice->late_fee = 0;
        $invoice->status = INVOICE_STATUS_PENDING;
        $invoice->created_at = $parent ? $parent->created_at : $issued;
        $invoice->updated_at = now();
        $invoice->save();

        $item = new InvoiceItem();
        $item->invoice_id = $invoice->id;
        $item->invoice_type_id = $typeId;
        $item->amount = $amount;
        $item->tax_amount = 0;
        $item->description = Str::limit($description, 180, '');
        $item->save();

        return $invoice;
    }

    /** Charge, paid, paid date and method of an invoice with its balance invoices. */
    private function figures(Invoice $invoice, Collection $kids): array
    {
        $all = $kids->concat([$invoice]);
        $charge = $all->sum(fn ($i) => (float) $i->amount + (float) $i->late_fee);
        $paid = 0.0;
        $paidAt = null;
        $gateway = null;
        foreach ($all as $i) {
            if ((int) $i->status === INVOICE_STATUS_PAID) {
                $o = $i->order_id ? Order::find($i->order_id) : null;
                $paid += $o ? (float) $o->total : (float) $i->amount + (float) $i->late_fee;
                if ($i->id === $invoice->id || !$paidAt) {
                    $paidAt = $o ? Carbon::parse($o->created_at)->toDateString() : null;
                    $gateway = $o?->gateway_id;
                }
            }
        }
        return ['charge' => round($charge, 2), 'paid' => round($paid, 2), 'paid_at' => $paidAt, 'gateway_id' => $gateway];
    }

    private function lockReason(object $inv, Collection $kids): ?string
    {
        if ((int) $inv->item_count > 1) {
            return __('This invoice has more than one line. Change it on the invoice page.');
        }
        if ($inv->pending_request || $kids->contains(fn ($k) => $k->pending_request)) {
            return __('The tenant has reported a payment for this that is waiting for your approval. Approve or decline it first.');
        }
        return null;
    }

    private function lockReasonModel(Invoice $invoice, Collection $kids): ?string
    {
        if ($invoice->invoiceItems()->count() > 1) {
            return __('This invoice has more than one line. Change it on the invoice page.');
        }
        foreach ($kids->concat([$invoice]) as $i) {
            $o = $i->order_id ? Order::find($i->order_id) : null;
            if ($o && (int) $i->status !== INVOICE_STATUS_PAID && (int) $o->payment_status === INVOICE_STATUS_PENDING) {
                return __('The tenant has reported a payment for this that is waiting for your approval. Approve or decline it first.');
            }
        }
        return null;
    }

    private function log(Tenant $tenant, ?int $invoiceId, Carbon $period, string $action, ?array $before, ?array $after, ?string $note): void
    {
        DB::table('billing_adjustments')->insert([
            'owner_user_id' => $this->owner(),
            'tenant_id' => $tenant->id,
            'invoice_id' => $invoiceId,
            'user_id' => auth()->id(),
            'period' => $period->format('Y-m'),
            'action' => $action,
            'before' => $before ? json_encode($before) : null,
            'after' => $after ? json_encode($after) : null,
            'note' => $note ? Str::limit($note, 250, '') : null,
            'created_at' => now(),
        ]);
    }

    public function history(int $tenantId, ?string $period = null): array
    {
        return DB::table('billing_adjustments')
            ->leftJoin('users', 'users.id', '=', 'billing_adjustments.user_id')
            ->where('billing_adjustments.owner_user_id', $this->owner())
            ->where('billing_adjustments.tenant_id', $tenantId)
            ->when($period, fn ($q) => $q->where('period', $period))
            ->orderByDesc('billing_adjustments.id')->limit(30)
            ->get(['billing_adjustments.*', 'users.first_name', 'users.last_name'])
            ->map(function ($r) {
                $b = $r->before ? json_decode($r->before, true) : null;
                $a = $r->after ? json_decode($r->after, true) : null;
                $money = fn ($x) => $x ? cxMoney($x['charge']) . ' ' . __('charged') . ', ' . cxMoney($x['paid']) . ' ' . __('paid') : '';
                return [
                    'when' => ChatService::local(Carbon::parse($r->created_at))->format('j M Y H:i'),
                    'who' => trim($r->first_name . ' ' . $r->last_name),
                    'period' => Carbon::createFromFormat('Y-m', $r->period)->format('M Y'),
                    'text' => match ($r->action) {
                        'added' => __('Added') . ': ' . $money($a),
                        'removed' => __('Removed') . ': ' . $money($b),
                        default => $money($b) . ' → ' . $money($a),
                    },
                    'note' => $r->note,
                ];
            })->all();
    }

    private function tenant(int $id): Tenant
    {
        return Tenant::where('owner_user_id', $this->owner())->findOrFail($id);
    }

    /** Invoices with their payment and their single item, ready for the grid. */
    private function invoices(callable $scope): Collection
    {
        $q = DB::table('invoices')
            ->where('invoices.owner_user_id', $this->owner())
            ->whereNull('invoices.deleted_at')
            ->leftJoin('orders', function ($j) {
                $j->on('orders.id', '=', 'invoices.order_id')->whereNull('orders.deleted_at');
            })
            ->select([
                'invoices.id', 'invoices.invoice_no', 'invoices.tenant_id', 'invoices.parent_invoice_id', 'invoices.status',
                'invoices.amount', 'invoices.late_fee', 'invoices.created_at', 'invoices.month',
                'orders.total as order_total', 'orders.created_at as paid_at', 'orders.gateway_id', 'orders.payment_status',
                DB::raw('(SELECT COUNT(*) FROM invoice_items ii WHERE ii.invoice_id = invoices.id AND ii.deleted_at IS NULL) as item_count'),
                DB::raw('(SELECT ii.invoice_type_id FROM invoice_items ii WHERE ii.invoice_id = invoices.id AND ii.deleted_at IS NULL ORDER BY ii.id LIMIT 1) as type_id'),
                DB::raw('(SELECT ii.description FROM invoice_items ii WHERE ii.invoice_id = invoices.id AND ii.deleted_at IS NULL ORDER BY ii.id LIMIT 1) as description'),
                DB::raw('(SELECT it.name FROM invoice_items ii JOIN invoice_types it ON it.id = ii.invoice_type_id WHERE ii.invoice_id = invoices.id AND ii.deleted_at IS NULL ORDER BY ii.id LIMIT 1) as type_name'),
            ])
            ->orderBy('invoices.created_at')->orderBy('invoices.id');
        $scope($q);
        return $q->get()
            ->map(function ($r) {
                $r->issued = Carbon::parse($r->created_at);
                $r->total = round((float) $r->amount + (float) $r->late_fee, 2);
                $isPaid = (int) $r->status === INVOICE_STATUS_PAID;
                $r->paid = $isPaid ? round((float) ($r->order_total ?? $r->total), 2) : 0.0;
                $r->paid_at = $isPaid ? $r->paid_at : null;
                $r->outstanding = round($r->total - $r->paid, 2);
                $r->pending_request = !$isPaid && $r->payment_status !== null && (int) $r->payment_status === INVOICE_STATUS_PENDING;
                return $r;
            });
    }
}
