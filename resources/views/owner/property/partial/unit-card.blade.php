{{-- One unit in the property wizard. Needs $k (row key), $n (number shown), optional $unit, $tenantName, $photo. --}}
@php
    $unit = $unit ?? null;
    $tenantName = $tenantName ?? null;
    $tenantId = $tenantId ?? null;
    $photo = $photo ?? null;
    $f = fn ($field) => 'multiple[' . $field . '][' . $k . ']';
    $hasMore = $unit && ($unit->amenities || $unit->condition || $unit->description || $photo);
@endphp
<article class="cx-ucard" data-key="{{ $k }}" data-existing="{{ $unit ? 1 : 0 }}">
    <input type="hidden" name="{{ $f('id') }}" value="{{ $unit->id ?? '' }}">
    <header class="cx-ucard__head">
        <span class="cx-ucard__num" aria-hidden="true">{{ $n }}</span>
        <label class="cx-ucard__name">
            <span class="visually-hidden">{{ __('Unit name') }}</span>
            <span class="iconify" data-icon="solar:home-2-linear" aria-hidden="true"></span>
            <input type="text" name="{{ $f('unit_name') }}" value="{{ $unit->unit_name ?? '' }}" class="cx-ucard__name-input"
                placeholder="{{ __('Unit name, e.g. Flat 2A') }}" maxlength="100" required autocomplete="off">
        </label>
        @if ($tenantName)
            <span class="cx-ucard__let">
                @if ($tenantId)
                    <a class="cx-ucard__let-name cx-tenant-link" href="{{ route('owner.tenant.details', [$tenantId, 'tab' => 'profile']) }}" title="{{ __('Open :name\'s profile', ['name' => $tenantName]) }}">
                        <span class="iconify" data-icon="solar:user-rounded-bold"></span><span class="cx-ucard__let-text">{{ $tenantName }}</span>
                    </a>
                    <a class="cx-ucard__let-edit cx-tenant-link" href="{{ route('owner.tenant.edit', $tenantId) }}" title="{{ __('Edit :name\'s details', ['name' => $tenantName]) }}" aria-label="{{ __('Edit :name\'s details', ['name' => $tenantName]) }}">
                        <span class="iconify" data-icon="solar:pen-bold"></span>
                    </a>
                @else
                    <span class="cx-ucard__let-name"><span class="iconify" data-icon="solar:user-rounded-bold"></span><span class="cx-ucard__let-text">{{ $tenantName }}</span></span>
                @endif
            </span>
        @endif
        <button type="button" class="cx-ucard__remove" @if ($tenantName) disabled data-let title="{{ __('This unit has a tenant. Move them out before removing it.') }}" @else title="{{ __('Remove this unit') }}" @endif
            aria-label="{{ __('Remove this unit') }}">
            <span class="iconify" data-icon="solar:trash-bin-minimalistic-linear"></span>
        </button>
    </header>

    <div class="cx-ucard__facts">
        @foreach ([['bedroom', __('Bedrooms'), 'solar:bed-bold-duotone', 'bed'], ['bath', __('Bathrooms'), 'solar:bath-bold-duotone', 'bath'], ['kitchen', __('Kitchens'), 'solar:chef-hat-bold-duotone', 'kitchen']] as [$field, $label, $icon, $hue])
            @php($val = (int) ($unit->{$field} ?? ($field === 'kitchen' ? 1 : 0)))
            <div class="cx-step" data-hue="{{ $hue }}">
                <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="{{ $icon }}"></span></span>{{ $label }}</span>
                <div class="cx-step__ctl">
                    <button type="button" class="cx-step__btn" data-step="-1" aria-label="{{ __('Fewer :what', ['what' => mb_strtolower($label)]) }}">−</button>
                    <input type="number" name="{{ $f($field) }}" value="{{ $val }}" min="0" max="50" inputmode="numeric" aria-label="{{ $label }}">
                    <button type="button" class="cx-step__btn" data-step="1" aria-label="{{ __('More :what', ['what' => mb_strtolower($label)]) }}">+</button>
                </div>
            </div>
        @endforeach
        <label class="cx-ufield" data-hue="size">
            <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="solar:ruler-angular-bold-duotone"></span></span>{{ __('Size') }}</span>
            <span class="cx-ufield__box">
                <input type="number" name="{{ $f('square_feet') }}" value="{{ $unit->square_feet ?? '' }}" min="0" step="any" inputmode="decimal" placeholder="0">
                <span class="cx-ufield__suffix">m²</span>
            </span>
        </label>
        <label class="cx-ufield" data-hue="parking">
            <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="solar:wheel-bold-duotone"></span></span>{{ __('Parking') }}</span>
            <span class="cx-ufield__box">
                <input type="text" name="{{ $f('parking') }}" value="{{ $unit->parking ?? '' }}" maxlength="100" placeholder="{{ __('e.g. 1 bay') }}">
            </span>
        </label>
    </div>

    <details class="cx-ucard__more" @if ($hasMore) open @endif>
        <summary>
            <span class="iconify" data-icon="solar:alt-arrow-right-linear"></span><span class="cx-ucard__more-title">{{ __('More details') }}</span>
            <small>{{ __('Condition, features, photo and notes. Optional.') }}</small>
        </summary>
        <div class="cx-ucard__more-grid">
            <label class="cx-ufield" data-hue="condition">
                <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="solar:shield-check-bold-duotone"></span></span>{{ __('Condition') }}</span>
                <span class="cx-ufield__box">
                    <input type="text" name="{{ $f('condition') }}" value="{{ $unit->condition ?? '' }}" list="cxUnitConditions" maxlength="100" placeholder="{{ __('Pick or type') }}">
                </span>
            </label>
            <label class="cx-ufield cx-ufield--wide" data-hue="features">
                <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="solar:star-bold-duotone"></span></span>{{ __('Features') }}</span>
                <span class="cx-ufield__box">
                    <input type="text" name="{{ $f('amenities') }}" value="{{ $unit->amenities ?? '' }}" maxlength="255"
                        placeholder="{{ __('e.g. Balcony, built-in cupboards, fibre') }}">
                </span>
            </label>
            <div class="cx-ufield cx-uphoto" data-hue="photo">
                <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="solar:camera-bold-duotone"></span></span>{{ __('Photo') }}</span>
                <label class="cx-uphoto__pick">
                    <img class="cx-uphoto__img" src="{{ $photo ?? '' }}" alt="" @if (!$photo) hidden @endif>
                    <span class="cx-uphoto__text">
                        <span class="iconify" data-icon="solar:gallery-add-linear"></span>
                        <span class="cx-uphoto__name">{{ $photo ? __('Change photo') : __('Add a photo') }}</span>
                    </span>
                    <input type="file" name="{{ $f('images') }}" accept="image/*" class="visually-hidden cx-uphoto__input">
                </label>
            </div>
            <label class="cx-ufield cx-ufield--full" data-hue="notes">
                <span class="cx-step__label"><span class="cx-uicon"><span class="iconify" data-icon="solar:notes-bold-duotone"></span></span>{{ __('Notes') }}</span>
                <textarea name="{{ $f('description') }}" rows="2" maxlength="1000" placeholder="{{ __('Anything a tenant or maintainer should know') }}">{{ $unit->description ?? '' }}</textarea>
            </label>
        </div>
    </details>
</article>
