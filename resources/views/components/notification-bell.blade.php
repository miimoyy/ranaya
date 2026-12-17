@auth
    @php
        $initialItems = auth()->user()->notifications()->limit(6)->get()->map(fn ($notification): array => [
            'id' => $notification->id,
            'title' => $notification->data['title'] ?? 'Notifikasi',
            'message' => $notification->data['message'] ?? '',
            'read' => $notification->read_at !== null,
            'time' => $notification->created_at?->diffForHumans(),
            'read_url' => route('notifications.read', $notification->id),
        ])->values();
        $initialUnread = auth()->user()->unreadNotifications()->count();
    @endphp

    <div
        x-data="{
            open: false,
            unread: {{ $initialUnread }},
            items: {{ Illuminate\Support\Js::from($initialItems) }},
            async refresh() {
                try {
                    const response = await fetch('{{ route('notifications.recent') }}', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) return;
                    const data = await response.json();
                    this.unread = data.count;
                    this.items = data.items;
                } catch (error) {}
            },
            init() {
                setInterval(() => this.refresh(), 30000);
            }
        }"
        @click.outside="open = false"
        class="relative"
    >
        <button
            type="button"
            @click="open = !open; if (open) refresh()"
            class="relative flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-forest transition-colors hover:border-forest/30"
            aria-label="Notifikasi"
            :aria-expanded="open"
        >
            <x-icon name="bell" class="h-[18px] w-[18px]" />
            <template x-if="unread > 0">
                <span class="pulse-dot absolute -right-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white" x-text="unread > 99 ? '99+' : unread"></span>
            </template>
        </button>

        <div
            x-cloak
            x-show="open"
            x-transition.origin.top.right
            class="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-2xl border border-line bg-white shadow-xl sm:w-96"
        >
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <p class="text-sm font-semibold text-forest">Notifikasi</p>
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="text-xs font-semibold text-muted hover:text-forest">Tandai semua dibaca</button>
                </form>
            </div>

            <div class="max-h-80 overflow-y-auto">
                <template x-if="items.length === 0">
                    <p class="px-4 py-8 text-center text-sm text-muted">Belum ada notifikasi.</p>
                </template>

                <template x-for="item in items" :key="item.id">
                    <a :href="item.read_url" class="flex gap-3 border-b border-line/70 px-4 py-3 transition-colors last:border-0 hover:bg-ivory" :class="!item.read ? 'bg-sage/20' : ''">
                        <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sage text-forest">
                            <x-icon name="bell" class="h-4 w-4" />
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-charcoal" x-text="item.title"></span>
                            <span class="mt-0.5 block text-xs leading-relaxed text-muted" x-text="item.message"></span>
                            <span class="mt-1 block text-[10px] uppercase tracking-wide text-muted" x-text="item.time"></span>
                        </span>
                    </a>
                </template>
            </div>

            <a href="{{ route('notifications.index') }}" class="block border-t border-line px-4 py-3 text-center text-xs font-semibold text-forest hover:bg-ivory">Lihat semua notifikasi</a>
        </div>
    </div>
@endauth
