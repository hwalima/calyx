<ul class="account-settings-menu list-group">
    <li><a href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'profile']) }}" class="account-settings-menu-item {{ @$navTenantProfileActiveClass }}"><i class="iconify" data-icon="solar:user-circle-bold-duotone"></i>{{ __('Profile Information') }}</a></li>
    <li><a href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'home']) }}" class="account-settings-menu-item {{ @$navTenantHomeActiveClass }}"><i class="iconify" data-icon="solar:home-bold-duotone"></i>{{ __('Home Details') }}</a></li>
    <li><a href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'payment']) }}" class="account-settings-menu-item {{ @$navTenantPaymentActiveClass }}"><i class="iconify" data-icon="solar:card-bold-duotone"></i>{{ __('Payment History') }}</a></li>
    <li><a href="{{ route('owner.tenant.statement', $tenant->id) }}" class="account-settings-menu-item"><i class="iconify" data-icon="solar:document-text-bold-duotone"></i>{{ __('Statement') }}</a></li>
    <li><a href="{{ route('owner.lease-agreement.index', ['tenant' => $tenant->id]) }}#tenant-{{ $tenant->id }}" class="account-settings-menu-item"><i class="iconify" data-icon="solar:document-add-bold-duotone"></i>{{ __('Lease agreement') }}</a></li>
    <li><a href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'document']) }}" class="account-settings-menu-item {{ @$navTenantDocumentActiveClass }}"><i class="iconify" data-icon="solar:document-text-bold-duotone"></i>{{ __('Documents') }}</a></li>
    @if ($tenant->status == TENANT_STATUS_CLOSE)
       <li><a href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'closing-history']) }}" class="account-settings-menu-item {{ @$navTenantClosingHistoryActiveClass }}"><i class="iconify" data-icon="solar:close-circle-linear"></i>{{ __('Closing History') }}</a></li>
    @endif
</ul>
