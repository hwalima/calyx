@extends('maintainer.layouts.app')

@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div
                                class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ $pageTitle }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('maintainer.dashboard') }}"
                                                title="{{ __('Dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">

                        <!-- All Maintainer Table Area Start -->
                        <div class="maintaince-request-table-area">
                            <!-- datatable Start -->
                            <div class="bg-off-white theme-border radius-4 p-25">
                                <table id="allDataTable" class="table bg-off-white aaa theme-border p-20 dt-responsive">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Request Id') }}</th>
                                            <th class="all">{{ __('Issue') }}</th>
                                            <th class="desktop">{{ __('Where') }}</th>
                                            <th class="desktop">{{ __('Details') }}</th>
                                            <th class="desktop">{{ __('Status') }}</th>
                                            <th class="all">{{ __('Action') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($requests as $request)
                                            <tr>
                                                <td>{{ $request->request_id }}</td>
                                                <td>{{ $request->issue_name }}</td>
                                                <td>{{ $request->property_name }}{{ $request->unit_name ? ' · ' . $request->unit_name : '' }}</td>
                                                <td>{{ Str::limit($request->details, 50, '...') }}</td>
                                                <td>
                                                    @if ($request->status == MAINTENANCE_REQUEST_STATUS_COMPLETE)
                                                        <div class="status-btn status-btn-green font-13 radius-4">
                                                            {{ __('Completed') }}</div>
                                                    @elseif($request->status == MAINTENANCE_REQUEST_STATUS_INPROGRESS)
                                                        <div class="status-btn status-btn-orange font-13 radius-4">
                                                            {{ __('In Progress') }}</div>
                                                    @else
                                                        <div class="status-btn status-btn-red font-13 radius-4">
                                                            {{ __('Pending') }}</div>
                                                    @endif

                                                </td>
                                                <td>
                                                    <div class="tbl-action-btns d-inline-flex">
                                                        <button type="button"
                                                                onclick="getEditModal('{{ route('maintainer.maintenance-request.view', $request->id) }}', '#viewModal')"
                                                                class="p-1 tbl-action-btn reminder" title="{{ __('View') }}" aria-label="{{ __('View') }}">
                                                            <span class="iconify" data-icon="solar:eye-linear"></span>
                                                        </button>
                                                        <button type="button" class="p-1 tbl-action-btn view" data-id="{{ $request->id }}"
                                                                title="{{ __('Update progress') }}" aria-label="{{ __('Update progress') }}">
                                                            <span class="iconify" data-icon="solar:checklist-minimalistic-linear"></span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="viewModal" tabindex="-1" aria-labelledby="addModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
            </div>
        </div>
    </div>
    <div class="modal fade" id="progressModal" tabindex="-1" aria-labelledby="progressModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="progressModalLabel">{{ __('Update progress') }}</h4>
                        <p class="cx-panel__sub mb-0 issue_name"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span
                            class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <form class="ajax" action="{{ route('maintainer.maintenance-request.status.change') }}" method="POST"
                      enctype="multipart/form-data" data-handler="getShowMessage">
                    @csrf
                    <input type="hidden" name="id" id="id">
                    <div class="modal-body">
                        <p class="view_details mb-3"></p>
                        <p class="small mb-3"><a href="" target="_blank" rel="noopener" class="attach"></a></p>
                        <div class="mb-3">
                            <label class="label-text-title color-heading font-medium mb-2" for="mStatus">{{ __('Status') }}</label>
                            <select class="form-select status" name="status" id="mStatus">
                                <option value="{{ MAINTENANCE_REQUEST_STATUS_PENDING }}">{{ __('Pending') }}</option>
                                <option value="{{ MAINTENANCE_REQUEST_STATUS_INPROGRESS }}">{{ __('In Progress') }}</option>
                                <option value="{{ MAINTENANCE_REQUEST_STATUS_COMPLETE }}">{{ __('Completed') }}</option>
                            </select>
                        </div>
                        <div class="mb-3 m-resolved">
                            <label class="label-text-title color-heading font-medium mb-2" for="mResolved">{{ __('Resolved Date') }}</label>
                            <input type="date" class="form-control resolved_date" name="resolved_date" id="mResolved">
                        </div>
                        <div class="mb-3">
                            <label class="label-text-title color-heading font-medium mb-2" for="mAmount">{{ __('Cost of the repair') }}</label>
                            <input type="number" class="form-control amount" name="amount" id="mAmount" step="any" min="0"
                                   placeholder="{{ __('Leave empty if not known yet') }}">
                        </div>
                        <div class="mb-1">
                            <label class="label-text-title color-heading font-medium mb-2" for="mInvoice">{{ __('Invoice') }}</label>
                            <input type="file" class="form-control" name="invoice" id="mInvoice">
                            <small><a href="" target="_blank" rel="noopener" class="invoice"></a></small>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-end gap-2">
                        <button type="button" class="theme-btn-back" data-bs-dismiss="modal">{{ __('Back') }}</button>
                        <button type="submit" class="theme-btn">{{ __('Update') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <input type="hidden" id="getInfoRoute" value="{{ route('maintainer.maintenance-request.get.info') }}">
@endsection
@push('style')
    @include('common.layouts.datatable-style')
@endpush

@push('script')
    @include('common.layouts.datatable-script')
    <script src="{{ asset('/') }}assets/js/pages/alldatatables.init.js"></script>
    <script src="{{ asset('assets/js/custom/maintainer-maintenance-request.js') }}?v={{ @filemtime(public_path('assets/js/custom/maintainer-maintenance-request.js')) }}"></script>
@endpush
