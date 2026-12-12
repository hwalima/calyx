@php
    $cxUser = auth()->user();
    $cxRole = [
        USER_ROLE_OWNER => __('Owner'),
        USER_ROLE_TENANT => __('Tenant'),
        USER_ROLE_MAINTAINER => __('Maintainer'),
        USER_ROLE_ADMIN => __('Administrator'),
        USER_ROLE_TEAM_MEMBER => __('Team member'),
    ][$cxUser->role ?? 0] ?? '';
@endphp
@if ($cxUser)
    <div class="cx-side-user">
        <a href="{{ route('profile') }}" class="cx-side-user__who" title="{{ __('Profile') }}">
            @include('common.layouts.avatar', ['user' => $cxUser, 'class' => 'cx-side-user__img'])
            <span class="cx-side-user__meta">
                <strong>{{ $cxUser->name }}</strong>
                <span>{{ $cxRole }}</span>
            </span>
        </a>
        <a href="{{ route('logout') }}" class="cx-side-user__out" title="{{ __('Logout') }}" aria-label="{{ __('Logout') }}">
            <span class="iconify" data-icon="solar:logout-2-bold-duotone"></span>
        </a>
    </div>
@endif
