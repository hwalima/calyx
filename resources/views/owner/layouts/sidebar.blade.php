<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <!--- Sidemenu -->
        <div id="sidebar-menu">
            <!-- Left Menu Start -->
            <ul class="metismenu list-unstyled" id="side-menu">

                <li>
                    <a href="{{ route('owner.dashboard') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:widget-5-bold-duotone"></span></i>
                        <span>{{ __('Dashboard') }}</span>
                    </a>
                </li>
                @can('Manage Report')
                <li>
                    <a href="{{ route('owner.ai.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:magic-stick-3-bold-duotone"></span></i>
                        <span>{{ __('AI Insights') }}</span>
                        <span class="cx-nav-badge">{{ __('New') }}</span>
                    </a>
                </li>
                @endcan
                @can('Manage Property')
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:buildings-2-bold-duotone"></span></i>
                            <span>{{ __('Properties') }}</span>
                        </a>
                        <ul class="sub-menu {{ @$navPropertyMMShowClass }}" aria-expanded="false">
                            <li class="{{ @$subNavAllPropertyMMActiveClass }}">
                                <a href="{{ route('owner.property.allProperty') }}"
                                    class="{{ @$subNavAllPropertyActiveClass }}">{{ __('All Property') }}</a>
                            </li>
                            <li class="{{ @$subNavAllUnitMMActiveClass }}">
                                <a href="{{ route('owner.property.allUnit') }}"
                                    class="{{ @$subNavAllUnitActiveClass }}">{{ __('All Unit') }}</a>
                            </li>
                            <li class="{{ @$subNavOwnPropertyActiveClass }}">
                                <a href="{{ route('owner.property.ownProperty') }}"
                                    class="{{ @$subNavOwnPropertyActiveClass }}">{{ __('Own Property') }}</a>
                            </li>
                            <li class="{{ @$subNavLeasePropertyActiveClass }}">
                                <a href="{{ route('owner.property.leaseProperty') }}"
                                    class="{{ @$subNavLeasePropertyActiveClass }}">{{ __('Lease Property') }}</a>
                            </li>
                        </ul>
                    </li>
                @endcan
                @can('Manage Tenant')
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:users-group-rounded-bold-duotone"></span></i>
                            <span>{{ __('Tenants') }}</span>
                        </a>
                        <ul class="sub-menu {{ @$navTenantMMShowClass }}" aria-expanded="false">
                            <li class="{{ @$subNavAllTenantMMActiveClass }}">
                                <a href="{{ route('owner.tenant.index', ['type' => 'all']) }}"
                                    class="{{ @$subNavAllTenantActiveClass }}">{{ __('All Tenants') }}</a>
                            </li>
                            <li class="{{ request()->routeIs('owner.leases.*') ? 'mm-active' : '' }}">
                                <a href="{{ route('owner.leases.index') }}" class="{{ request()->routeIs('owner.leases.*') ? 'active' : '' }}">{{ __('Leases') }}</a>
                            </li>
                            <li class="{{ request()->routeIs('owner.lease-agreement.*') ? 'mm-active' : '' }}">
                                <a href="{{ route('owner.lease-agreement.index') }}" class="{{ request()->routeIs('owner.lease-agreement.*') ? 'active' : '' }}">{{ __('Lease agreements') }}</a>
                            </li>
                            <li class="{{ request()->routeIs('owner.notices.*') ? 'mm-active' : '' }}">
                                <a href="{{ route('owner.notices.index') }}" class="{{ request()->routeIs('owner.notices.*') ? 'active' : '' }}">{{ __('Tenant notices') }}</a>
                            </li>
                            <li class="{{ @$subNavTenantHistoryMMActiveClass }}">
                                <a href="{{ route('owner.tenant.index', ['type' => 'history']) }}"
                                    class="{{ @$subNavTenantHistoryActiveClass }}">{{ __('Tenant History') }}</a>
                            </li>
                        </ul>
                    </li>
                @endcan
                @can('Manage Billing')
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:wallet-money-bold-duotone"></span></i>
                            <span>{{ __('Billing Center') }}</span>
                        </a>
                        <ul class="sub-menu" aria-expanded="false">
                            <li class="">
                                <a href="{{ route('owner.invoice.index') }}" class="">{{ __('All Invoices') }}</a>
                            </li>
                            <li class="{{ request()->routeIs('owner.rent-roll.*') ? 'mm-active' : '' }}">
                                <a href="{{ route('owner.rent-roll.index') }}" class="{{ request()->routeIs('owner.rent-roll.*') ? 'active' : '' }}">{{ __('Rent roll') }}</a>
                            </li>
                            <li class="{{ request()->routeIs('owner.arrears.*') ? 'mm-active' : '' }}">
                                <a href="{{ route('owner.arrears.index') }}" class="{{ request()->routeIs('owner.arrears.*') ? 'active' : '' }}">{{ __('Arrears') }}</a>
                            </li>
                            <li class="">
                                <a href="{{ route('owner.invoice.recurring-setting.index') }}"
                                    class="">{{ __('Recurring Setting') }}</a>
                            </li>
                        </ul>
                    </li>
                @endcan
                @can('Manage Expenses')
                    <li>
                        <a href="{{ route('owner.expense.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:card-transfer-bold-duotone"></span></i>
                            <span>{{ __('Expenses') }}</span>
                        </a>
                    </li>
                @endcan
                <li>
                    @php $cxChatUnread = (new \App\Services\ChatService())->totalUnread(); @endphp
                    <a href="{{ route('owner.chats.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:chat-round-dots-bold-duotone"></span></i>
                        <span>{{ __('Chats') }}</span>
                        <span class="cx-nav-badge cx-nav-chat-count" aria-label="{{ __('unread messages') }}" @if (!$cxChatUnread) hidden @endif>{{ $cxChatUnread > 99 ? '99+' : $cxChatUnread }}</span>
                    </a>
                </li>
                @can('Manage Documents')
                    <li>
                        <a href="{{ route('owner.documents.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:documents-bold-duotone"></span></i>
                            <span>{{ __('Documents') }}</span>
                        </a>
                    </li>
                @endcan
                @can('Manage Information')
                    <li>
                        <a href="{{ route('owner.information.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:notebook-bookmark-bold-duotone"></span></i>
                            <span>{{ __('Information') }}</span>
                        </a>
                    </li>
                @endcan
                @if (isAddonInstalled('PROTYLISTING') > 0)
                    @if (getOption('LISTING_STATUS', 0) == ACTIVE)
                        @can('Manage Listing')
                            <li>
                                <a href="javascript: void(0);" class="has-arrow">
                                    <i class="cx-nav-ic"><span class="iconify" data-icon="solar:home-smile-bold-duotone"></span></i>
                                    <span>{{ __('My Listing') }}</span>
                                </a>
                                <ul class="sub-menu" aria-expanded="false">
                                    <li>
                                        <a href="{{ route('owner.listing.create') }}">{{ __('Upload List') }}</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('owner.listing.index') }}">{{ __('All List') }}</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('owner.listing.contact') }}">{{ __('Contact List') }}</a>
                                    </li>
                                </ul>
                            </li>
                        @endcan
                    @endif
                @endif
                @if (auth()->user()->can('Manage Maintains') || auth()->user()->can('Manage Ticket'))
                    @php $cxMtOn = request()->routeIs('owner.maintenance.*') || request()->routeIs('owner.maintainer.*'); @endphp
                    <li class="{{ $cxMtOn ? 'mm-active' : '' }}">
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:wrench-bold-duotone"></span></i>
                            <span>{{ __('Maintenance') }}</span>
                        </a>
                        <ul class="sub-menu" aria-expanded="{{ $cxMtOn ? 'true' : 'false' }}">
                            <li class="{{ request()->routeIs('owner.maintenance.*') ? 'mm-active' : '' }}">
                                <a href="{{ route('owner.maintenance.index') }}" class="{{ request()->routeIs('owner.maintenance.*') ? 'active' : '' }}">{{ __('Requests') }}</a>
                            </li>
                            @can('Manage Maintains')
                                <li><a href="{{ route('owner.maintainer.index') }}">{{ __('Maintenance Persons') }}</a></li>
                            @endcan
                        </ul>
                    </li>
                @endif
                @if (isAddonInstalled('PROTYSAAS') < 1 || ownerCurrentPackage(getOwnerUserId())?->notice_support == ACTIVE)
                    @can('Manage Noticeboard')
                        <li>
                            <a href="{{ route('owner.noticeboard.index') }}">
                                <i class="cx-nav-ic"><span class="iconify" data-icon="solar:bell-bing-bold-duotone"></span></i>
                                <span>{{ __('Notice Board') }}</span>
                            </a>
                        </li>
                    @endcan
                @endif
                @can('Manage Report')
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:chart-2-bold-duotone"></span></i>
                            <span>{{ __('Report') }}</span>
                        </a>
                        <ul class="sub-menu" aria-expanded="false">
                            <li>
                                <a href="{{ route('owner.reports.earning') }}">{{ __('Earning') }}</a>
                            </li>
                            <li>
                                <a
                                    href="{{ route('owner.reports.loss-profit.by.month') }}">{{ __('Profit & Loss') }}</a>
                            </li>
                            <li>
                                <a href="{{ route('owner.reports.expenses') }}">{{ __('Expenses') }}</a>
                            </li>
                            {{-- <li>
                                <a href="{{ route('owner.reports.lease') }}">{{ __('Lease') }}</a>
                            </li> --}}
                            <li>
                                <a href="{{ route('owner.reports.occupancy') }}">{{ __('Occupancy') }}</a>
                            </li>
                            <li>
                                <a href="{{ route('owner.reports.tenant') }}">{{ __('Tenant') }}</a>
                            </li>
                        </ul>
                    </li>
                @endcan
                @can('Manage Settings')
                    <li>
                        <a href="{{ route('owner.setting.gateway.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:settings-bold-duotone"></span></i>
                            <span>{{ __('Settings') }}</span>
                        </a>
                    </li>
                @endcan
                @can('Manage Team')
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:shield-user-bold-duotone"></span></i>
                            <span>{{ __('Manage Staff') }}</span>
                        </a>
                        <ul class="sub-menu" aria-expanded="false">
                            <li>
                                <a href="{{ route('owner.role-permission.role-list') }}">{{ __('Role & Permission') }}</a>
                            </li>
                            <li>
                                <a href="{{ route('owner.team-member.index') }}">{{ __('Staff Users') }}</a>
                            </li>
                        </ul>
                    </li>
                @endcan
                @if (isAddonInstalled('PROTYSMS') > 0)
                    @can('Manage Bulk SMS/Mail')
                        <li>
                            <a href="javascript: void(0);" class="has-arrow">
                                <i class="cx-nav-ic"><span class="iconify" data-icon="solar:letter-bold-duotone"></span></i>
                                <span>{{ __('Bulk Sms/Mail') }}</span>
                            </a>
                            <ul class="sub-menu" aria-expanded="false">
                                <li>
                                    <a href="{{ route('sms-mail.sms') }}">{{ __('Sms') }}</a>
                                </li>
                                <li>
                                    <a href="{{ route('sms-mail.mail') }}">{{ __('Email') }}</a>
                                </li>
                                @if (isAddonInstalled('PROTYSMS') > 2)
                                    <li>
                                        <a href="{{ route('sms-mail.template.index') }}">{{ __('Email Template') }}</a>
                                    </li>
                                @endif
                            </ul>
                        </li>
                    @endcan
                @endif
                @if (isAddonInstalled('PROTYAGREEMENT') > 0)
                    @can('Manage Agreement')
                        <li>
                            <a href="{{ route('owner.agreement.index') }}">
                                <i class="cx-nav-ic"><span class="iconify" data-icon="solar:hand-shake-bold-duotone"></span></i>
                                <span>{{ __('Agreement') }}</span>
                            </a>
                        </li>
                    @endcan
                @endif
                @if (isAddonInstalled('PROTYTENANCY') > 0)
                    @if (env('TENANCY_STATUS') == ACTIVE)
                        @can('Manage Domain Config')
                            <li>
                                <a href="{{ route('owner.domain.index') }}">
                                    <i class="cx-nav-ic"><span class="iconify" data-icon="solar:global-bold-duotone"></span></i>
                                    <span>{{ __('Domain Config') }}</span>
                                </a>
                            </li>
                        @endcan
                    @endif
                @endif
                <li>
                    <a href="javascript: void(0);" class="has-arrow">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:user-circle-bold-duotone"></span></i>
                        <span>{{ __('Profile') }}</span>
                    </a>
                    <ul class="sub-menu {{ @$navProfileMMShowClass }}" aria-expanded="false">
                        <li class="{{ @$subNavProfileMMActiveClass }}"><a class="{{ @$subNavProfileActiveClass }}"
                                href="{{ route('profile') }}">{{ __('My Profile') }}</a></li>
                        <li><a href="{{ route('change-password') }}">{{ __('Change Password') }}</a></li>
                    </ul>
                </li>
                @if (isAddonInstalled('PROTYSAAS') > 1)
                    @can('Manage Subscription')
                        <li>
                            <a href="{{ route('owner.subscription.index') }}">
                                <i class="cx-nav-ic"><span class="iconify" data-icon="solar:card-bold-duotone"></span></i>
                                <span>{{ __('My Subscription') }}</span>
                            </a>
                        </li>
                    @endcan
                @endif
            </ul>
        </div>
        <!-- Sidebar -->
    </div>
    @include('common.layouts.sidebar-user')
</div>
