<?php

use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function notifications()
    {
        return auth()->user()->notifications()->latest()->limit(8)->get();
    }

    #[Computed]
    public function unreadCount(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    public function openNotification(string $id): void
    {
        $notification = auth()->user()->notifications()->whereKey($id)->first();

        if (! $notification) {
            return;
        }

        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        if ($url) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        unset($this->notifications, $this->unreadCount);

        \Flux\Flux::toast(text: 'All notifications marked as read.', variant: 'success');
    }
}; ?>

<div x-data="{ open: false }" @click.outside="open = false" class="relative">
    <button
        type="button"
        @click="open = ! open"
        class="relative flex size-9 items-center justify-center rounded-lg text-neutral-500 transition hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900/20"
        aria-label="Notifications"
    >
        <x-ui.icon name="bell" class="size-[18px]" />

        @if ($this->unreadCount > 0)
            <span class="absolute right-1.5 top-1.5 flex min-w-4 items-center justify-center rounded-full bg-neutral-900 px-1 text-[10px] font-semibold leading-4 text-white">
                {{ $this->unreadCount > 9 ? '9+' : $this->unreadCount }}
            </span>
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="opacity-0 translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-1"
        class="absolute right-0 z-50 mt-2 w-[22rem] overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-lg"
    >
        <div class="flex items-center justify-between border-b border-neutral-200 px-4 py-3">
            <div>
                <p class="text-sm font-semibold text-neutral-900">Notifications</p>
                <p class="text-xs text-neutral-500">{{ $this->unreadCount }} unread</p>
            </div>

            @if ($this->unreadCount > 0)
                <button type="button" wire:click="markAllAsRead" class="text-xs font-medium text-neutral-600 hover:text-neutral-900">
                    Mark all read
                </button>
            @endif
        </div>

        <div class="max-h-[22rem] overflow-y-auto">
            @forelse ($this->notifications as $notification)
                <button
                    type="button"
                    wire:key="notification-{{ $notification->id }}"
                    wire:click="openNotification('{{ $notification->id }}')"
                    class="flex w-full items-start gap-3 border-b border-neutral-100 px-4 py-3 text-left transition last:border-b-0 hover:bg-neutral-50 {{ $notification->read_at ? '' : 'bg-neutral-50/70' }}"
                >
                    <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-neutral-100 text-neutral-600">
                        <x-ui.icon name="{{ ($notification->data['kind'] ?? '') === 'claim_comment' ? 'message-square' : 'file-text' }}" class="size-4" />
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="flex items-start justify-between gap-2">
                            <span class="text-xs font-semibold text-neutral-900">{{ $notification->data['title'] ?? 'Update' }}</span>
                            <span class="shrink-0 text-[10px] text-neutral-400">{{ $notification->created_at->diffForHumans() }}</span>
                        </span>
                        <span class="mt-0.5 block text-xs leading-5 text-neutral-500">{{ $notification->data['message'] ?? '' }}</span>
                        @if (! $notification->read_at)
                            <span class="mt-1.5 inline-flex items-center gap-1 text-[10px] font-medium text-blue-600">
                                <span class="size-1.5 rounded-full bg-blue-500"></span> New
                            </span>
                        @endif
                    </span>
                </button>
            @empty
                <div class="px-4 py-10 text-center">
                    <x-ui.icon name="bell" class="mx-auto size-6 text-neutral-300" />
                    <p class="mt-2 text-sm font-medium text-neutral-700">You're all caught up</p>
                    <p class="mt-0.5 text-xs text-neutral-500">Claim updates will appear here.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
