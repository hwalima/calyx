<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\EmailTemplate;
use App\Models\GatewayCurrency;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceType;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Property;
use App\Models\Tenant;
use App\Services\SmsMail\MailService;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class InvoiceService
{
    use ResponseTrait;

    public function getAllInvoices()
    {
        $response['pageTitle'] = __('All Invoices');
        $response['invoices'] = Invoice::where('owner_user_id', getOwnerUserId())->with(['property', 'propertyUnit', 'invoiceItems'])->latest()->get();
        $response['properties'] = Property::where('owner_user_id', getOwnerUserId())->get();
        $response['propertyUnits'] = \App\Models\PropertyUnit::query()
            ->join('properties', 'properties.id', '=', 'property_units.property_id')
            ->where('properties.owner_user_id', getOwnerUserId())
            ->whereNull('properties.deleted_at')
            ->whereNull('property_units.deleted_at')
            ->orderBy('property_units.unit_name')
            ->select('property_units.*')
            ->get();
        $response['invoiceYears'] = Invoice::where('owner_user_id', getOwnerUserId())
            ->whereNotNull('due_date')
            ->selectRaw('YEAR(due_date) as year')
            ->distinct()->orderByDesc('year')->pluck('year');
        $response['invoiceTypes'] = InvoiceType::where('owner_user_id', getOwnerUserId())->get();
        $response['pendingInvoices'] = Invoice::where('owner_user_id', getOwnerUserId())->pending()->get();
        $response['paidInvoices'] = Invoice::where('owner_user_id', getOwnerUserId())->paid()->get();
        $response['overDueInvoices'] = Invoice::where('owner_user_id', getOwnerUserId())->overDue()->get();
        $response['totalInvoice'] = Invoice::where('owner_user_id', getOwnerUserId())->count();
        $response['totalPendingInvoice'] = Invoice::where('owner_user_id', getOwnerUserId())->pending()->count();
        $response['totalBankPendingInvoice'] = Invoice::query()
            ->where('invoices.owner_user_id', getOwnerUserId())
            ->join('orders', 'invoices.order_id', '=', 'orders.id')
            ->join('gateways', 'orders.gateway_id', '=', 'gateways.id')
            ->whereIn('gateways.slug', ['bank', 'cash'])
            ->whereNull('orders.deleted_at')
            ->where('invoices.status', '!=', INVOICE_STATUS_PAID)
            ->where('orders.payment_status', INVOICE_STATUS_PENDING)
            ->count();
        $response['totalPaidInvoice'] = Invoice::where('owner_user_id', getOwnerUserId())->paid()->count();
        $response['totalOverDueInvoice'] = Invoice::where('owner_user_id', getOwnerUserId())->overDue()->count();
        return $response;
    }

    public function getAll()
    {
        $data = Invoice::query()
            ->where('invoices.owner_user_id', getOwnerUserId())
            ->leftJoin('orders', 'invoices.order_id', '=', 'orders.id')
            ->leftJoin('properties', 'invoices.property_id', '=', 'properties.id')
            ->leftJoin('gateways', 'orders.gateway_id', '=', 'gateways.id')
            ->leftJoin('file_managers', ['orders.deposit_slip_id' => 'file_managers.id', 'file_managers.origin_type' => (DB::raw("'App\\\Models\\\Order'"))])
            ->select(['invoices.*', 'gateways.title as gatewayTitle', 'gateways.slug as gatewaySlug', 'file_managers.file_name', 'file_managers.folder_name'])
            ->get();
        return $data?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function  getAllInvoicesData($request)
    {
        $invoice = Invoice::query()
            ->where('invoices.owner_user_id', getOwnerUserId())
            ->leftJoin('orders', 'invoices.order_id', '=', 'orders.id')
            ->leftJoin('properties', 'invoices.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            ->leftJoin('tenants', 'tenants.id', '=', 'invoices.tenant_id')
            ->leftJoin('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('gateways', 'orders.gateway_id', '=', 'gateways.id')
            ->leftJoin('file_managers', ['orders.deposit_slip_id' => 'file_managers.id', 'file_managers.origin_type' => (DB::raw("'App\\\Models\\\Order'"))])
            ->when($request->filled('property_id'), fn ($q) => $q->where('invoices.property_id', $request->property_id))
            ->when($request->filled('unit_id'), fn ($q) => $q->where('invoices.property_unit_id', $request->unit_id))
            ->when($request->filled('month'), fn ($q) => $q->where('invoices.month', $request->month))
            ->when($request->filled('year'), fn ($q) => $q->whereYear('invoices.due_date', $request->year))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim((string) $request->search);
                $q->where(function ($q) use ($search) {
                    $q->where('invoices.invoice_no', 'like', '%' . $search . '%')
                        ->orWhere('properties.name', 'like', '%' . $search . '%')
                        ->orWhere('property_units.unit_name', 'like', '%' . $search . '%')
                        ->orWhere('users.first_name', 'like', '%' . $search . '%')
                        ->orWhere('users.last_name', 'like', '%' . $search . '%');
                });
            })
            ->select(['invoices.*', 'gateways.title as gatewayTitle', 'gateways.slug as gatewaySlug', 'file_managers.file_name', 'file_managers.folder_name', 'properties.name as property_name', 'property_units.unit_name']);

        return datatables($invoice)
            ->addColumn('select', function ($invoice) {
                return '<input type="checkbox" class="invoice-row-check form-check-input" value="' . $invoice->id . '" aria-label="' . e(__('Select invoice')) . '">';
            })
            ->addColumn('invoice', function ($invoice) {
                return '<h6>' . $invoice->invoice_no . '</h6>
                        <p class="font-13">' . $invoice->name . '</p>';
            })
            ->addColumn('property', function ($invoice) {
                return '<h6>' . $invoice->property_name . '</h6>
                        <p class="font-13">' . $invoice->unit_name . '</p>';
            })
            ->addColumn('due_date', function ($item) {
                return $item->due_date;
            })
            ->addColumn('amount', function ($invoice) {
                return currencyPrice(invoiceItemTotalAmount($invoice->id));
            })
            ->addColumn('status', function ($invoice) {
                if ($invoice->status == INVOICE_STATUS_PAID) {
                    return '<div class="status-btn status-btn-blue font-13 radius-4">' . __('Paid') . '</div>';
                } elseif ($invoice->status == INVOICE_STATUS_OVER_DUE) {
                    return '<div class="status-btn status-btn-red font-13 radius-4">' . __('Due') . '</div>';
                } else {
                    return '<div class="status-btn status-btn-orange font-13 radius-4">' . __('Pending') . '</div>';
                }
            })
            ->addColumn('gateway', function ($invoice) {
                if ($invoice->gatewaySlug == 'bank') {
                    return '<a href="' . getFileUrl($invoice->folder_name, $invoice->file_name) . '" title="' . __('Bank slip download') . '" download>' . $invoice->gatewayTitle . '</a>';
                }
                return $invoice->gatewayTitle;
            })
            ->addColumn('action', function ($invoice) {
                $html = '<div class="tbl-action-btns d-inline-flex">';
                $emailUrl = route('owner.invoice.email', $invoice->id);
                $downloadUrl = route('owner.invoice.download', $invoice->id);
                $html .= '<form id="cx-invoice-email-form-' . $invoice->id . '" method="post" action="' . e($emailUrl) . '" class="cx-invoice-email-form d-inline">';
                $html .= '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
                $html .= '<button type="submit" class="p-1 tbl-action-btn cx-invoice-email" data-id="' . $invoice->id . '" data-no="' . e($invoice->invoice_no) . '" title="' . e(__('Email invoice')) . '"><span class="iconify" data-icon="solar:letter-linear"></span></button>';
                $html .= '</form>';
                $html .= '<a href="' . e($downloadUrl) . '" class="p-1 tbl-action-btn" title="' . e(__('Download PDF')) . '" target="_blank"><span class="iconify" data-icon="solar:download-minimalistic-linear"></span></a>';
                if ($invoice->status == INVOICE_STATUS_PENDING) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn edit" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></button>';
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<button type="button" onclick="deleteItem(\'' . route('owner.invoice.destroy', $invoice->id) . '\', \'allInvoiceDatatable\', \'POST\')" class="p-1 tbl-action-btn" title="' . __('Delete') . '"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>';
                    if ($invoice->gatewaySlug == 'bank' && !empty($invoice->file_name)) {
                        $html .= '<a href="' . getFileUrl($invoice->folder_name, $invoice->file_name) . '"  class="p-1 tbl-action-btn" title="' . __('Bank slip download') . '" download><span class="iconify" data-icon="solar:download-minimalistic-linear"></span></a>';
                    }
                    if (in_array($invoice->gatewaySlug, ['bank', 'cash'])) {
                        // Approve with the "Record payment" button; decline if the money never arrived.
                        $html .= '<button type="button" class="p-1 tbl-action-btn" data-cx-decline="' . $invoice->id . '" data-no="' . e($invoice->invoice_no) . '" title="' . e(__('Decline: money not received')) . '"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>';
                    }
                    $html .= '<button type="button" class="p-1 tbl-action-btn reminder" data-id="' . $invoice->id . '" title="' . __('Send Reminder') . '"><span class="iconify" data-icon="solar:plain-bold"></span></button>';
                } elseif ($invoice->status == INVOICE_STATUS_PAID) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<a href="' . route('owner.invoice.receipt', $invoice->id) . '" target="_blank" class="p-1 tbl-action-btn" title="' . __('Receipt') . '"><span class="iconify" data-icon="solar:bill-check-linear"></span></a>';
                    $html .= '<button type="button" class="p-1 tbl-action-btn reminder" data-id="' . $invoice->id . '" title="' . __('Send Reminder') . '"><span class="iconify" data-icon="solar:plain-bold"></span></button>';
                }
                $html .= $this->paymentButton($invoice);
                $html .= '</div>';
                return $html;
            })
            ->rawColumns(['select', 'invoice', 'property', 'status', 'gateway', 'action'])
            ->make(true);
    }

    private function applyInvoiceFilters($query, $request): void
    {
        if ($request->filled('property_id')) {
            $query->where('invoices.property_id', $request->property_id);
        }
        if ($request->filled('unit_id')) {
            $query->where('invoices.property_unit_id', $request->unit_id);
        }
        if ($request->filled('month')) {
            $query->where('invoices.month', $request->month);
        }
        if ($request->filled('year')) {
            $query->whereYear('invoices.due_date', $request->year);
        }
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('invoices.invoice_no', 'like', '%' . $search . '%')
                    ->orWhereHas('property', function ($propertyQuery) use ($search) {
                        $propertyQuery->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('propertyUnit', function ($unitQuery) use ($search) {
                        $unitQuery->where('unit_name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('tenant', function ($tenantQuery) use ($search) {
                        $tenantQuery->whereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('first_name', 'like', '%' . $search . '%')
                                ->orWhere('last_name', 'like', '%' . $search . '%');
                        });
                    });
            });
        }
    }

    /** "Record payment" for unpaid invoices, "Undo payment" for paid ones (see owner.partials.invoice-payment). */
    private function paymentButton($invoice): string
    {
        $no = e($invoice->invoice_no);
        if ($invoice->status == INVOICE_STATUS_PAID) {
            return '<button type="button" class="p-1 tbl-action-btn" data-cx-unpay="' . $invoice->id . '" data-no="' . $no . '" title="' . e(__('Undo payment')) . '"><span class="iconify" data-icon="solar:undo-left-linear"></span></button>';
        }
        $total = (float) $invoice->amount + (float) $invoice->late_fee;
        return '<button type="button" class="p-1 tbl-action-btn cx-tbl-pay" data-cx-pay="' . $invoice->id . '" data-no="' . $no . '" data-total="' . e(cxMoney($total)) . '" title="' . e(__('Record payment')) . '"><span class="iconify" data-icon="solar:hand-money-linear"></span></button>';
    }

    public function getPaidInvoicesData($request)
    {
        $invoice = Invoice::where('invoices.owner_user_id', getOwnerUserId())
            ->leftJoin('properties', 'invoices.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            ->select(['invoices.*', 'properties.name as property_name', 'property_units.unit_name'])
            ->orderByDesc('invoices.id')
            ->where('invoices.status', INVOICE_STATUS_PAID);
        $this->applyInvoiceFilters($invoice, $request);
        return datatables($invoice)
            ->addColumn('invoice', function ($invoice) {
                return '<h6>' . $invoice->invoice_no . '</h6>
                        <p class="font-13">' . $invoice->name . '</p>';
            })
            ->addColumn('property', function ($invoice) {
                return '<h6>' . $invoice->property_name . '</h6>
                        <p class="font-13">' . $invoice->unit_name . '</p>';
            })
            ->addColumn('due_date', function ($item) {
                return $item->due_date;
            })
            ->addColumn('amount', function ($invoice) {
                return currencyPrice(invoiceItemTotalAmount($invoice->id));
            })
            ->addColumn('status', function ($invoice) {
                if ($invoice->status == INVOICE_STATUS_PAID) {
                    return '<div class="status-btn status-btn-blue font-13 radius-4">Paid</div>';
                } elseif ($invoice->status == INVOICE_STATUS_OVER_DUE) {
                    return '<div class="status-btn status-btn-red font-13 radius-4">Due</div>';
                } else {
                    return '<div class="status-btn status-btn-orange font-13 radius-4">Pending</div>';
                }
            })
            ->addColumn('action', function ($invoice) {
                $html = '<div class="tbl-action-btns d-inline-flex">';
                if ($invoice->status == INVOICE_STATUS_PENDING) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn edit" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></button>';
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<button type="button" onclick="deleteItem(\'' . route('owner.invoice.destroy', $invoice->id) . '\', \'allInvoiceDatatable\', \'POST\')" class="p-1 tbl-action-btn" title="Delete"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>';
                    if ($invoice->gatewaySlug == 'bank' && !empty($invoice->file_name)) {
                        $html .= '<a href="' . getFileUrl($invoice->folder_name, $invoice->file_name) . '"  class="p-1 tbl-action-btn" title="' . __('Bank slip download') . '" download><span class="iconify" data-icon="solar:download-minimalistic-linear"></span></a>';
                    }
                    if (in_array($invoice->gatewaySlug, ['bank', 'cash'])) {
                        // Approve with the "Record payment" button; decline if the money never arrived.
                        $html .= '<button type="button" class="p-1 tbl-action-btn" data-cx-decline="' . $invoice->id . '" data-no="' . e($invoice->invoice_no) . '" title="' . e(__('Decline: money not received')) . '"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>';
                    }
                } elseif ($invoice->status == INVOICE_STATUS_PAID) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<a href="' . route('owner.invoice.receipt', $invoice->id) . '" target="_blank" class="p-1 tbl-action-btn" title="' . __('Receipt') . '"><span class="iconify" data-icon="solar:bill-check-linear"></span></a>';
                }
                $html .= $this->paymentButton($invoice);
                $html .= '</div>';
                return $html;
            })
            ->rawColumns(['invoice', 'property', 'status', 'action'])
            ->make(true);
    }

    public function getPendingInvoicesData($request)
    {
        $invoice = Invoice::where('invoices.owner_user_id', getOwnerUserId())
            ->leftJoin('properties', 'invoices.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            ->select(['invoices.*', 'properties.name as property_name', 'property_units.unit_name'])
            ->orderByDesc('invoices.id')
            ->where('invoices.status', INVOICE_STATUS_PENDING);
        $this->applyInvoiceFilters($invoice, $request);
        return datatables($invoice)
            ->addColumn('invoice', function ($invoice) {
                return '<h6>' . $invoice->invoice_no . '</h6>
                        <p class="font-13">' . $invoice->name . '</p>';
            })
            ->addColumn('property', function ($invoice) {
                return '<h6>' . $invoice->property_name . '</h6>
                        <p class="font-13">' . $invoice->unit_name . '</p>';
            })
            ->addColumn('due_date', function ($item) {
                $html = $item->due_date;
                if ($item->due_date < date('Y-m-d')) {
                    $html .= '<div class="status-btn status-btn-red mx-1" title="' . __('Over Due') . '">' . __('Over Due') . '</div>';
                }
                return $html;
            })
            ->addColumn('amount', function ($invoice) {
                return currencyPrice(invoiceItemTotalAmount($invoice->id));
            })
            ->addColumn('status', function ($invoice) {
                if ($invoice->status == INVOICE_STATUS_PAID) {
                    return '<div class="status-btn status-btn-blue font-13 radius-4">Paid</div>';
                } elseif ($invoice->status == INVOICE_STATUS_OVER_DUE) {
                    return '<div class="status-btn status-btn-red font-13 radius-4">Due</div>';
                } else {
                    return '<div class="status-btn status-btn-orange font-13 radius-4">Pending</div>';
                }
            })
            ->addColumn('action', function ($invoice) {
                $html = '<div class="tbl-action-btns d-inline-flex">';
                if ($invoice->status == INVOICE_STATUS_PENDING) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn edit" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></button>';
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<button type="button" onclick="deleteItem(\'' . route('owner.invoice.destroy', $invoice->id) . '\', \'allInvoiceDatatable\', \'POST\')" class="p-1 tbl-action-btn" title="Delete"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>';
                    if ($invoice->gatewaySlug == 'bank' && !empty($invoice->file_name)) {
                        $html .= '<a href="' . getFileUrl($invoice->folder_name, $invoice->file_name) . '"  class="p-1 tbl-action-btn" title="' . __('Bank slip download') . '" download><span class="iconify" data-icon="solar:download-minimalistic-linear"></span></a>';
                    }
                    if (in_array($invoice->gatewaySlug, ['bank', 'cash'])) {
                        // Approve with the "Record payment" button; decline if the money never arrived.
                        $html .= '<button type="button" class="p-1 tbl-action-btn" data-cx-decline="' . $invoice->id . '" data-no="' . e($invoice->invoice_no) . '" title="' . e(__('Decline: money not received')) . '"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>';
                    }
                } elseif ($invoice->status == INVOICE_STATUS_PAID) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<a href="' . route('owner.invoice.receipt', $invoice->id) . '" target="_blank" class="p-1 tbl-action-btn" title="' . __('Receipt') . '"><span class="iconify" data-icon="solar:bill-check-linear"></span></a>';
                }
                $html .= $this->paymentButton($invoice);
                $html .= '</div>';
                return $html;
            })
            ->rawColumns(['invoice', 'property', 'due_date', 'status', 'action'])
            ->make(true);
    }

    public function getBankPendingInvoicesData(Request $request)
    {
        $invoice = Invoice::query()
            ->join('orders', 'invoices.order_id', '=', 'orders.id')
            ->join('gateways', 'orders.gateway_id', '=', 'gateways.id')
            ->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            // Tenants' "I paid" requests: bank transfers (with a deposit slip) and cash.
            ->leftJoin('file_managers', ['orders.deposit_slip_id' => 'file_managers.id', 'file_managers.origin_type' => (DB::raw("'App\\\Models\\\Order'"))])
            ->select(['invoices.*', 'gateways.title as gatewayTitle', 'gateways.slug as gatewaySlug', 'file_managers.file_name', 'file_managers.folder_name', 'orders.created_at as requested_at'])
            ->whereIn('gateways.slug', ['bank', 'cash'])
            ->whereNull('orders.deleted_at')
            ->where('invoices.status', '!=', INVOICE_STATUS_PAID)
            ->where('invoices.owner_user_id', getOwnerUserId())
            ->orderByDesc('invoices.id')
            ->where('orders.payment_status', INVOICE_STATUS_PENDING);
        $this->applyInvoiceFilters($invoice, $request);
        return datatables($invoice)
            ->addColumn('invoice', function ($invoice) {
                return '<h6>' . $invoice->invoice_no . '</h6>
                        <p class="font-13">' . $invoice->name . '</p>';
            })
            ->addColumn('property', function ($invoice) {
                return '<h6>' . @$invoice->property->name . '</h6>
                        <p class="font-13">' . @$invoice->propertyUnit->unit_name . '</p>';
            })
            ->addColumn('due_date', function ($item) {
                return $item->due_date;
            })
            ->addColumn('amount', function ($invoice) {
                return currencyPrice(invoiceItemTotalAmount($invoice->id));
            })
            ->addColumn('gateway', function ($invoice) {
                $when = $invoice->requested_at ? '<p class="font-13">' . e(__('Sent :date', ['date' => \Carbon\Carbon::parse($invoice->requested_at)->format('d M Y')])) . '</p>' : '';
                if ($invoice->gatewaySlug == 'bank' && $invoice->file_name) {
                    return '<a href="' . getFileUrl($invoice->folder_name, $invoice->file_name) . '" title="' . e(__('Download deposit slip')) . '" download>' . e($invoice->gatewayTitle) . '</a>' . $when;
                }
                if ($invoice->gatewaySlug == 'cash') {
                    return e(__('Cash (tenant says paid)')) . $when;
                }
                return e($invoice->gatewayTitle) . $when;
            })
            ->addColumn('status', function ($invoice) {
                if ($invoice->status == INVOICE_STATUS_PAID) {
                    return '<div class="status-btn status-btn-blue font-13 radius-4">Paid</div>';
                } elseif ($invoice->status == INVOICE_STATUS_OVER_DUE) {
                    return '<div class="status-btn status-btn-red font-13 radius-4">Due</div>';
                } else {
                    return '<div class="status-btn status-btn-orange font-13 radius-4">Pending</div>';
                }
            })
            ->addColumn('action', function ($invoice) {
                $html = '<div class="tbl-action-btns d-inline-flex">';
                if ($invoice->status == INVOICE_STATUS_PENDING) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn edit" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></button>';
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<button type="button" onclick="deleteItem(\'' . route('owner.invoice.destroy', $invoice->id) . '\', \'allInvoiceDatatable\', \'POST\')" class="p-1 tbl-action-btn" title="' . __('Delete') . '"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>';
                    if ($invoice->gatewaySlug == 'bank' && !empty($invoice->file_name)) {
                        $html .= '<a href="' . getFileUrl($invoice->folder_name, $invoice->file_name) . '"  class="p-1 tbl-action-btn" title="' . __('Bank slip download') . '" download><span class="iconify" data-icon="solar:download-minimalistic-linear"></span></a>';
                    }
                    if (in_array($invoice->gatewaySlug, ['bank', 'cash'])) {
                        // Approve with the "Record payment" button; decline if the money never arrived.
                        $html .= '<button type="button" class="p-1 tbl-action-btn" data-cx-decline="' . $invoice->id . '" data-no="' . e($invoice->invoice_no) . '" title="' . e(__('Decline: money not received')) . '"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>';
                    }
                } elseif ($invoice->status == INVOICE_STATUS_PAID) {
                    $html .= '<button type="button" class="p-1 tbl-action-btn view" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('View') . '"><span class="iconify" data-icon="solar:eye-linear"></span></button>';
                    $html .= '<a href="' . route('owner.invoice.receipt', $invoice->id) . '" target="_blank" class="p-1 tbl-action-btn" title="' . __('Receipt') . '"><span class="iconify" data-icon="solar:bill-check-linear"></span></a>';
                }
                $html .= $this->paymentButton($invoice);
                $html .= '</div>';
                return $html;
            })
            ->rawColumns(['invoice', 'property', 'status', 'gateway', 'action'])
            ->make(true);
    }

    public function getOverDueInvoicesData($request)
    {
        $invoice = Invoice::query()
            ->where('invoices.owner_user_id', getOwnerUserId())
            ->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            ->select(['invoices.*', 'properties.name as property_name', 'property_units.unit_name'])
            ->overDue();
        $this->applyInvoiceFilters($invoice, $request);
        return datatables($invoice)
            ->addColumn('invoice', function ($invoice) {
                return '<h6>' . $invoice->invoice_no . '</h6>
                        <p class="font-13">' . $invoice->name . '</p>';
            })
            ->addColumn('property', function ($invoice) {
                return '<h6>' . @$invoice->property->name . '</h6>
                        <p class="font-13">' . @$invoice->propertyUnit->unit_name . '</p>';
            })
            ->addColumn('due_date', function ($item) {
                return $item->due_date;
            })
            ->addColumn('amount', function ($invoice) {
                return currencyPrice(invoiceItemTotalAmount($invoice->id));
            })
            ->addColumn('status', function ($invoice) {
                if ($invoice->status == INVOICE_STATUS_PAID) {
                    return '<div class="status-btn status-btn-blue font-13 radius-4">Paid</div>';
                } elseif ($invoice->status == INVOICE_STATUS_OVER_DUE) {
                    return '<div class="status-btn status-btn-red font-13 radius-4">Due</div>';
                } else {
                    return '<div class="status-btn status-btn-orange font-13 radius-4">Pending</div>';
                }
            })
            ->addColumn('action', function ($invoice) {
                return '<div class="tbl-action-btns d-inline-flex">
                            <a href="#" data-updateurl="' . route('owner.invoice.update', $invoice->id) . '" class="p-1 tbl-action-btn edit" data-id="' . $invoice->id . '" data-detailsurl="' . route('owner.invoice.details', $invoice->id) . '" title="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></a>
                            <a href="#" class="p-1 tbl-action-btn" title="View"><span class="iconify" data-icon="solar:eye-linear"></span></a>
                            <button onclick="deleteItem(\'' . route('owner.invoice.destroy', $invoice->id) . '\', \'overdueInvoiceDatatable\', \'POST\')" class="p-1 tbl-action-btn" title="' . __('Delete') . '"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>
                            ' . $this->paymentButton($invoice) . '
                        </div>';
            })
            ->rawColumns(['invoice', 'property', 'status', 'action'])
            ->make(true);
    }

    public function store($request)
    {
        DB::beginTransaction();
        try {
            $tenant = Tenant::where('owner_user_id', getOwnerUserId())->where('unit_id', $request->property_unit_id)->where('status', TENANT_STATUS_ACTIVE)->first();
            if (!$tenant) {
                throw new Exception(__('Tenant Not Found'));
            }
            if ((int) $tenant->property_id !== (int) $request->property_id) {
                throw new Exception(__('That unit does not belong to the selected property.'));
            }
            $id = $request->get('id', '');
            $invoiceExist = Invoice::query()
                ->where('property_id', $request->property_id)
                ->where('property_unit_id', $request->property_unit_id)
                ->where('owner_user_id', getOwnerUserId())
                ->where('month', $request->month)
                ->whereYear('created_at', '=', date('Y'))
                ->where(function ($q) use ($id) {
                    if ($id != '') {
                        $q->whereNot('id', $id);
                    }
                })
                ->exists();
            if ($invoiceExist) {
                throw new Exception(__('Invoice Already Generated'));
            }
            if ($id != '') {
                $invoice = Invoice::where('owner_user_id', getOwnerUserId())->findOrFail($id);
                if ((int) $invoice->status === INVOICE_STATUS_PAID) {
                    throw new Exception(__('This invoice is paid. Undo the payment first if it needs changing.'));
                }
            } else {
                if (!getOwnerLimit(RULES_INVOICE) > 0) {
                    throw new Exception(__('Your Invoice Limit finished'));
                }
                $invoice = new Invoice();
            }
            $invoice->name = $request->name;
            $invoice->tenant_id = $tenant->id;
            $invoice->owner_user_id = getOwnerUserId();
            $invoice->property_id = $request->property_id;
            $invoice->property_unit_id = $request->property_unit_id;
            $invoice->month = $request->month;
            $invoice->due_date = $request->due_date;
            $invoice->save();

            $totalAmount = 0;
            $totalTax = 0;
            $now = now();
            if (is_null($request->invoiceItem)) {
                throw new Exception(__('Add invoice item at least one'));
            }
            if ($request->invoiceItem['invoice_type_id'] > 0) {
                for ($i = 0; $i < count($request->invoiceItem['invoice_type_id']); $i++) {
                    if ($request->invoiceItem['id'][$i]) {
                        $invoiceItem = InvoiceItem::where('invoice_id', $invoice->id)->findOrFail($request->invoiceItem['id'][$i]);
                    } else {
                        $invoiceItem = new InvoiceItem();
                    }
                    $invoiceItem->invoice_id = $invoice->id;
                    $invoiceItem->invoice_type_id = $request->invoiceItem['invoice_type_id'][$i];
                    $invoiceItem->amount = $request->invoiceItem['amount'][$i];
                    $invoiceItem->description = $request->invoiceItem['description'][$i];
                    $invoiceItem->updated_at = $now;
                    InvoiceType::where('owner_user_id', getOwnerUserId())->findOrFail($request->invoiceItem['invoice_type_id'][$i]);
                    // Calyx does not charge tax on rent or any other invoice item.
                    $invoiceItem->tax_amount = 0;
                    $invoiceItem->save();
                    $totalAmount += $invoiceItem->amount + $invoiceItem->tax_amount;
                    $totalTax += $invoiceItem->tax_amount;
                }
                InvoiceItem::where('invoice_id', $invoice->id)->where('updated_at', '!=', $now)->get()->map(function ($q) {
                    $q->delete();
                });
            }
            $invoice->amount = $totalAmount;
            $invoice->tax_amount = $totalTax;
            $invoice->save();
            $title = __("You have a new invoice");
            $body = __("Please check the invoice and response as soon as possible.");
            addNotification($title, $body, null, null, $tenant->user_id, auth()->user()->id);

            if (getOption('send_email_status', 0) == ACTIVE) {
                $emails = [$tenant->user->email];
                $subject = __('Invoice') . ' ' . $invoice->invoice_no . ' ' . __('due on date') . ' ' . $request->due_date;
                $title = __('A new invoice was generated!');
                $message = __('You have a new invoice');
                $ownerUserId = getOwnerUserId();
                $amount = $totalAmount;
                $dueDate = $request->due_date;
                $month = $request->month;
                $invoiceNo = $invoice->invoice_no;
                $status = __('Pending');

                // send mail
                $mailService = new MailService;
                $template = EmailTemplate::where('owner_user_id', $ownerUserId)->where('category', EMAIL_TEMPLATE_INVOICE)->where('status', ACTIVE)->first();
                if ($template) {
                    $customizedFieldsArray = [
                        '{{amount}}' => $invoice->amount,
                        '{{due_date}}' => $invoice->due_date,
                        '{{month}}' => $invoice->month,
                        '{{invoice_no}}' => $invoice->invoice_no,
                        '{{app_name}}' => getOption('app_name')
                    ];
                    $content = getEmailTemplate($template->body, $customizedFieldsArray);
                    $pdf = app(\App\Http\Controllers\BillingDocumentController::class)->generateInvoicePdf($invoice);
                    $mailService->sendCustomizeMail($emails, $template->subject, $content, $pdf['data'], $pdf['filename']);
                } else {
                    $pdf = app(\App\Http\Controllers\BillingDocumentController::class)->generateInvoicePdf($invoice);
                    $mailService->sendInvoiceMail($emails, $subject, $message, $ownerUserId, $title, $amount, $dueDate, $month, $invoiceNo, $status, $pdf['data'], $pdf['filename']);
                }
            }

            DB::commit();
            $message = $request->id ? __(UPDATED_SUCCESSFULLY) : __(CREATED_SUCCESSFULLY);
            return $this->success([], $message);
        } catch (\Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function sendSingleNotification($request)
    {
        try {
            $invoice = Invoice::where('owner_user_id', getOwnerUserId())->findOrFail($request->invoice_id);
            addNotification($request->title, $request->body, null, null, $invoice->tenant->user_id, getOwnerUserId());
            $message = __("Notification Sent Successfully");
            if (getOption('send_email_status', 0) == ACTIVE) {
                $emails = [$invoice->tenant->user->email];
                $subject = $request->title;
                $message = $request->body;
                $ownerUserId = getOwnerUserId();

                $mailService = new MailService;
                $template = EmailTemplate::where('owner_user_id', $ownerUserId)->where('category', EMAIL_TEMPLATE_REMINDER)->where('status', ACTIVE)->first();
                if ($template) {
                    $customizedFieldsArray = [
                        '{{app_name}}' => getOption('app_name')
                    ];
                    $content = getEmailTemplate($template->body, $customizedFieldsArray);
                    $mailService->sendCustomizeMail($emails, $template->subject, $content);
                } else {
                    $mailService->sendReminderMail($emails, $subject, $message, $ownerUserId);
                }
            }
            $message = __("Notification Sent Successfully");
            return $this->success([], $message);
        } catch (\Exception $e) {
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function sendMultiNotification($request)
    {
        try {
            $tenants = Tenant::query()
                ->where('owner_user_id', getOwnerUserId())
                ->where('status', TENANT_STATUS_ACTIVE)
                ->when($request->property_id, function ($q) use ($request) {
                    $q->where('property_id', $request->property_id);
                })
                ->when($request->unit_id, function ($q) use ($request) {
                    $q->where('unit_id', $request->unit_id);
                })
                ->select('user_id')
                ->get();

            $mailService = new MailService;
            foreach ($tenants as $tenant) {
                addNotification($request->title, $request->body, null, null, $tenant->user_id, getOwnerUserId());
                if (getOption('send_email_status', 0) == ACTIVE) {
                    $emails = [$tenant->user->email];
                    $subject = $request->title;
                    $message = $request->body;
                    $ownerUserId = getOwnerUserId();

                    $template = EmailTemplate::where('owner_user_id', $ownerUserId)->where('category', EMAIL_TEMPLATE_REMINDER)->where('status', ACTIVE)->first();
                    if ($template) {
                        $customizedFieldsArray = [
                            '{{app_name}}' => getOption('app_name')
                        ];
                        $content = getEmailTemplate($template->body, $customizedFieldsArray);
                        $mailService->sendCustomizeMail($emails, $template->subject, $content);
                    } else {
                        $mailService->sendReminderMail($emails, $subject, $message, $ownerUserId);
                    }
                }
            }
            $message = __("Notification Sent Successfully");
            return $this->success([], $message);
        } catch (\Exception $e) {
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $invoice = Invoice::where('owner_user_id', getOwnerUserId())->findOrFail($id);
            if ((int) $invoice->status === INVOICE_STATUS_PAID) {
                throw new Exception(__('A paid invoice cannot be deleted. Undo the payment first.'));
            }
            $invoice->delete();
            DB::commit();
            $message = __(DELETED_SUCCESSFULLY);
            return $this->success([], $message);
        } catch (\Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function types()
    {
        $data = InvoiceType::where('owner_user_id', getOwnerUserId())->get();
        return $data?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function getById($id)
    {
        if (auth()->user()->role == USER_ROLE_OWNER) {
            $userId = auth()->id();
        } else {
            $userId = auth()->user()->owner_user_id;
        }
        $data = Invoice::where('owner_user_id', $userId)
            // A tenant may only open invoices addressed to them, not other tenants of the same owner.
            ->when(auth()->user()->role == USER_ROLE_TENANT, function ($q) {
                $q->whereIn('tenant_id', Tenant::where('user_id', auth()->id())->pluck('id'));
            })
            ->findOrFail($id);
        return $data?->makeHidden(['created_at', 'updated_at', 'deleted_at', 'invoice_recurring_setting_id']);
    }

    public function getByIdCheckTenantAuthId($id)
    {
        $data = Invoice::query()
            ->where('owner_user_id', auth()->user()->owner_user_id)
            ->where('tenant_id', auth()->user()->tenant->id)
            ->findOrFail($id);
        return $data?->makeHidden(['created_at', 'updated_at', 'deleted_at', 'invoice_recurring_setting_id']);
    }

    public function getItemsByInvoiceId($id)
    {
        $data = InvoiceItem::where('invoice_id', $id)->get();
        return $data?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function ownerInfo($ownerUserId)
    {
        $data = Owner::query()
            ->leftJoin('file_managers', 'owners.logo_id', '=', 'file_managers.id')
            ->where('user_id', $ownerUserId)
            ->select(['owners.print_name', 'owners.print_address', 'owners.print_contact', 'file_managers.folder_name', 'file_managers.file_name'])
            ->first();
        return $data;
    }

    public function getByTenantId($id)
    {
        $invoices = Invoice::where('owner_user_id', auth()->user()->owner_user_id)->where('tenant_id', $id)->get();
        return $invoices?->makeHidden(['updated_at', 'deleted_at', 'invoice_recurring_setting_id']);
    }

    public function getOrderById($id)
    {
        $order = Order::query()
            ->leftJoin('gateways', 'orders.gateway_id', '=', 'gateways.id')
            ->select(['orders.*', 'gateways.title as gatewayTitle'])
            ->where('orders.payment_status', INVOICE_STATUS_PAID)
            ->where('orders.id', $id)
            ->first();
        return $order?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function getCurrencyByGatewayId($id)
    {
        $currencies = GatewayCurrency::where('owner_user_id', auth()->user()->owner_user_id)->where('gateway_id', $id)->get();
        foreach ($currencies as $currency) {
            $currency->symbol = $currency->symbol;
        }
        return $currencies?->makeHidden(['created_at', 'updated_at', 'deleted_at', 'gateway_id', 'owner_user_id']);
    }

    public function paymentStatusChange($request)
    {
        DB::beginTransaction();
        try {

            if ($request->status == INVOICE_STATUS_PAID) {
                $invoice = Invoice::where('owner_user_id', getOwnerUserId())->findOrFail($request->id);
                $order = Order::find($invoice->order_id);
                if (is_null($order)) {
                    $order = Order::create([
                        'user_id' => $invoice->tenant->user->id,
                        'invoice_id' => $invoice->id,
                        'amount' => $invoice->amount,
                        'system_currency' => Currency::where('current_currency', ACTIVE)->first()->currency_code,
                        'conversion_rate' => 1,
                        'subtotal' => $invoice->amount,
                        'total' => $invoice->amount,
                        'transaction_amount' => $invoice->amount * 1,
                        'payment_status' => INVOICE_STATUS_PENDING,
                        'bank_id' => null,
                        'bank_name' => null,
                        'bank_account_number' => null,
                        'deposit_by' => null,
                        'deposit_slip_id' => null
                    ]);
                }

                $order->payment_status = INVOICE_STATUS_PAID;
                $order->transaction_id = str_replace("-", "", uuid_create(UUID_TYPE_RANDOM));
                $order->save();

                $invoice->order_id = $order->id;
                $invoice->status = INVOICE_STATUS_PAID;
                $invoice->save();
            }
            DB::commit();
            $message = __(UPDATED_SUCCESSFULLY);
            return $this->success([], $message);
        } catch (\Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }
}
