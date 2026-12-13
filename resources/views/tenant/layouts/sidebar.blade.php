<div class="vertical-menu">
    <div data-simplebar class="h-100">

        <!--- Sidemenu -->
        <div id="sidebar-menu">
            <!-- Left Menu Start -->
            <ul class="metismenu list-unstyled" id="side-menu">

                <li>
                    <a href="{{ route('tenant.dashboard') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:widget-5-bold-duotone"></span></i>
                        <span>{{ __('Dashboard') }}</span>
                    </a>
                </li>
                <li class="{{ @$navInvoiceMMActiveClass }}">
                    <a href="{{ route('tenant.invoice.index') }}" class="{{ @$navInvoiceActiveClass }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:bill-list-bold-duotone"></span></i>
                        <span>{{ __('Invoice') }}</span>
                    </a>
                </li>
                @if (ownerCurrentPackage(auth()->user()->owner_user_id)?->ticket_support == ACTIVE || isAddonInstalled('PROTYSAAS') < 1)
                    <li class="{{ @$navTicketMMActiveClass }}">
                        <a href="{{ route('tenant.ticket.index') }}" class="{{ @$navTicketActiveClass }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:ticket-bold-duotone"></span></i>
                            <span>{{ __('My Tickets') }}</span>
                        </a>
                    </li>
                @endif
                <li>
                    <a href="{{ route('tenant.information.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:notebook-bookmark-bold-duotone"></span></i>
                        <span>{{ __('Information') }}</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('tenant.maintenance-request.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:wrench-bold-duotone"></span></i>
                        <span>{{ __('Maintenance Request') }}</span>
                    </a>
                </li>
                <li>
                    @php $cxChatUnread = (new \App\Services\ChatService())->totalUnread(); @endphp
                    <a href="{{ route('tenant.chats.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:chat-round-dots-bold-duotone"></span></i>
                        <span>{{ __('Chats') }}</span>
                        <span class="cx-nav-badge cx-nav-chat-count" aria-label="{{ __('unread messages') }}" @if (!$cxChatUnread) hidden @endif>{{ $cxChatUnread > 99 ? '99+' : $cxChatUnread }}</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('tenant.document.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:documents-bold-duotone"></span></i>
                        <span>{{ __('Documents') }}</span>
                    </a>
                </li>
                @if (isAddonInstalled('PROTYAGREEMENT') > 0)
                    <li>
                        <a href="{{ route('tenant.agreement.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:hand-shake-bold-duotone"></span></i>
                            <span>{{ __('Agreement') }}</span>
                        </a>
                    </li>
                @endif
                <li>
                    <a href="javascript: void(0);" class="has-arrow">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:user-circle-bold-duotone"></span></i>
                        <span>{{ __('Profile') }}</span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('profile') }}">{{ __('My Profile') }}</a></li>
                        <li><a href="{{ route('change-password') }}">{{ __('Change Password') }}</a></li>
                    </ul>
                </li>

            </ul>
        </div>
        <!-- Sidebar -->
    </div>
    @include('common.layouts.sidebar-user')
</div>
