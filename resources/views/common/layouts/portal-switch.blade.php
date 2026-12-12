@php($cxPortalOrigin = session(\App\Http\Controllers\PortalSwitchController::ORIGIN_KEY))
@if(auth()->user()->role == USER_ROLE_ADMIN && $cxPortalOrigin)
    <form method="POST" action="{{ route('portal.owner') }}" class="d-flex align-items-center">
        @csrf
        <button type="submit" class="cx-portal-switch" title="{{ __('Return to your owner portal') }}">
            <span class="iconify" data-icon="solar:buildings-2-bold-duotone"></span>
            <span class="cx-portal-switch__label">{{ __('Owner portal') }}</span>
        </button>
    </form>
@elseif(auth()->user()->role == USER_ROLE_OWNER && auth()->user()->is_super_admin)
    <form method="POST" action="{{ route('portal.admin') }}" class="d-flex align-items-center">
        @csrf
        <button type="submit" class="cx-portal-switch" title="{{ __('Open the platform admin portal') }}">
            <span class="iconify" data-icon="solar:shield-user-bold-duotone"></span>
            <span class="cx-portal-switch__label">{{ __('Admin portal') }}</span>
        </button>
    </form>
@endif
