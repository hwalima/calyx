@php
    // Every saved unit is shown (never hidden, so saving can't delete one by accident),
    // plus blank ones up to the number of units given on the first step.
    $units = $propertyUnits->values();
    $blank = max(0, (int) $property->number_of_unit - $units->count());
    if ($units->isEmpty() && $blank === 0) {
        $blank = 1;
    }
    $tenants = \Illuminate\Support\Facades\DB::table('tenants')
        ->join('users', 'users.id', '=', 'tenants.user_id')
        ->where('tenants.property_id', $property->id)->where('tenants.status', TENANT_STATUS_ACTIVE)->whereNull('tenants.deleted_at')
        ->selectRaw("tenants.id, tenants.unit_id, TRIM(CONCAT(COALESCE(users.first_name,''),' ',COALESCE(users.last_name,''))) as name")
        ->get()->keyBy('unit_id');
    $photos = \App\Models\FileManager::where('origin_type', 'App\Models\PropertyUnit')->whereIn('origin_id', $units->pluck('id'))
        ->get()->mapWithKeys(fn ($file) => [$file->origin_id => getFileUrl($file->folder_name, $file->file_name)]);
    $total = $units->count() + $blank;
@endphp
<form class="ajax cx-units-form" action="{{ route('owner.property.unit.store') }}" method="post" data-handler="stepChange" enctype="multipart/form-data" novalidate>
    @csrf
    <input type="hidden" name="property_id" class="d-none property_id" value="{{ $property->id }}">
    <input type="hidden" name="unit_type" id="unit_type" value="{{ PROPERTY_UNIT_TYPE_MULTIPLE }}">
    <div class="form-card add-property-box bg-off-white theme-border radius-4 p-20">
        <div class="cx-units-head">
            <div>
                <h4>{{ __('Units') }} <span class="cx-count" id="cxUnitCount">{{ $total }}</span></h4>
                <p>{{ __('Only the name is needed. Set up one unit, then copy it to the rest if they are the same.') }}</p>
            </div>
            <div class="cx-units-tools">
                <button type="button" class="cx-btn cx-btn--ghost" id="cxUnitsName" title="{{ __('Fill empty names with Unit 1, Unit 2…') }}">
                    <span class="iconify" data-icon="solar:sort-by-alphabet-linear"></span>{{ __('Number empty names') }}
                </button>
                <button type="button" class="cx-btn cx-btn--ghost" id="cxUnitsCopy" title="{{ __('Copy rooms, size and parking from the first unit to all others') }}">
                    <span class="iconify" data-icon="solar:copy-linear"></span>{{ __('Copy first unit to all') }}
                </button>
            </div>
        </div>

        <div class="cx-ulist" id="cxUnits">
            @foreach ($units as $i => $unit)
                @include('owner.property.partial.unit-card', ['k' => $i, 'n' => $i + 1, 'unit' => $unit, 'tenantName' => $tenants[$unit->id]->name ?? null, 'tenantId' => $tenants[$unit->id]->id ?? null, 'photo' => $photos[$unit->id] ?? null])
            @endforeach
            @for ($j = 0; $j < $blank; $j++)
                @include('owner.property.partial.unit-card', ['k' => $units->count() + $j, 'n' => $units->count() + $j + 1, 'unit' => null])
            @endfor
        </div>

        <button type="button" class="cx-units-add" id="cxUnitsAdd">
            <span class="iconify" data-icon="solar:add-circle-linear"></span>{{ __('Add another unit') }}
        </button>

        <template id="cxUnitTpl">
            @include('owner.property.partial.unit-card', ['k' => '__K__', 'n' => '__N__', 'unit' => null])
        </template>
        <datalist id="cxUnitConditions">
            <option value="{{ __('New') }}"><option value="{{ __('Excellent') }}"><option value="{{ __('Good') }}">
            <option value="{{ __('Fair') }}"><option value="{{ __('Needs repairs') }}"><option value="{{ __('Recently renovated') }}">
        </datalist>
    </div>

    <input type="button" name="previous" class="unitBack action-button-previous theme-btn mt-25" value="{{ __('Back') }}">
    <button type="submit" class="action-button theme-btn mt-25">{{ __('Save & Go to Next') }}</button>
</form>
