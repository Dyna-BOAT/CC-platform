<div class="nav-item dropdown position-relative" style="padding-left:20px;">
    <a class="nav-link dropdown-toggle d-flex align-items-center btn-outline-dark" 
    href="#" id="notificationsDropdown" 
    style="padding:10px; border-radius: 15px; background-color:#ffd400;"
    data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-bell" style="font-size: 1.3rem;"></i>🔔
        @php
        $notifications = Auth::user()?->unreadNotifications()->take(5)->get() ?? collect();
        @endphp
        @if($notifications->count() > 0)
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
            {{ $notifications->count() }}
            <span class="visually-hidden">nepročitana obaveštenja</span>
        </span>
        @endif
    </a>

    <div class="dropdown-menu dropdown-menu-end shadow-lg" aria-labelledby="notificationsDropdown" style="min-width: 420px; max-height: 600px; overflow-y: auto; padding-left:5px; padding-right:5px;">
        <h6 class="dropdown-header bg-light fw-bold text-center text-primary">
            Obaveštenja (poslednjih 5)
        </h6>

        @forelse($notifications as $notification)
        <a href="#"
            class="list-group-item list-group-item-action {{ $notification->read_at ? 'bg-light' : 'bg-white' }}">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h6 class="mb-1 text-dark fw-semibold">
                        {{ $notification->data['project'] ?? 'Nepoznati projekat' }}
                    </h6>
                    <p class="mb-1 text-muted">
                        {{ $notification->data['grupa_radova'] ?? 'Nova notifikacija' }}
                    </p>
                    <small class="text-secondary">
                        📅 {{ $notification->created_at->diffForHumans() }}
                    </small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    @if(!$notification->read_at)
                    <span class="badge bg-danger rounded-pill">Novo</span>
                    @endif
                </div>
            </div>
        </a>
        @empty
        <div class="dropdown-item text-center text-muted py-3">
            Nema novih obaveštenja
        </div>
        @endforelse

        <div class="dropdown-divider"></div>

        <a href="{{ route('notifications.index') }}" class="dropdown-item text-center text-primary fw-semibold">
            🔍 Vidi sva obaveštenja
        </a>
    </div>
</div>