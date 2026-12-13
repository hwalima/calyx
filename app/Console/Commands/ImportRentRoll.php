<?php

namespace App\Console\Commands;

use App\Models\Currency;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceType;
use App\Models\Order;
use App\Models\Property;
use App\Models\PropertyDetail;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use App\Models\TenantDetails;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Imports a rent roll dataset (JSON produced from the owner's monthly spreadsheet).
 *
 * Safe to re-run: properties, units, tenants, invoices and expenses are matched
 * before anything is created, so a second run only adds what is missing.
 * Unpaid months become pending invoices dated in the past, which Calyx shows as
 * overdue; invoice reminders only fire for due dates today or later, so none go out.
 */
class ImportRentRoll extends Command
{
    protected $signature = 'calyx:import-rent-roll {file : Path to the rent roll JSON}
        {--owner= : Owner email (defaults to the only property owner)}
        {--owner-id= : Owner user id, instead of --owner}
        {--rent-type=Rent : Invoice type name to book rent under}
        {--dry-run : Show what would change, then roll back}';

    protected $description = 'Import properties, units, tenants, rent payments and expenses from a rent roll dataset';

    private array $stats = [];
    private int $ownerId;
    private ?int $cashGatewayId = null;
    private string $currency = 'ZAR';

    public function handle()
    {
        $path = $this->argument('file');
        if (!is_file($path)) {
            $this->error("File not found: $path");
            return 1;
        }
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data) || empty($data['properties'])) {
            $this->error('Not a rent roll dataset.');
            return 1;
        }

        $owner = $this->option('owner-id')
            ? User::where('id', $this->option('owner-id'))->where('role', USER_ROLE_OWNER)->first()
            : ($this->option('owner')
            ? User::where('email', $this->option('owner'))->where('role', USER_ROLE_OWNER)->first()
            : (User::where('role', USER_ROLE_OWNER)->count() === 1 ? User::where('role', USER_ROLE_OWNER)->first() : null));
        if (!$owner) {
            $this->error('Pick the property owner with --owner=<email>.');
            return 1;
        }
        $this->ownerId = $owner->owner_user_id ?: $owner->id;
        $this->cashGatewayId = Gateway::where('owner_user_id', $this->ownerId)->where('slug', 'cash')->value('id');
        $this->currency = Currency::where('current_currency', ACTIVE)->value('currency_code') ?? 'ZAR';
        $this->info("Owner: {$owner->email} (#{$this->ownerId})" . ($this->option('dry-run') ? '  [dry run]' : ''));

        DB::beginTransaction();
        try {
            foreach ($data['properties'] as $p) {
                $this->importProperty($p);
            }
            if ($this->option('dry-run')) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            return 1;
        }

        $this->table(['What', 'Count'], collect($this->stats)->map(fn ($v, $k) => [$k, $v])->values()->all());
        foreach ($data['notes'] ?? [] as $note) {
            $this->line("  note: $note");
        }
        $this->info($this->option('dry-run') ? 'Dry run: nothing was saved.' : 'Import complete.');
        return 0;
    }

    private function bump(string $key, int $n = 1): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $n;
    }

    private function importProperty(array $p): void
    {
        $property = Property::where('owner_user_id', $this->ownerId)
            ->whereIn('name', array_merge([$p['name']], $p['aliases'] ?? []))->first();
        $isNew = !$property;
        if ($isNew) {
            $property = new Property();
            $property->owner_user_id = $this->ownerId;
            $property->property_type = PROPERTY_TYPE_OWN;
            $property->name = $p['name'];
            $property->description = 'Imported from the ' . $p['name'] . ' rent roll.';
            $property->status = PROPERTY_STATUS_ACTIVE;
            $property->number_of_unit = count($p['units']);
            $property->unit_type = count($p['units']) > 1 ? PROPERTY_UNIT_TYPE_MULTIPLE : PROPERTY_UNIT_TYPE_SINGLE;
            $property->save();
            $this->bump('properties created');
        }

        $detail = PropertyDetail::where('property_id', $property->id)->first() ?? new PropertyDetail();
        if (!$detail->exists || !$detail->address) {
            $detail->property_id = $property->id;
            $detail->lease_amount = $detail->lease_amount ?? 0;
            $detail->country_id = 'South Africa';
            $detail->state_id = $p['state'];
            $detail->city_id = $p['city'];
            $detail->zip_code = $p['zip'];
            $detail->address = $p['address'];
            $detail->save();
        }

        // Units: match by name ("Unit 01" = "unit 1" = "01"); where the dataset allows it,
        // allocate unmatched existing units in order; otherwise create.
        $existing = PropertyUnit::where('property_id', $property->id)->orderBy('id')->get();
        $wanted = collect($p['units'])->map(fn ($u) => $this->unitKey($u['name']));
        $spare = $existing->filter(fn ($u) => !$wanted->contains($this->unitKey($u->unit_name))
            && !Tenant::where('unit_id', $u->id)->where('status', TENANT_STATUS_ACTIVE)->exists())->values();
        if (empty($p['allocate_spare_units'])) {
            $spare = collect();
        }

        foreach ($p['units'] as $u) {
            $unit = $existing->first(fn ($e) => $this->unitKey($e->unit_name) === $this->unitKey($u['name']));
            if (!$unit && $spare->isNotEmpty()) {
                $unit = $spare->shift();
                $this->line("  {$p['name']}: renamed unit '{$unit->unit_name}' to '{$u['name']}'");
                $unit->unit_name = $u['name'];
                $this->bump('units renamed');
            } elseif (!$unit) {
                $unit = new PropertyUnit();
                $unit->property_id = $property->id;
                $unit->unit_name = $u['name'];
                $this->bump('units created');
            }
            $unit->bedroom = $unit->bedroom ?: $u['bedroom'];
            $unit->bath = $unit->bath ?: $u['bath'];
            $unit->kitchen = $unit->kitchen ?: $u['kitchen'];
            if ((float) $unit->general_rent == 0) {
                $unit->general_rent = $u['general_rent'];
            }
            $unit->rent_type = $unit->rent_type ?: PROPERTY_UNIT_RENT_TYPE_MONTHLY;
            $unit->monthly_due_day = $unit->monthly_due_day ?: 1;
            $unit->security_deposit_type = $unit->security_deposit_type ?? TYPE_FIXED;
            $unit->late_fee_type = $unit->late_fee_type ?? TYPE_FIXED;
            $unit->save();

            if ($u['tenant']) {
                $this->importTenant($property, $unit, $u['tenant']);
            }
        }

        $property->number_of_unit = PropertyUnit::where('property_id', $property->id)->count();
        $property->unit_type = $property->number_of_unit > 1 ? PROPERTY_UNIT_TYPE_MULTIPLE : PROPERTY_UNIT_TYPE_SINGLE;
        $property->save();

        foreach ($p['expenses'] as $e) {
            $this->importExpense($property, $e);
        }
    }

    private function unitKey(string $name): string
    {
        $n = strtolower(trim($name));
        if (preg_match('/^(?:unit\s*)?0*(\d+)$/', $n, $m)) {
            return 'unit' . $m[1];
        }
        return preg_replace('/[^a-z0-9]/', '', $n);
    }

    private function importTenant(Property $property, PropertyUnit $unit, array $t): void
    {
        $tenant = Tenant::where('owner_user_id', $this->ownerId)->where('unit_id', $unit->id)
            ->where('status', TENANT_STATUS_ACTIVE)->first();
        $user = $tenant ? User::find($tenant->user_id) : User::where('email', $t['email'])->first();
        if ($user && !$tenant) {
            $tenant = Tenant::where('user_id', $user->id)->first();
        }
        $start = Carbon::parse($t['lease_start']);
        if ($tenant && $user && strcasecmp(trim($user->first_name), trim($t['first_name'])) !== 0) {
            $this->warn("  {$property->name} / {$unit->unit_name}: already let to {$user->first_name} {$user->last_name}, "
                . "rent roll says {$t['first_name']} {$t['last_name']}; skipped");
            $this->bump('units skipped (different tenant)');
            return;
        }

        if (!$tenant) {
            if (!$user) {
                $user = new User();
                $user->first_name = $t['first_name'];
                $user->last_name = $t['last_name'];
                $user->email = $t['email'];
                $user->contact_number = $t['contact_number'];
                $user->password = Hash::make(Str::random(32));
                $user->role = USER_ROLE_TENANT;
                $user->status = ACTIVE;
                $user->owner_user_id = $this->ownerId;
                $user->created_at = $start;
                $user->save();
            }
            $tenant = new Tenant();
            $tenant->user_id = $user->id;
            $tenant->owner_user_id = $this->ownerId;
            $tenant->job = $t['job'];
            $tenant->age = $t['age'];
            $tenant->family_member = $t['family_member'];
            $tenant->property_id = $property->id;
            $tenant->unit_id = $unit->id;
            $tenant->rent_type = RENT_TYPE_MONTHLY;
            $tenant->due_date = 1;
            $tenant->lease_start_date = $start->toDateString();
            $tenant->lease_end_date = $t['lease_end'];
            $tenant->general_rent = $t['general_rent'];
            $tenant->security_deposit = 0;
            $tenant->security_deposit_type = TYPE_FIXED;
            $tenant->late_fee = 0;
            $tenant->late_fee_type = TYPE_FIXED;
            $tenant->incident_receipt = 0;
            $tenant->status = TENANT_STATUS_ACTIVE;
            $tenant->created_at = $start;
            $tenant->save();

            $details = new TenantDetails();
            $details->tenant_id = $tenant->id;
            $details->permanent_address = 'Not provided';
            $details->save();
            $this->bump($t['pseudo_name'] ? 'tenants created (pseudo name)' : 'tenants created');
        }

        if (!empty($t['arrears_bf'])) {
            $this->invoice($tenant, $user, 2024, 12, (float) $t['arrears_bf'], false, 'Arrears',
                'Arrears brought forward to January 2025');
        }
        foreach ($t['months'] as $m) {
            $paid = $m['paid'] !== null;
            $amount = $paid ? (float) $m['paid'] : (float) ($m['rent'] ?? $t['general_rent']);
            $this->invoice($tenant, $user, $m['year'], $m['month'], $amount, $paid, $this->option('rent-type'),
                'Rent ' . Carbon::create($m['year'], $m['month'])->format('F Y'));
        }
        foreach ($t['extras'] as $x) {
            $this->invoice($tenant, $user, $x['year'], $x['month'], (float) $x['amount'], true, $x['type'],
                $x['type'] . ' ' . Carbon::create($x['year'], $x['month'])->format('F Y'));
        }
    }

    private function invoiceTypeId(string $name): int
    {
        $type = InvoiceType::where('owner_user_id', $this->ownerId)->where('name', $name)->first();
        if (!$type) {
            $type = new InvoiceType();
            $type->owner_user_id = $this->ownerId;
            $type->name = $name;
            $type->tax = 0;
            $type->status = ACTIVE;
            $type->save();
            $this->bump('invoice types created');
        }
        return $type->id;
    }

    private function invoice(Tenant $tenant, User $user, int $year, int $month, float $amount, bool $paid, string $type, string $description): void
    {
        if ($amount <= 0) {
            return;
        }
        $typeId = $this->invoiceTypeId($type);
        $monthName = month($month);
        $exists = Invoice::where('tenant_id', $tenant->id)->where('month', $monthName)
            ->whereYear('created_at', $year)
            ->whereHas('invoiceItems', fn ($q) => $q->where('invoice_type_id', $typeId))
            ->exists();
        if ($exists) {
            $this->bump('invoices already there');
            return;
        }

        $issued = Carbon::create($year, $month, 1, 8);
        $due = $issued->copy()->day(min(max((int) $tenant->due_date, 1), 28));

        $invoice = new Invoice();
        $invoice->name = 'INV';
        $invoice->invoice_no = 'TMP-' . Str::uuid();
        $invoice->tenant_id = $tenant->id;
        $invoice->owner_user_id = $this->ownerId;
        $invoice->property_id = $tenant->property_id;
        $invoice->property_unit_id = $tenant->unit_id;
        $invoice->month = $monthName;
        $invoice->due_date = $due->toDateString();
        $invoice->amount = $amount;
        $invoice->tax_amount = 0;
        $invoice->late_fee = 0;
        // Calyx treats a pending invoice past its due date as overdue; reminders only go out for future due dates.
        $invoice->status = $paid ? INVOICE_STATUS_PAID : INVOICE_STATUS_PENDING;
        $invoice->created_at = $issued;
        $invoice->updated_at = $issued;
        $invoice->save();

        $item = new InvoiceItem();
        $item->invoice_id = $invoice->id;
        $item->invoice_type_id = $typeId;
        $item->amount = $amount;
        $item->tax_amount = 0;
        $item->description = $description;
        $item->created_at = $issued;
        $item->updated_at = $issued;
        $item->save();

        if ($paid) {
            $order = new Order();
            $order->user_id = $user->id;
            $order->invoice_id = $invoice->id;
            $order->amount = $amount;
            $order->tax_amount = 0;
            $order->system_currency = $this->currency;
            $order->gateway_id = $this->cashGatewayId;
            $order->gateway_currency = $this->currency;
            $order->conversion_rate = 1;
            $order->subtotal = $amount;
            $order->total = $amount;
            $order->transaction_amount = $amount;
            $order->payment_status = INVOICE_STATUS_PAID;
            $order->transaction_id = 'RR' . str_replace('-', '', (string) Str::uuid());
            $order->created_at = $due;
            $order->updated_at = $due;
            $order->save();

            $invoice->order_id = $order->id;
            $this->bump('payments recorded');
            $this->bump('rand collected', (int) round($amount));
        } else {
            $this->bump('unpaid months (overdue)');
            $this->bump('rand outstanding', (int) round($amount));
        }
        $invoice->timestamps = false;
        $invoice->updated_at = $issued;
        $invoice->save();
        $this->bump('invoices created');
    }

    private function importExpense(Property $property, array $e): void
    {
        $type = ExpenseType::where('owner_user_id', $this->ownerId)->where('name', $e['type'])->first();
        if (!$type) {
            $type = new ExpenseType();
            $type->owner_user_id = $this->ownerId;
            $type->name = $e['type'];
            $type->tax = 0;
            $type->status = ACTIVE;
            $type->save();
            $this->bump('expense types created');
        }
        $unitId = $e['unit'] ? PropertyUnit::where('property_id', $property->id)->where('unit_name', $e['unit'])->value('id') : null;
        $date = Carbon::create($e['year'], $e['month'], 1, 8);

        $exists = Expense::where('owner_user_id', $this->ownerId)->where('property_id', $property->id)
            ->where('name', $e['name'])->where('total_amount', $e['amount'])
            ->whereYear('created_at', $e['year'])->whereMonth('created_at', $e['month'])->exists();
        if ($exists) {
            $this->bump('expenses already there');
            return;
        }

        $expense = new Expense();
        $expense->name = $e['name'];
        $expense->owner_user_id = $this->ownerId;
        $expense->property_id = $property->id;
        $expense->property_unit_id = $unitId;
        $expense->expense_type_id = $type->id;
        $expense->description = 'Imported from rent roll (' . $date->format('F Y') . ')';
        $expense->total_amount = $e['amount'];
        $expense->responsibilities = ['tenant' => null, 'owner' => '2'];
        $expense->created_at = $date;
        $expense->updated_at = $date;
        $expense->save();
        $this->bump('expenses created');
    }
}
