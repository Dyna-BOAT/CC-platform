<div class="nav-item dropdown position-relative" style="padding-left:20px;">
    <a class="nav-link dropdown-toggle d-flex align-items-center btn-outline-dark" 
    href="#" id="notificationsDropdown" 
    style="padding:10px; border-radius: 15px; background-color:#ffd400;"
    data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-bell" style="font-size: 1.3rem;"></i>🔔
        @php
        // show all notifications in dropdown (newest first) and display unread count badge
        $notifications = Auth::user()?->notifications()->orderBy('created_at', 'desc')->get() ?? collect();
        $unreadCount = Auth::user()?->unreadNotifications()->count() ?? 0;
        @endphp
        @if($unreadCount > 0)
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
            {{ $unreadCount }}
            <span class="visually-hidden">{{ __('notification.unread') }}</span>
        </span>
        @endif
    </a>

    <div id="notificationsDropdownMenu" class="dropdown-menu dropdown-menu-end shadow-lg anot-notif-menu" aria-labelledby="notificationsDropdown"
     style="max-height: 600px; padding-left:5px; padding-right:5px;">
        <div class="d-flex justify-content-between align-items-center px-3 py-2 bg-light"
            style="position: sticky; top: 0; z-index: 2; border-bottom: 1px solid rgba(0,0,0,0.08);">
            <h6 class="mb-0 fw-bold text-primary">{{ __('ui.notifications') }}</h6>
            <small class="text-muted">{{ __('notification.total') }}: {{ $notifications->count() }} | {{ __('notification.unread_count') }}: {{ $unreadCount }}</small>
        </div>

        <div style="max-height: 520px; overflow-y: auto;">
            @forelse($notifications as $notification)
            @php
                $notifType = $notification->data['type'] ?? '';
                $notifLevel = $notification->data['level']
                    ?? ($notifType === 'dinamika_realizacija_kasnjenje' ? 'danger' : ($notifType === 'dinamika_pomerene_stavke' ? 'info' : null));
                $notifBg = $notifLevel === 'danger'
                    ? 'notif-item-danger'
                    : ($notifLevel === 'info'
                        ? 'notif-item-info'
                        : ($notification->read_at ? 'bg-light' : 'bg-white'));
            @endphp
            <div class="list-group-item list-group-item-action {{ $notifBg }} p-0">
                <div class="d-flex justify-content-between align-items-start" style="border-bottom:1px solid darkgray;">
                    <a href="{{ $notification->data['url'] ?? ($notification->data['href'] ?? '#') }}" class="flex-grow-1 text-decoration-none text-dark p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="mb-1 fw-semibold {{ $notifLevel === 'danger' ? 'text-danger' : 'text-dark' }}">
                                    {{ $notification->data['title'] ?? (!empty($notification->data['list'])
                                        ? __('notification.reminder', ['list' => $notification->data['list']])
                                        : __('notification.new_notification')) }}
                                </h6>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <p class="mb-0 text-muted small">
                                        {{ $notification->data['message'] ?? ($notification->data['opis'] ?? '') }}
                                    </p>
                                    @if(!empty($notification->data['action_label']))
                                    <span class="btn btn-sm btn-outline-primary mt-2">
                                        {{ $notification->data['action_label'] }}
                                    </span>
                                    @endif
                                    @if(array_key_exists('iz_importa', $notification->data))
                                        @if(!empty($notification->data['iz_importa']))
                                        <span class="badge bg-primary" title="{{ __('notification.created_from_import') }}"><i class="bi bi-file-earmark-excel"></i> {{ __('notification.import') }}</span>
                                        @else
                                        <span class="badge bg-secondary" title="{{ __('notification.created_manually') }}"><i class="bi bi-pencil"></i> {{ __('notification.changes') }}</span>
                                        @endif
                                    @endif
                                </div>
                                @if(!empty($notification->data['izmene']) && count($notification->data['izmene']) > 0)
                                <div class="mt-2">
                                    <small class="{{ $notifLevel === 'danger' ? 'text-danger' : 'text-primary' }} d-block mb-2"><strong>📋 {{ __('notification.changes') }} ({{ $notification->data['izmene_count'] ?? count($notification->data['izmene']) }}):</strong></small>
                                    @php
                                        $izmenaLimit = ($notification->data['type'] ?? '') === 'dinamika_pomerene_stavke' ? 12 : 3;
                                    @endphp
                                    @if(count($notification->data['izmene']) > 1)
                                    <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                                        <table class="table table-sm table-bordered small mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 40%;">{{ __('notification.item') }}</th>
                                                    <th>{{ __('notification.change') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach(array_slice($notification->data['izmene'], 0, $izmenaLimit) as $izmena)
                                                <tr>
                                                    <td class="fw-semibold">{{ $izmena['opis'] ?? '' }}</td>
                                                    <td class="text-muted">{{ $izmena['izmena'] ?? '' }}</td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if(count($notification->data['izmene']) > $izmenaLimit)
                                    <small class="text-muted fst-italic d-block mt-1 text-center">{{ __('notification.more_changes', ['count' => count($notification->data['izmene']) - $izmenaLimit]) }}</small>
                                    @endif
                                    @else
                                    <div class="alert alert-light small mb-0 p-2">
                                        <strong>{{ $notification->data['izmene'][0]['opis'] ?? '' }}</strong><br>
                                        <span class="text-muted">{{ $notification->data['izmene'][0]['izmena'] ?? '' }}</span>
                                    </div>
                                    @endif
                                </div>
                                @endif
                                <small class="text-secondary mt-2 d-block">
                                    📅 {{ $notification->created_at->diffForHumans() }}
                                </small>
                            </div>
                        </div>
                    </a>

                    <div class="d-flex flex-column align-items-center gap-2 p-2">
                        @if(!$notification->read_at)
                        <span class="badge bg-danger rounded-pill">{{ __('notification.new') }}</span>
                        <form method="POST" action="{{ route('notifications.markAsRead', $notification->id) }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-warning" title="{{ __('notification.mark_read') }}" data-bs-toggle="tooltip">
                                <i class="bi bi-check2"></i>
                            </button>
                        </form>
                        @else
                        <form method="POST" action="{{ route('notifications.markAsUnread', $notification->id) }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-dark" title="{{ __('notification.mark_unread') }}" data-bs-toggle="tooltip">
                                <i class="bi bi-envelope"></i>
                            </button>
                        </form>
                        @endif
                    </div>
                    <hr>
                </div>
            </div>
            @empty
            <div class="dropdown-item text-center text-muted py-3">
                {{ __('notification.none') }}
            </div>
            @endforelse
        </div>

        <div class="dropdown-divider m-0"></div>

        <div style="position: sticky; bottom: 0; z-index: 2; background: white; padding: 8px 0; border-top: 1px solid rgba(0,0,0,0.08);">
            <a href="{{ route('notifications.index') }}" class="dropdown-item text-center text-primary fw-semibold">
                🔍 {{ __('notification.view_all') }}
            </a>
        </div>
    </div>
</div>
    <script>
    // document.addEventListener('DOMContentLoaded', function(){
    //     const menu = document.getElementById('notificationsDropdownMenu');
    //     if (!menu) return;

    //     function alignMenuToContainer(){
    //         const container = document.querySelector('.container') || document.querySelector('.container-fluid');
    //         if (!container) return;
    //         const cRect = container.getBoundingClientRect();
    //         // set width to container width
    //         menu.style.width = 1000 + 'px';
    //         // align right edge of menu to right edge of container
    //         const rightOffset = window.innerWidth - (cRect.left + cRect.width);
    //         menu.style.right = rightOffset + 'px';
    //         // ensure left auto so right takes effect
    //         menu.style.left = 'auto';
    //         // make menu positioned fixed so it aligns to viewport
    //         menu.style.position = 'fixed';
    //         // keep same max-height
    //         menu.style.maxHeight = '600px';
    //         menu.style.overflowY = 'auto';
    //     }

    //     // Align on load and resize
    //     alignMenuToContainer();
    //     window.addEventListener('resize', function(){ alignMenuToContainer(); });
    //     // Also align when dropdown is shown (in case of DOM changes)
    //     const toggle = document.getElementById('notificationsDropdown');
    //     if (toggle) {
    //         toggle.addEventListener('shown.bs.dropdown', alignMenuToContainer);
    //     }
    // });
    </script>
<style>
    /* Desktop: širok meni; mobilni: ne širi celu stranicu */
    #notificationsDropdownMenu.anot-notif-menu {
        min-width: min(750px, calc(100vw - 1rem));
        width: min(750px, calc(100vw - 1rem));
        max-width: calc(100vw - 1rem);
    }
    .notif-item-danger {
        background-color: #f8d7da !important;
        border-left: 4px solid #dc3545;
    }
    .notif-item-info {
        background-color: #d6ebff !important;
        border-left: 4px solid #0d6efd;
    }
    @media (max-width: 991.98px) {
        #notificationsDropdownMenu.anot-notif-menu {
            min-width: calc(100vw - 1rem);
            width: calc(100vw - 1rem);
            max-width: calc(100vw - 1rem);
        }
    }
</style>