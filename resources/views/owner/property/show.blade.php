@extends('owner.layouts.app')

@section('content')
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
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}"
                                                title="Dashboard">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.property.allProperty') }}"
                                                title="{{ __('Properties') }}">{{ __('Properties') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- end page title -->

                    @php
                        $cxUnitsTotal = count($units);
                        $cxOccupied = collect($units)->filter(fn ($u) => !empty($u->first_name))->count();
                        $cxVacant = max($cxUnitsTotal - $cxOccupied, 0);
                        $cxOccupancy = $cxUnitsTotal ? round($cxOccupied / $cxUnitsTotal * 100) : 0;
                        $cxGallery = collect(@$property->propertyImages ?? [])->filter(fn ($i) => @$i->single_image->file_url);
                    @endphp

                    <div class="cx-prop">
                        <!-- Hero: identity and actions -->
                        <header class="cx-prop-hero">
                            <div class="cx-prop-hero__main">
                                <span class="cx-chip cx-chip--ink">
                                    <span class="iconify" data-icon="solar:buildings-2-bold-duotone"></span>
                                    {{ $property->property_type == PROPERTY_TYPE_LEASE ? __('Leased property') : __('Own property') }}
                                </span>
                                <h2 class="cx-prop-hero__title">{{ $property->name }}</h2>
                                @if ($property->map_query)
                                    <p class="cx-prop-hero__address">
                                        <span class="iconify" data-icon="solar:map-point-bold-duotone"></span>
                                        {{ $property->map_query }}
                                    </p>
                                @endif
                            </div>
                            <div class="cx-prop-hero__actions">
                                <a href="{{ route('owner.property.edit', $property->id) }}" class="cx-btn cx-btn--primary">
                                    <span class="iconify" data-icon="solar:pen-new-square-linear"></span>{{ __('Edit property') }}
                                </a>
                                <a href="#" class="cx-btn cx-btn--ghost cx-btn--danger-text deleteItem"
                                    data-formid="delete_property_{{ $property->id }}" title="{{ __('Delete') }}">
                                    <span class="iconify" data-icon="solar:trash-bin-trash-linear"></span>{{ __('Delete') }}
                                </a>
                                <form action="{{ route('owner.property.destroy', $property->id) }}" method="post"
                                    id="delete_property_{{ $property->id }}" class="d-none">
                                    @csrf
                                    @method('DELETE')
                                </form>
                            </div>
                        </header>

                        <!-- Key figures -->
                        <section class="cx-prop-stats" aria-label="{{ __('Key figures') }}">
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Units') }}</span>
                                <span class="cx-stat__value">{{ $cxUnitsTotal }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Occupied') }}</span>
                                <span class="cx-stat__value">{{ $cxOccupied }}</span>
                                <span class="cx-stat__bar"><span style="width: {{ $cxOccupancy }}%"></span></span>
                                <span class="cx-stat__note">{{ $cxOccupancy }}% {{ __('occupancy') }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Vacant') }}</span>
                                <span class="cx-stat__value">{{ $cxVacant }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Average rent') }}</span>
                                <span class="cx-stat__value">{{ currencyPrice($property->avg_general_rent ?? 0) }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Deposits held') }}</span>
                                <span class="cx-stat__value">{{ currencyPrice($property->total_security_deposit ?? 0) }}</span>
                            </div>
                        </section>

                        <div class="cx-prop-grid">
                            <!-- Main column -->
                            <div class="cx-prop-main">
                                @if ($property->has_thumbnail)
                                    <figure class="cx-prop-cover">
                                        <img src="{{ $property->thumbnail_image }}" alt="{{ $property->name }}">
                                    </figure>
                                @endif

                                @if (trim((string) $property->description) !== '')
                                    <section class="cx-panel">
                                        <h3 class="cx-panel__title">{{ __('About this property') }}</h3>
                                        <p class="cx-prop-desc">{{ $property->description }}</p>
                                    </section>
                                @endif

                                <!-- Units -->
                                <section class="cx-panel">
                                    <div class="cx-panel__head">
                                        <h3 class="cx-panel__title">{{ __('Units') }}
                                            <span class="cx-count">{{ $cxUnitsTotal }}</span></h3>
                                        <a href="{{ route('owner.property.edit', $property->id) }}" class="cx-link">
                                            <span class="iconify" data-icon="solar:add-circle-linear"></span>{{ __('Add or edit units') }}
                                        </a>
                                    </div>

                                    @if ($cxUnitsTotal)
                                        <div class="cx-units">
                                            @foreach ($units as $unit)
                                                @php($cxTaken = !empty($unit->first_name))
                                                <article class="cx-unit">
                                                    <div class="cx-unit__top">
                                                        @if ($unit->file_name)
                                                            <img class="cx-unit__img" alt=""
                                                                src="{{ assetUrl($unit->folder_name . '/' . $unit->file_name) }}">
                                                        @else
                                                            <span class="cx-unit__img cx-unit__img--empty">
                                                                <span class="iconify" data-icon="solar:home-2-bold-duotone"></span>
                                                            </span>
                                                        @endif
                                                        <div class="min-w-0">
                                                            <h4 class="cx-unit__name"><a class="cx-unit__link" href="{{ route('owner.property.unit.show', $unit->id) }}">{{ $unit->unit_name }}</a></h4>
                                                            @if ($cxTaken)
                                                                <span class="cx-chip cx-chip--red">{{ __('Occupied') }}</span>
                                                            @else
                                                                <span class="cx-chip cx-chip--green">{{ __('Vacant') }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <ul class="cx-unit__facts">
                                                        <li title="{{ __('Bedroom') }}"><span class="iconify" data-icon="solar:bed-linear"></span>{{ $unit->bedroom ?: 0 }}</li>
                                                        <li title="{{ __('Baths') }}"><span class="iconify" data-icon="solar:bath-linear"></span>{{ $unit->bath ?: 0 }}</li>
                                                        <li title="{{ __('Kitchen') }}"><span class="iconify" data-icon="solar:chef-hat-linear"></span>{{ $unit->kitchen ?: 0 }}</li>
                                                        @if ($unit->square_feet)
                                                            <li title="{{ __('Square Feet') }}"><span class="iconify" data-icon="solar:ruler-angular-linear"></span>{{ $unit->square_feet }}</li>
                                                        @endif
                                                    </ul>
                                                    @if ($cxTaken)
                                                        <p class="cx-unit__tenant">
                                                            <span class="iconify" data-icon="solar:user-rounded-linear"></span>
                                                            {{ $unit->first_name }} {{ $unit->last_name }}
                                                        </p>
                                                    @endif
                                                    @if ($unit->amenities || $unit->parking || $unit->condition)
                                                        <dl class="cx-unit__more">
                                                            @if ($unit->amenities)<div><dt>{{ __('Amenities') }}</dt><dd>{{ $unit->amenities }}</dd></div>@endif
                                                            @if ($unit->parking)<div><dt>{{ __('Parking') }}</dt><dd>{{ $unit->parking }}</dd></div>@endif
                                                            @if ($unit->condition)<div><dt>{{ __('Condition') }}</dt><dd>{{ $unit->condition }}</dd></div>@endif
                                                        </dl>
                                                    @endif
                                                    <span class="cx-unit__go" aria-hidden="true">{{ __('View unit') }}<span class="iconify" data-icon="solar:arrow-right-linear"></span></span>
                                                </article>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="cx-empty">
                                            <span class="iconify" data-icon="solar:home-add-bold-duotone"></span>
                                            <p>{{ __('No units yet. Add units so you can assign tenants and send invoices.') }}</p>
                                            <a href="{{ route('owner.property.edit', $property->id) }}" class="cx-btn cx-btn--primary">{{ __('Add units') }}</a>
                                        </div>
                                    @endif
                                </section>

                                <!-- Gallery -->
                                <section class="cx-panel">
                                    <div class="cx-panel__head">
                                        <h3 class="cx-panel__title">{{ __('Photos') }}
                                            <span class="cx-count">{{ $cxGallery->count() }}</span></h3>
                                        <a href="{{ route('owner.property.edit', $property->id) }}" class="cx-link">
                                            <span class="iconify" data-icon="solar:gallery-add-linear"></span>{{ __('Add photos') }}
                                        </a>
                                    </div>
                                    @if ($cxGallery->count())
                                        <div class="cx-gallery">
                                            @foreach ($cxGallery as $propertyImage)
                                                <a href="{{ $propertyImage->single_image->file_url }}" class="venobox" data-gall="property{{ $property->id }}">
                                                    <img src="{{ $propertyImage->single_image->file_url }}" alt="" loading="lazy">
                                                </a>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="cx-muted mb-0">{{ __('No photos uploaded for this property.') }}</p>
                                    @endif
                                </section>
                            </div>

                            <!-- Side column -->
                            <aside>
                                <div class="cx-prop-side">
                                    @if ($property->map_embed_url)
                                        <section class="cx-panel cx-panel--flush">
                                            <iframe class="cx-detail-map" src="{{ $property->map_embed_url }}"
                                                title="{{ __('Map of :name', ['name' => $property->name]) }}"
                                                loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                                            <div class="cx-panel__foot">
                                                <span class="cx-muted">{{ __('Location') }}</span>
                                                <a href="{{ $property->map_link_url }}" target="_blank" rel="noopener" class="cx-link">
                                                    <span class="iconify" data-icon="solar:map-arrow-square-linear"></span>{{ __('Open in Google Maps') }}
                                                </a>
                                            </div>
                                        </section>
                                    @endif

                                    <section class="cx-panel">
                                        <h3 class="cx-panel__title">{{ __('Details') }}</h3>
                                        <dl class="cx-facts">
                                            <div><dt>{{ __('Maintainer') }}</dt>
                                                <dd>{{ trim($property->first_name . ' ' . $property->last_name) ?: __('Not assigned') }}</dd></div>
                                            <div><dt>{{ __('Late fees') }}</dt>
                                                <dd>{{ currencyPrice($property->total_late_fee ?? 0) }}</dd></div>
                                            @if ($property->property_type == PROPERTY_TYPE_LEASE)
                                                <div><dt>{{ __('Lease amount') }}</dt>
                                                    <dd>{{ currencyPrice($property->lease_amount ?? 0) }}</dd></div>
                                                @if ($property->lease_start_date)
                                                    <div><dt>{{ __('Lease period') }}</dt>
                                                        <dd>{{ $property->lease_start_date }} – {{ $property->lease_end_date }}</dd></div>
                                                @endif
                                            @endif
                                            @if ($property->zip_code)
                                                <div><dt>{{ __('Postal code') }}</dt><dd>{{ $property->zip_code }}</dd></div>
                                            @endif
                                        </dl>
                                    </section>
                                </div>
                            </aside>
                        </div>
                    </div>
                </div>
                <!-- Page Content Wrapper End -->
            </div>
        </div>
        <!-- End Page-content -->
    </div>

@endsection
