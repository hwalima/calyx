@extends(getLayout() . '.layouts.app')

@section('content')
    <!-- Right Content Start -->
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <!-- Page Content Wrapper Start -->
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <!-- start page title -->
                    <div class="row">
                        <div class="col-12">
                            <div
                                class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ $pageTitle }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route(getLayout() . '.dashboard') }}"
                                                title="{{ __('Dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item">{{ __('Profile') }}</li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- end page title -->

                    <div class="settings-page-layout-wrap position-relative">
                        <div class="row">
                            <div class="col-md-12 col-lg-12 col-xl-12 col-xxl-12">
                                <div class="account-settings-rightside bg-off-white theme-border radius-4 p-25">
                                    <div class="language-settings-page-area">
                                        <div class="profile-page-content-area">
                                            <form action="{{ route('profile.update') }}" method="post"
                                                enctype="multipart/form-data">
                                                @csrf
                                                <div class="settings-inner-box bg-white theme-border radius-4 mb-25">
                                                    <div class="settings-inner-box-fields pb-0">
                                                        <div class="settings-inner-box-title border-bottom p-20">
                                                            <h4>{{ __('Personal Information') }}</h4>
                                                        </div>
                                                    </div>
                                                    <div class="settings-inner-box-fields p-20 pb-0">
                                                        <div class="row rg-24">
                                                            <div class="col-12 d-flex justify-content-between flex-wrap">
                                                                <!-- Upload Profile Photo Box Start -->
                                                                <div
                                                                    class="upload-profile-photo-box upload-profile-photo-with-delete-btn mb-25">
                                                                    <div
                                                                        class="profile-user position-relative d-inline-block">
                                                                        @if((auth()->user()->role == USER_ROLE_OWNER) || (auth()->user()->role == USER_ROLE_TEAM_MEMBER))
                                                                        <img src="@if (auth()->user()->image) {{ auth()->user()->image }} @else {{ asset('assets/images/users/empty-user.jpg') }} @endif"
                                                                            class="rounded-circle avatar-xl default-user-profile-image">
                                                                        @elseif(auth()->user()->role == USER_ROLE_TENANT)
                                                                            <img src="@if (auth()->user()->image) {{ auth()->user()->image }} @else {{ asset('assets/images/users/empty-user.jpg') }} @endif"
                                                                                 class="rounded-circle avatar-xl default-user-profile-image">
                                                                        @elseif(auth()->user()->role == USER_ROLE_MAINTAINER)
                                                                            <img src="@if(auth()->user()->image){{auth()->user()->image}} @else {{ asset('assets/images/users/empty-user.jpg') }} @endif"
                                                                                 class="rounded-circle avatar-xl default-user-profile-image">
                                                                        @elseif(auth()->user()->role == USER_ROLE_ADMIN)
                                                                            <img src="@if(auth()->user()->image){{auth()->user()->image}} @else {{ asset('assets/images/users/empty-user.jpg') }} @endif"
                                                                                 class="rounded-circle avatar-xl default-user-profile-image">
                                                                        @endif
                                                                        <div
                                                                            class="avatar-xs p-0 rounded-circle default-profile-photo-edit">
                                                                            <input id="default-profile-img-file-input"
                                                                                type="file" name="image"
                                                                                class="default-profile-img-file-input">
                                                                            <label for="default-profile-img-file-input"
                                                                                class="default-profile-photo-edit avatar-xs">
                                                                                <span class="avatar-title rounded-circle"
                                                                                    title="Change Image">
                                                                                    <i class="iconify" data-icon="solar:camera-bold"></i>
                                                                                </span>
                                                                            </label>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <!-- Upload Profile Photo Box End -->
                                                                @if (auth()->user()->role == USER_ROLE_TENANT || auth()->user()->role == USER_ROLE_MAINTAINER)
                                                                    <div>
                                                                        <button type="button" class="theme-btn-red"
                                                                            id="deleteMyAccountBtn"
                                                                            title="{{ __('Delete my account') }}">{{ __('Delete my Account') }}</button>
                                                                    </div>
                                                                @endif
                                                            </div>

                                                            <div class="col-md-4 mb-25">
                                                                <label
                                                                    class="label-text-title color-heading font-medium mb-2">{{ __('First Name') }}</label>
                                                                <input type="text" class="form-control" name="first_name"
                                                                    placeholder="{{ __('First Name') }}"
                                                                    value="{{ auth()->user()->first_name }}">
                                                                @error('first_name')
                                                                    <span class="text-danger">{{ $message }}</span>
                                                                @enderror
                                                            </div>
                                                            <div class="col-md-4 mb-25">
                                                                <label
                                                                    class="label-text-title color-heading font-medium mb-2">{{ __('Last Name') }}</label>
                                                                <input type="text" class="form-control" name="last_name"
                                                                    placeholder="{{ __('Last Name') }}"
                                                                    value="{{ auth()->user()->last_name }}">
                                                                @error('last_name')
                                                                    <span class="text-danger">{{ $message }}</span>
                                                                @enderror
                                                            </div>
                                                            <div class="col-md-4 mb-25">
                                                                <label
                                                                    class="label-text-title color-heading font-medium mb-2">{{ __('Email') }}</label>
                                                                <input type="email" class="form-control" name="email"
                                                                    placeholder="{{ __('Email') }}"
                                                                    value="{{ auth()->user()->email }}"
                                                                    {{ auth()->user()->role == USER_ROLE_ADMIN || auth()->user()->role == USER_ROLE_OWNER ? '' : 'readonly' }}>
                                                                @error('email')
                                                                    <span class="text-danger">{{ $message }}</span>
                                                                @enderror
                                                            </div>
                                                            <div class="col-md-4 mb-25">
                                                                <label
                                                                    class="label-text-title color-heading font-medium mb-2">{{ __('Contact Number') }}</label>
                                                                <input type="text" class="form-control"
                                                                    name="contact_number"
                                                                    placeholder="{{ __('Contact Number') }}"
                                                                    value="{{ auth()->user()->contact_number }}">
                                                                @error('contact_number')
                                                                    <span class="text-danger">{{ $message }}</span>
                                                                @enderror
                                                            </div>
                                                            @if(auth()->user()->role != USER_ROLE_TEAM_MEMBER)
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Date of birth') }}</label>
                                                                    <input type="date" class="form-control"
                                                                           name="date_of_birth"
                                                                           placeholder="{{ __('Date of birth') }}"
                                                                           value="{{ auth()->user()->date_of_birth }}">
                                                                    @error('date_of_birth')
                                                                    <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('NID Number') }}</label>
                                                                    <input type="text" class="form-control" name="nid_number"
                                                                           placeholder="{{ __('NID Number') }}"
                                                                           value="{{ auth()->user()->nid_number }}">
                                                                    @error('nid_number')
                                                                    <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                                @if (auth()->user()->role == USER_ROLE_OWNER)
                                                    <div class="settings-inner-box bg-white theme-border radius-4 mb-25">
                                                        <div class="settings-inner-box-fields pb-0">
                                                            <div class="settings-inner-box-title border-bottom p-20">
                                                                <h4>{{ __('Print Details') }}</h4>
                                                            </div>
                                                        </div>
                                                        <div class="settings-inner-box-fields p-20 pb-0">
                                                            <div class="row">
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Print Name') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        value="{{ $owner->print_name }}"
                                                                        name="print_name"
                                                                        placeholder="{{ __('Name') }}">
                                                                    @error('print_name')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Print Address') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        value="{{ $owner->print_address }}"
                                                                        name="print_address"
                                                                        placeholder="{{ __('Address') }}">
                                                                    @error('print_address')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Print Contact') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        value="{{ $owner->print_contact }}"
                                                                        name="print_contact"
                                                                        placeholder="{{ __('Contact') }}">
                                                                    @error('print_contact')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Print Logo') }}</label>
                                                                    <div class="upload-profile-photo-box mb-25">
                                                                        <div
                                                                            class="profile-user position-relative d-inline-block">
                                                                            @if ($owner->file_name)
                                                                                <img src="{{ assetUrl($owner->folder_name . '/' . $owner->file_name) }}"
                                                                                    class="rounded-circle avatar-xl user-profile-image">
                                                                            @else
                                                                                <img src="{{ asset('assets/images/users/empty-user.jpg') }}"
                                                                                    class="rounded-circle avatar-xl user-profile-image">
                                                                            @endif
                                                                            <div
                                                                                class="avatar-xs p-0 rounded-circle profile-photo-edit">
                                                                                <input id="profile-img-file-input"
                                                                                    name="print_logo" type="file"
                                                                                    class="profile-img-file-input">
                                                                                <label for="profile-img-file-input"
                                                                                    class="profile-photo-edit avatar-xs">
                                                                                    <span
                                                                                        class="avatar-title rounded-circle"
                                                                                        title="Upload Image">
                                                                                        <i class="iconify" data-icon="solar:camera-bold"></i>
                                                                                    </span>
                                                                                </label>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="settings-inner-box bg-white theme-border radius-4 mb-25" id="signature">
                                                        <div class="settings-inner-box-fields pb-0">
                                                            <div class="settings-inner-box-title border-bottom p-20">
                                                                <h4>{{ __('Signature') }}</h4>
                                                                <p class="cx-muted small mb-0 mt-1">{{ __('Your leases, invoices, receipts, statements and notices are signed with this automatically, including ones already issued.') }}</p>
                                                            </div>
                                                        </div>
                                                        <div class="settings-inner-box-fields p-20 pb-0">
                                                            <div class="row">
                                                                <div class="col-lg-6 mb-25">
                                                                    <span class="label-text-title color-heading font-medium mb-2 d-block">{{ __('Current signature') }}</span>
                                                                    <div class="cx-sig-current" data-sig-current>
                                                                        @if ($documentOwner->signature)
                                                                            <img src="{{ $documentOwner->signature }}" alt="{{ __('Your signature') }}">
                                                                        @else
                                                                            <span class="cx-muted small">{{ __('No signature yet. Documents are printed with a blank line to sign by hand.') }}</span>
                                                                        @endif
                                                                    </div>
                                                                    @if ($documentOwner->signature)
                                                                        <div class="form-check mt-2">
                                                                            <input class="form-check-input" type="checkbox" name="remove_signature" value="1" id="cxSigRemove">
                                                                            <label class="form-check-label small" for="cxSigRemove">{{ __('Remove my signature from documents') }}</label>
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                                <div class="col-lg-6 mb-25">
                                                                    <div class="cx-sig-tabs" role="tablist" aria-label="{{ __('How to add a signature') }}">
                                                                        <button type="button" class="is-on" role="tab" aria-selected="true" data-sig-tab="upload">{{ __('Upload a picture') }}</button>
                                                                        <button type="button" role="tab" aria-selected="false" data-sig-tab="draw">{{ __('Draw it') }}</button>
                                                                    </div>
                                                                    <div data-sig-panel="upload">
                                                                        <label class="label-text-title color-heading font-medium mb-2" for="cxSigFile">{{ __('Signature picture') }}</label>
                                                                        <input type="file" class="form-control" id="cxSigFile" name="signature" accept="image/png,image/jpeg">
                                                                        <p class="cx-muted small mt-1 mb-0">{{ __('Sign on white paper and take a photo or scan, or use a PNG with a transparent background. Up to 2 MB.') }}</p>
                                                                        @error('signature')<span class="text-danger small">{{ $message }}</span>@enderror
                                                                    </div>
                                                                    <div data-sig-panel="draw" hidden>
                                                                        <span class="label-text-title color-heading font-medium mb-2 d-block">{{ __('Sign in the box') }}</span>
                                                                        <canvas class="cx-sig-pad" width="560" height="180" data-sig-pad aria-label="{{ __('Signature drawing area') }}"></canvas>
                                                                        <div class="d-flex justify-content-between align-items-center mt-1">
                                                                            <span class="cx-muted small">{{ __('Use your mouse, finger or stylus.') }}</span>
                                                                            <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-sig-clear>{{ __('Clear') }}</button>
                                                                        </div>
                                                                        <input type="hidden" name="signature_drawn" data-sig-drawn>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6 mb-25">
                                                                    <label class="label-text-title color-heading font-medium mb-2" for="cxSigName">{{ __('Signed by') }}</label>
                                                                    <input type="text" class="form-control" id="cxSigName" name="signatory_name" maxlength="120"
                                                                           value="{{ $owner->signatory_name }}" placeholder="{{ trim(auth()->user()->first_name . ' ' . auth()->user()->last_name) }}">
                                                                </div>
                                                                <div class="col-md-6 mb-25">
                                                                    <label class="label-text-title color-heading font-medium mb-2" for="cxSigTitle">{{ __('Capacity') }}</label>
                                                                    <input type="text" class="form-control" id="cxSigTitle" name="signatory_title" maxlength="120"
                                                                           value="{{ $owner->signatory_title }}" placeholder="{{ __('Landlord / authorised agent') }}">
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                @if (auth()->user()->role == USER_ROLE_TENANT)
                                                    <div class="settings-inner-box bg-white theme-border radius-4 mb-25">
                                                        <div class="settings-inner-box-fields pb-0">
                                                            <div class="settings-inner-box-title border-bottom p-20">
                                                                <h4>{{ __('Previous Address') }}</h4>
                                                            </div>
                                                        </div>
                                                        <div class="settings-inner-box-fields p-20 pb-0">
                                                            <div class="row">
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Address') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="previous_address"
                                                                        placeholder="{{ __('Address') }}"
                                                                        value="{{ $details->previous_address }}">
                                                                    @error('previous_address')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Country') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="previous_country_id"
                                                                        placeholder="{{ __('Country') }}"
                                                                        value="{{ $details->previous_country_id }}">
                                                                    @error('previous_country_id')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('State') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="previous_state_id"
                                                                        placeholder="{{ __('State') }}"
                                                                        value="{{ $details->previous_state_id }}">
                                                                    @error('previous_state_id')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('City') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="previous_city_id"
                                                                        placeholder="{{ __('City') }}"
                                                                        value="{{ $details->previous_city_id }}">
                                                                    @error('previous_city_id')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Zip Code') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="previous_zip_code"
                                                                        placeholder="{{ __('Zip Code') }}"
                                                                        value="{{ $details->previous_zip_code }}">
                                                                    @error('previous_zip_code')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div class="settings-inner-box bg-white theme-border radius-4 mb-25">
                                                        <div class="settings-inner-box-fields pb-0">
                                                            <div class="settings-inner-box-title border-bottom p-20">
                                                                <h4>{{ __('Permanent Address') }}</h4>
                                                            </div>
                                                        </div>
                                                        <div class="settings-inner-box-fields p-20 pb-0">
                                                            <div class="row">
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Address') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="permanent_address"
                                                                        placeholder="{{ __('Address') }}"
                                                                        value="{{ $details->permanent_address }}">
                                                                    @error('permanent_address')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Country') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="permanent_country_id"
                                                                        placeholder="{{ __('Country') }}"
                                                                        value="{{ $details->permanent_country_id }}">
                                                                    @error('permanent_country_id')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('State') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="permanent_state_id"
                                                                        placeholder="{{ __('State') }}"
                                                                        value="{{ $details->permanent_state_id }}">
                                                                    @error('permanent_state_id')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('City') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="permanent_city_id"
                                                                        placeholder="{{ __('City') }}"
                                                                        value="{{ $details->permanent_city_id }}">
                                                                    @error('permanent_city_id')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Zip Code') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="permanent_zip_code"
                                                                        placeholder="{{ __('Zip Code') }}"
                                                                        value="{{ $details->permanent_zip_code }}">
                                                                    @error('permanent_zip_code')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div class="settings-inner-box bg-white theme-border radius-4 mb-25">
                                                        <div class="settings-inner-box-fields pb-0">
                                                            <div class="settings-inner-box-title border-bottom p-20">
                                                                <h4>{{ __('Other Infomation') }}</h4>
                                                            </div>
                                                        </div>
                                                        <div class="settings-inner-box-fields p-20 pb-0">
                                                            <div class="row">

                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Employment') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="job"
                                                                        placeholder="{{ __('Employment') }}"
                                                                        value="{{ $tenant->job }}">
                                                                    @error('job')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Family Member') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="family_member"
                                                                        placeholder="{{ __('Family Member') }}"
                                                                        value="{{ $tenant->family_member }}">
                                                                    @error('family_member')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>
                                                                <div class="col-md-4 mb-25">
                                                                    <label
                                                                        class="label-text-title color-heading font-medium mb-2">{{ __('Age') }}</label>
                                                                    <input type="text" class="form-control"
                                                                        name="age" placeholder="{{ __('Age') }}"
                                                                        value="{{ $tenant->age }}">
                                                                    @error('age')
                                                                        <span class="text-danger">{{ $message }}</span>
                                                                    @enderror
                                                                </div>

                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif

                                                <div class="row">
                                                    <div class="col-md-12 mb-25 d-flex justify-content-end">
                                                        <button type="submit" class="theme-btn "
                                                            title="{{ __('Update') }}">{{ __('Update') }}</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="deleteModalLabel">{{ __('Information') }}</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"><span
                            class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <form class="ajax" action="{{ route('delete-my-account') }}" method="POST" autocomplete="off"
                    data-handler="getShowMessage">
                    <div class="modal-body">
                        @csrf
                        <div class="modal-inner-form-box">
                            <div class="row">
                                <div class="col-md-12 mb-25">
                                    <p>Please type your email of this account <span
                                            class="fw-bold">({{ auth()->user()->email }})</span> to confirm its
                                        deletion from this application. After successfully deletion you can't recover this
                                        account</p>
                                    <label class="label-text-title color-heading font-medium mb-2">{{ __('Email') }}
                                        <strong class="text-danger">*</strong></label>
                                    <input type="text" class="form-control" name="email" autocomplete="off"
                                        placeholder="{{ __('Email') }}">
                                </div>
                                <div class="col-md-12 mb-25">
                                    <label class="label-text-title color-heading font-medium mb-2">{{ __('Password') }}
                                        <strong class="text-danger">*</strong></label>
                                    <input type="password" class="form-control" name="password"
                                        placeholder="{{ __('Password') }}">
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-start">
                        <button type="button" class="theme-btn-back me-3" data-bs-dismiss="modal"
                            title="{{ __('Back') }}">{{ __('Back') }}</button>
                        <button type="submit" class="theme-btn me-3"
                            title="{{ __('Delete') }}">{{ __('Delete') }}</button>
                    </div>
                </form>

            </div>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ asset('/') }}assets/js/pages/profile-setting.init.js"></script>
    <script src="{{ asset('/') }}assets/js/pages/default-profile-setting.init.js"></script>
    <script src="{{ asset('assets/js/custom/delete-my-account.js') }}"></script>
    @if (auth()->user()->role == USER_ROLE_OWNER)
    <script>
    (function () {
        'use strict';
        var pad = document.querySelector('[data-sig-pad]');
        if (!pad) return;
        var out = document.querySelector('[data-sig-drawn]');
        var file = document.getElementById('cxSigFile');
        var ctx = pad.getContext('2d');
        var drawing = false, inked = false, last = null;

        // Tabs: upload or draw. Only the active one is sent.
        document.querySelectorAll('[data-sig-tab]').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('[data-sig-tab]').forEach(function (x) {
                    var on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-selected', on);
                });
                document.querySelectorAll('[data-sig-panel]').forEach(function (p) { p.hidden = p.dataset.sigPanel !== b.dataset.sigTab; });
                if (b.dataset.sigTab === 'draw') { file.value = ''; } else { clear(); }
            });
        });

        function point(e) {
            var r = pad.getBoundingClientRect();
            return { x: (e.clientX - r.left) * pad.width / r.width, y: (e.clientY - r.top) * pad.height / r.height };
        }
        function clear() { ctx.clearRect(0, 0, pad.width, pad.height); inked = false; out.value = ''; }
        ctx.lineWidth = 2.6; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#15123b';
        pad.addEventListener('pointerdown', function (e) { drawing = true; last = point(e); pad.setPointerCapture(e.pointerId); e.preventDefault(); });
        pad.addEventListener('pointermove', function (e) {
            if (!drawing) return;
            var p = point(e);
            ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
            last = p; inked = true;
        });
        function end() { if (!drawing) return; drawing = false; if (inked) out.value = pad.toDataURL('image/png'); }
        pad.addEventListener('pointerup', end);
        pad.addEventListener('pointercancel', end);
        document.querySelector('[data-sig-clear]').addEventListener('click', clear);
    })();
    </script>
    @endif
@endpush
