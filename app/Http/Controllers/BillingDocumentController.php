<?php

namespace App\Http\Controllers;

use App\Mail\BillingDocumentMail;
use App\Services\BillingLedgerService;
use App\Services\BillingDocumentPdfService;
use App\Models\MailHistory;
use App\Models\Invoice;
use App\Services\SmsMail\MailService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use ZipArchive;

/**
 * Printable documents: invoice, receipt, tenant statement and lease agreement.
 * Shared by owners/team members (scoped to their portfolio) and tenants
 * (scoped to their own tenancy only).
 */
class BillingDocumentController extends Controller
{
    public function __construct(private BillingLedgerService $ledger)
    {
    }

    public function invoice($id)
    {
        $invoice = $this->scopedInvoice($id);
        return view('common.documents.invoice', $this->invoiceData($invoice) + ['doc' => 'invoice']);
    }

    public function receipt($id)
    {
        $invoice = $this->scopedInvoice($id);
        abort_unless((int) $invoice->status === INVOICE_STATUS_PAID, 404);
        return view('common.documents.receipt', $this->invoiceData($invoice) + ['doc' => 'receipt']);
    }

    public function statement(Request $request, $tenantId = null)
    {
        $tenant = $this->scopedTenant($tenantId);
        $invoices = $this->ledger->invoiceRows([
            'invoices.tenant_id' => $tenant->id,
            'invoices.owner_user_id' => $tenant->owner_user_id,
        ]);

        $first = $invoices->min('created_at');
        $defaultFrom = $first ? Carbon::parse($first)->startOfMonth() : Carbon::today()->startOfYear();
        try {
            $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : $defaultFrom;
            $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : Carbon::today()->endOfDay();
        } catch (\Exception $e) {
            $from = $defaultFrom;
            $to = Carbon::today()->endOfDay();
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return view('common.documents.statement', [
            'doc' => 'statement',
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($tenant->owner_user_id),
            'from' => $from,
            'to' => $to,
            'statement' => $this->ledger->statement($invoices, $from, $to),
            'presets' => [
                __('This year') => [Carbon::today()->startOfYear(), Carbon::today()],
                __('Last 12 months') => [Carbon::today()->subMonths(11)->startOfMonth(), Carbon::today()],
                __('Last year') => [Carbon::today()->subYear()->startOfYear(), Carbon::today()->subYear()->endOfYear()],
                __('Whole tenancy') => [$defaultFrom, Carbon::today()],
            ],
            'backUrl' => $this->isTenant() ? route('tenant.invoice.index') : route('owner.tenant.details', [$tenant->id, 'tab' => 'payment']),
        ]);
    }

    public function lease($id)
    {
        $q = DB::table('lease_agreements')->whereNull('deleted_at')->where('id', $id);
        if ($this->isTenant()) {
            $q->whereIn('tenant_id', DB::table('tenants')->where('user_id', auth()->id())->pluck('id'));
        } else {
            $q->where('owner_user_id', getOwnerUserId());
        }
        $agreement = $q->first();
        abort_if(!$agreement, 404);

        return view('common.documents.lease', [
            'doc' => 'lease',
            'agreement' => $agreement,
            'tenant' => $this->tenantRow($agreement->tenant_id),
            'owner' => $this->ownerInfo($agreement->owner_user_id),
            'backUrl' => $this->isTenant() ? route('tenant.document.index') : route('owner.lease-agreement.index', ['tenant' => $agreement->tenant_id]),
        ]);
    }

    public function notice($id)
    {
        $q = DB::table('tenant_notices')->whereNull('deleted_at')->where('id', $id);
        if ($this->isTenant()) {
            $q->whereIn('tenant_id', DB::table('tenants')->where('user_id', auth()->id())->pluck('id'));
        } else {
            $q->where('owner_user_id', getOwnerUserId());
        }
        $notice = $q->first();
        abort_if(!$notice, 404);

        return view('common.documents.notice', [
            'doc' => 'notice',
            'notice' => $notice,
            'previous' => $notice->previous_notice_id ? DB::table('tenant_notices')->find($notice->previous_notice_id) : null,
            'lease' => $notice->lease_agreement_id ? DB::table('lease_agreements')->find($notice->lease_agreement_id) : null,
            'tenant' => $this->tenantRow($notice->tenant_id),
            'owner' => $this->ownerInfo($notice->owner_user_id),
            'backUrl' => $this->isTenant() ? route('tenant.document.index') : route('owner.notices.index'),
        ]);
    }

    public function downloadInvoice($id)
    {
        $invoice = $this->scopedInvoice($id);
        $pdf = (new BillingDocumentPdfService())->fromView(
            'common.documents.invoice',
            $this->invoiceData($invoice) + ['doc' => 'invoice', 'forTenant' => true],
            'invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf'
        );

        return response($pdf['data'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $pdf['filename'] . '"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function downloadSelected(Request $request)
    {
        $request->validate([
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'integer',
        ]);

        $ids = collect($request->input('invoice_ids'))->unique()->values();
        $invoices = Invoice::query()
            ->where('owner_user_id', getOwnerUserId())
            ->whereIn('id', $ids)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        abort_if($invoices->isEmpty(), 404);

        if ($invoices->count() === 1) {
            $invoice = $invoices->first();
            $pdf = (new BillingDocumentPdfService())->fromView(
                'common.documents.invoice',
                $this->invoiceData($invoice) + ['doc' => 'invoice', 'forTenant' => true],
                'invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf'
            );
            return response($pdf['data'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $pdf['filename'] . '"',
            ]);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'invoices-');
        $zip = new ZipArchive();
        abort_unless($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 500);

        foreach ($invoices as $invoice) {
            $pdf = (new BillingDocumentPdfService())->fromView(
                'common.documents.invoice',
                $this->invoiceData($invoice) + ['doc' => 'invoice', 'forTenant' => true],
                'invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf'
            );
            $zip->addFromString($pdf['filename'], $pdf['data']);
        }
        $zip->close();

        $zipName = 'invoices-' . now()->format('Y-m-d-His') . '.zip';
        return response()->download($zipPath, $zipName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    public function emailInvoice($id)
    {
        try {
            Log::channel('sms-mail')->info('Invoice email action reached', [
                'invoice_id' => $id,
                'owner_user_id' => auth()->check() ? getOwnerUserId() : null,
            ]);
            $invoice = $this->scopedInvoice($id);
            $tenant = $this->tenantRow($invoice->tenant_id);
            $subject = __('Invoice :no', ['no' => $invoice->invoice_no]);
            $pdf = (new BillingDocumentPdfService())->fromView(
                'common.documents.invoice',
                $this->invoiceData($invoice) + ['doc' => 'invoice', 'forTenant' => true],
                'invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf'
            );
            Log::channel('sms-mail')->info('Invoice PDF generated', [
                'invoice_id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'pdf_bytes' => strlen($pdf['data']),
            ]);

            $email = trim((string) ($tenant->email ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if (!request()->wantsJson()) {
                    return redirect()->back()->with('error', __('The tenant has no valid email address'));
                }
                return response()->json([
                    'status' => false,
                    'message' => __('The tenant has no valid email address'),
                ], 422);
            }
            if (env('MAIL_STATUS', 0) != 1 || !env('MAIL_USERNAME')) {
                if (!request()->wantsJson()) {
                    return redirect()->back()->with('error', __('SMTP email is not enabled'));
                }
                return response()->json([
                    'status' => false,
                    'message' => __('SMTP email is not enabled'),
                ], 422);
            }

            Log::channel('sms-mail')->info('Invoice SMTP send starting', [
                'invoice_id' => $invoice->id,
                'email' => $email,
            ]);
            Mail::to($email)->send(new BillingDocumentMail([
                'subject' => $subject,
                'message' => __('Your invoice is attached for your records.'),
                'documentName' => __('Invoice') . ' ' . $invoice->invoice_no,
                'documentUrl' => null,
                'filename' => $pdf['filename'],
                'pdf' => $pdf['data'],
            ]));
            MailService::historyStore((int) getOwnerUserId(), $email, $subject, __('Invoice emailed'), MAIL_STATUS_DELIVERED);
            if (!request()->wantsJson()) {
                return redirect()->back()->with('success', __('Invoice emailed successfully'));
            }
            return response()->json([
                'status' => true,
                'message' => __('Invoice emailed successfully'),
            ]);
        } catch (\Throwable $e) {
            Log::channel('sms-mail')->error('Invoice email failed: ' . $e->getMessage(), [
                'invoice_id' => $id,
                'owner_user_id' => auth()->check() ? getOwnerUserId() : null,
            ]);
            if (!request()->wantsJson()) {
                return redirect()->back()->with('error', __('Document could not be emailed'));
            }
            return response()->json([
                'status' => false,
                'message' => __('Document could not be emailed'),
            ], 500);
        }
    }

    public function emailSelected(Request $request)
    {
        $request->validate([
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'integer',
        ]);

        $ids = collect($request->input('invoice_ids'))->unique()->values();
        $sent = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $invoice = Invoice::query()
                    ->whereKey((int) $id)
                    ->where('owner_user_id', getOwnerUserId())
                    ->first();
                if (!$invoice) {
                    $failed++;
                    continue;
                }

                $tenant = $this->tenantRow($invoice->tenant_id);
                $email = trim((string) ($tenant->email ?? ''));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $failed++;
                    continue;
                }

                $url = route('owner.invoice.print', $invoice->id);
                $subject = __('Invoice :no', ['no' => $invoice->invoice_no]);
                $pdf = (new BillingDocumentPdfService())->fromView(
                    'common.documents.invoice',
                    $this->invoiceData($invoice) + ['doc' => 'invoice', 'forTenant' => true],
                    'invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf'
                );

                Mail::to($email)->send(new BillingDocumentMail([
                    'subject' => $subject,
                    'message' => __('Your invoice is attached for your records.'),
                    'documentName' => __('Invoice') . ' ' . $invoice->invoice_no,
                    'documentUrl' => null,
                    'filename' => $pdf['filename'],
                    'pdf' => $pdf['data'],
                ]));
                MailService::historyStore((int) getOwnerUserId(), $email, $subject, __('Invoice emailed'), MAIL_STATUS_DELIVERED);
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                Log::channel('sms-mail')->error('Bulk invoice email failed', [
                    'invoice_id' => $id,
                    'owner_user_id' => getOwnerUserId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $message = trans_choice('{1} :count invoice emailed.|[2,*] :count invoices emailed.', $sent, ['count' => $sent]);
        if ($failed > 0) {
            $message .= ' ' . trans_choice('{1} :count could not be emailed.|[2,*] :count could not be emailed.', $failed, ['count' => $failed]);
        }
        return response()->json(['status' => $failed === 0, 'sent' => $sent, 'failed' => $failed, 'message' => $message]);
    }

    public function emailReceipt($id)
    {
        $invoice = $this->scopedInvoice($id);
        abort_unless((int) $invoice->status === INVOICE_STATUS_PAID, 404);
        $tenant = $this->tenantRow($invoice->tenant_id);
        $data = $this->invoiceData($invoice) + ['doc' => 'receipt'];
        $receiptNo = $data['receiptNo'];
        $url = route('owner.invoice.receipt', $invoice->id);
        $subject = __('Receipt :no', ['no' => $receiptNo]);
        $pdf = (new BillingDocumentPdfService())->fromView(
            'common.documents.receipt',
            $data,
            'receipt-' . str_replace('/', '-', $receiptNo) . '.pdf'
        );
        return $this->sendDocumentEmail(
            $tenant,
            $subject,
            __('Your payment receipt is attached for your records.'),
            __('Receipt') . ' ' . $receiptNo,
            $url,
            $pdf['data'],
            $pdf['filename']
        );
    }

    public function emailStatement(Request $request, $tenantId)
    {
        $tenant = $this->scopedTenant($tenantId);
        $data = $this->statementData($request, $tenant);
        $url = route('owner.tenant.statement', $tenant->id);
        $subject = __('Tenant statement') . ' · ' . trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''));
        $pdf = (new BillingDocumentPdfService())->fromView(
            'common.documents.statement',
            $data,
            'statement-' . $tenant->id . '-' . now()->format('Y-m-d') . '.pdf'
        );
        return $this->sendDocumentEmail(
            $tenant,
            $subject,
            __('Your account statement is attached for your records.'),
            __('Tenant statement'),
            $url,
            $pdf['data'],
            $pdf['filename']
        );
    }

    public function emailLease($id)
    {
        $q = DB::table('lease_agreements')->whereNull('deleted_at')->where('id', $id)
            ->where('owner_user_id', getOwnerUserId());
        $agreement = $q->first();
        abort_if(!$agreement, 404);
        $tenant = $this->tenantRow($agreement->tenant_id);
        $url = route('owner.lease-agreement.print', $agreement->id);
        $subject = __('Lease agreement') . ' · ' . $agreement->reference;
        $pdf = (new BillingDocumentPdfService())->fromView('common.documents.lease', [
            'doc' => 'lease',
            'agreement' => $agreement,
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($agreement->owner_user_id),
            'backUrl' => route('owner.lease-agreement.index', ['tenant' => $agreement->tenant_id]),
        ], 'lease-' . str_replace('/', '-', $agreement->reference) . '.pdf');
        return $this->sendDocumentEmail(
            $tenant,
            $subject,
            __('Your lease agreement is attached for your records.'),
            __('Lease agreement') . ' ' . $agreement->reference,
            $url,
            $pdf['data'],
            $pdf['filename']
        );
    }

    public function emailNotice($id)
    {
        $q = DB::table('tenant_notices')->whereNull('deleted_at')->where('id', $id)
            ->where('owner_user_id', getOwnerUserId());
        $notice = $q->first();
        abort_if(!$notice, 404);
        $tenant = $this->tenantRow($notice->tenant_id);
        $url = route('owner.notices.print', $notice->id);
        $subject = __('Notice') . ' · ' . $notice->reference;
        $pdf = (new BillingDocumentPdfService())->fromView('common.documents.notice', [
            'doc' => 'notice',
            'notice' => $notice,
            'previous' => $notice->previous_notice_id ? DB::table('tenant_notices')->find($notice->previous_notice_id) : null,
            'lease' => $notice->lease_agreement_id ? DB::table('lease_agreements')->find($notice->lease_agreement_id) : null,
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($notice->owner_user_id),
            'backUrl' => route('owner.notices.index'),
        ], 'notice-' . str_replace('/', '-', $notice->reference) . '.pdf');
        return $this->sendDocumentEmail(
            $tenant,
            $subject,
            __('The notice is attached for your records.'),
            __('Notice') . ' ' . $notice->reference,
            $url,
            $pdf['data'],
            $pdf['filename']
        );
    }

    private function statementData(Request $request, $tenant): array
    {
        $invoices = $this->ledger->invoiceRows([
            'invoices.tenant_id' => $tenant->id,
            'invoices.owner_user_id' => $tenant->owner_user_id,
        ]);

        $first = $invoices->min('created_at');
        $defaultFrom = $first ? Carbon::parse($first)->startOfMonth() : Carbon::today()->startOfYear();
        try {
            $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : $defaultFrom;
            $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : Carbon::today()->endOfDay();
        } catch (\Exception $e) {
            $from = $defaultFrom;
            $to = Carbon::today()->endOfDay();
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [
            'doc' => 'statement',
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($tenant->owner_user_id),
            'from' => $from,
            'to' => $to,
            'statement' => $this->ledger->statement($invoices, $from, $to),
            'presets' => [
                __('This year') => [Carbon::today()->startOfYear(), Carbon::today()],
                __('Last 12 months') => [Carbon::today()->subMonths(11)->startOfMonth(), Carbon::today()],
                __('Last year') => [Carbon::today()->subYear()->startOfYear(), Carbon::today()->subYear()->endOfYear()],
                __('Whole tenancy') => [$defaultFrom, Carbon::today()],
            ],
            'backUrl' => route('owner.tenant.details', [$tenant->id, 'tab' => 'payment']),
        ];
    }

    private function sendDocumentEmail(
        object $tenant,
        string $subject,
        string $message,
        string $documentName,
        string $documentUrl,
        string $pdf,
        string $filename
    ) {
        $email = trim((string) ($tenant->email ?? ''));
        $ownerId = (int) getOwnerUserId();

        if (env('MAIL_STATUS', 0) != 1 || !env('MAIL_USERNAME')) {
            return redirect()->back()->with('error', __('SMTP email is not enabled'));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->with('error', __('The tenant has no valid email address'));
        }

        try {
            Mail::to($email)->send(new BillingDocumentMail([
                'subject' => $subject,
                'message' => $message,
                'documentName' => $documentName,
                'documentUrl' => $documentUrl,
                'filename' => $filename,
                'pdf' => $pdf,
            ]));
            MailService::historyStore($ownerId, $email, $subject, $message, MAIL_STATUS_DELIVERED);
            Log::channel('sms-mail')->info('Billing document emailed', [
                'owner_user_id' => $ownerId,
                'tenant_id' => $tenant->id,
                'email' => $email,
                'subject' => $subject,
            ]);
            return redirect()->back()->with('success', __('Document emailed successfully'));
        } catch (\Throwable $e) {
            Log::channel('sms-mail')->error('Billing document email failed: ' . $e->getMessage(), [
                'owner_user_id' => $ownerId,
                'tenant_id' => $tenant->id,
                'email' => $email,
            ]);
            MailService::historyStore($ownerId, $email, $subject, $message, MAIL_STATUS_FAILED, $e->getMessage());
            return redirect()->back()->with('error', __('Document could not be emailed'));
        }
    }

    public function generateInvoicePdf(\App\Models\Invoice $invoice): array
    {
        $invoice = \App\Models\Invoice::query()
            ->whereKey($invoice->id)
            ->with(['tenant.user'])
            ->firstOrFail();

        return (new BillingDocumentPdfService())->fromView(
            'common.documents.invoice',
            $this->invoiceData($invoice) + ['doc' => 'invoice', 'forTenant' => true],
            'invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf'
        );
    }

    private function invoiceData($invoice): array
    {
        $tenant = $this->tenantRow($invoice->tenant_id);
        $items = DB::table('invoice_items')
            ->leftJoin('invoice_types', 'invoice_types.id', '=', 'invoice_items.invoice_type_id')
            ->where('invoice_items.invoice_id', $invoice->id)->whereNull('invoice_items.deleted_at')
            ->select('invoice_items.*', 'invoice_types.name as type_name')->get();
        $order = $invoice->order_id ? DB::table('orders')
            ->leftJoin('gateways', 'gateways.id', '=', 'orders.gateway_id')
            ->where('orders.id', $invoice->order_id)
            ->select('orders.*', 'gateways.title as gateway_title')->first() : null;

        // No tax is charged: the invoice amount is the full charge.
        $subtotal = (float) $invoice->amount;
        $late = (float) $invoice->late_fee;
        $total = round($subtotal + $late, 2);

        // What else is still owed on this tenancy, so the document shows the full picture.
        $otherUnpaid = DB::table('invoices')->where('tenant_id', $invoice->tenant_id)->where('id', '!=', $invoice->id)
            ->whereNull('deleted_at')->where('status', '!=', INVOICE_STATUS_PAID)
            ->selectRaw('COUNT(*) n, COALESCE(SUM(' . BillingLedgerService::INVOICE_TOTAL . '),0) total')->first();

        $paid = (int) $invoice->status === INVOICE_STATUS_PAID;
        $paidAt = $paid ? Carbon::parse($order->created_at ?? $invoice->updated_at) : null;
        $overdueDays = !$paid && $invoice->due_date && Carbon::parse($invoice->due_date)->lt(Carbon::today())
            ? Carbon::parse($invoice->due_date)->diffInDays(Carbon::today()) : 0;

        return [
            'invoice' => $invoice,
            'issued' => Carbon::parse($invoice->getRawOriginal('created_at')),
            'items' => $items,
            'order' => $order,
            'tenant' => $tenant,
            'owner' => $this->ownerInfo($invoice->owner_user_id),
            'subtotal' => $subtotal,
            'late' => $late,
            'total' => $total,
            'paid' => $paid,
            'paidAt' => $paidAt,
            'paidAmount' => $paid ? (float) ($order->total ?? $total) : 0,
            'receiptNo' => $paid ? $this->ledger->receiptNo($order->id ?? $invoice->id) : null,
            'overdueDays' => $overdueDays,
            'otherUnpaid' => $otherUnpaid,
            'emailSent' => MailHistory::query()
                ->where('owner_user_id', (int) $invoice->owner_user_id)
                ->where('email', $tenant->email)
                ->where('status', MAIL_STATUS_DELIVERED)
                ->where('subject', 'like', '%' . $invoice->invoice_no . '%')
                ->exists(),
            'statementUrl' => $this->isTenant() ? route('tenant.statement') : route('owner.tenant.statement', $invoice->tenant_id),
            'backUrl' => $this->isTenant() ? route('tenant.invoice.index') : route('owner.invoice.index'),
            'receiptUrl' => $paid ? ($this->isTenant() ? route('tenant.invoice.receipt', $invoice->id) : route('owner.invoice.receipt', $invoice->id)) : null,
            'invoiceUrl' => $this->isTenant() ? route('tenant.invoice.print', $invoice->id) : route('owner.invoice.print', $invoice->id),
            'payUrl' => (!$paid && $this->isTenant()) ? route('tenant.invoice.pay', $invoice->id) : null,
        ];
    }

    private function isTenant(): bool
    {
        return auth()->check() && (int) auth()->user()->role === USER_ROLE_TENANT;
    }

    private function myTenantId(): int
    {
        return (int) DB::table('tenants')->where('user_id', auth()->id())->whereNull('deleted_at')
            ->orderByDesc('status')->orderByDesc('id')->value('id');
    }

    private function scopedInvoice($id)
    {
        $q = \App\Models\Invoice::query()->whereKey($id);
        if ($this->isTenant()) {
            $q->whereIn('tenant_id', DB::table('tenants')->where('user_id', auth()->id())->pluck('id'));
        } else {
            $q->where('owner_user_id', getOwnerUserId());
        }
        return $q->firstOrFail();
    }

    private function scopedTenant($tenantId)
    {
        if ($this->isTenant()) {
            $tenantId = $this->myTenantId();
        }
        $tenant = $this->tenantRow($tenantId);
        abort_if(!$tenant, 404);
        if (!$this->isTenant()) {
            abort_unless((int) $tenant->owner_user_id === (int) getOwnerUserId(), 404);
        }
        return $tenant;
    }

    private function tenantRow($tenantId)
    {
        return DB::table('tenants')
            ->join('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('tenant_details', 'tenant_details.tenant_id', '=', 'tenants.id')
            ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
            ->leftJoin('property_details', 'property_details.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
            ->where('tenants.id', $tenantId)
            ->select([
                'tenants.*', 'users.first_name', 'users.last_name', 'users.email', 'users.contact_number',
                'tenant_details.permanent_address', 'properties.name as property_name',
                'property_details.address as property_address', 'property_units.unit_name',
            ])->first();
    }

    private function ownerInfo($ownerUserId): object
    {
        return \App\Support\DocumentOwner::info((int) $ownerUserId);
    }
}
