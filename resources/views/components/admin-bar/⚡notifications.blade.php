<?php

use App\Facades\Plugin;
use App\Facades\Theme;
use App\Models\DatabaseNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * The notification center of the admin bar, listing the user's notifications of the app and the active packages with their
 * buttons, and marking them read as they are clicked, or all at once.
 */
new class extends Component
{
    /**
     * The number of notifications listed, beyond which only unread ones are, so the badge counts them all.
     */
    protected const LISTED = 20;

    /**
     * The most unread notifications listed, one more than the badge counts before showing `99+`.
     */
    protected const MAX_UNREAD = 100;

    /**
     * The user's unread notifications, then their latest read ones, latest first.
     *
     * @return Collection<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications(): Collection
    {
        $user = Auth::user();
        $unread = $user->unreadNotifications()->limit(self::MAX_UNREAD)->get();
        $read = $user->readNotifications()->limit(max(0, self::LISTED - $unread->count()))->get();

        return $unread->merge($read)->sortByDesc('created_at')->values();
    }

    /**
     * The active plugins and themes, keyed by their owner key, like `plugins/blog`, showing which sent a notification, as only
     * theirs are listed.
     *
     * @return BaseCollection<string, array<string, mixed>>
     */
    #[Computed]
    public function packages(): BaseCollection
    {
        return Plugin::activeOwners()->merge(Theme::activeOwners());
    }

    /**
     * Mark the user's notifications read.
     *
     * @param  list<string>  $ids
     */
    #[Renderless]
    public function markAsRead(array $ids): void
    {
        Auth::user()->unreadNotifications()->whereKey($ids)->update(['read_at' => now()]);
    }

    /**
     * Mark every notification of the user read, listed or not, but those of inactive packages, which the user doesn't see.
     */
    #[Renderless]
    public function markAllAsRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    /**
     * Run the action hook of a button of the user's notification, which then deletes it, as acting on it resolves it. Returns
     * true, so Alpine hides the notification only once the action ran, and not when the request failed.
     */
    #[Renderless]
    public function runAction(string $id, int $button): bool
    {
        // A package's notifications are hidden while it is inactive, and so are their buttons, as its hooks aren't added.
        $notification = Auth::user()->notifications()->findOrFail($id);

        abort_unless($notification->runAction($button), 404);

        return true;
    }
};
?>

{{--
    The list is teleported out of the component and ignored by Livewire, so it is rendered once, and which notifications are
    read or resolved by an action is kept in Alpine, while the methods called don't render. A link button marks the notification
    read before opening its URL, as leaving the page cancels requests, unless it opens in a new tab. The panel is marked as part
    of the admin bar, which the dashboard styles reach on the site.
--}}
<div
    x-data="{
        unread: @js($this->notifications->reject->read()->pluck('id')),
        resolved: [],
        total: @js($this->notifications->count()),
        isUnread(id) {
            return this.unread.includes(id)
        },
        forget(id) {
            this.unread = this.unread.filter((unread) => unread !== id)
        },
        markRead(id) {
            if (! this.isUnread(id)) return
            this.forget(id)
            return this.$wire.markAsRead([id])
        },
        async follow(id, event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return this.markRead(id)
            event.preventDefault()
            let href = event.currentTarget.href
            try {
                await this.markRead(id)
            } finally {
                window.location.href = href
            }
        },
        markAllRead() {
            this.unread = []
            this.$wire.markAllAsRead()
        },
        async runAction(id, button) {
            if (! (await this.$wire.runAction(id, button))) return
            this.forget(id)
            this.resolved.push(id)
        },
    }"
    class="flex"
>
    <x-ui.popover>
        <x-ui.popover-trigger class="flex">
            <button
                type="button"
                :aria-label="
                    unread.length === 0
                        ? @js(__('Notifications, no unread'))
                        : @js(__('Notifications, :count unread')).replace(':count', unread.length)
                "
                :class="open && 'bg-accent text-accent-foreground'"
                class="hover:bg-accent hover:text-accent-foreground relative flex items-center rounded-sm py-1.5 ps-2 pe-3"
            >
                <x-lucide-bell class="size-4" aria-hidden="true" />
                <span
                    x-show="unread.length > 0"
                    x-cloak
                    x-text="unread.length > 99 ? '99+' : unread.length"
                    aria-hidden="true"
                    class="bg-destructive absolute start-5 top-0 inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[0.625rem] leading-none font-semibold text-white tabular-nums"
                ></span>
            </button>
        </x-ui.popover-trigger>
        <x-ui.popover-content
            align="end"
            :label="__('Notifications')"
            data-admin-bar
            class="flex max-h-[28rem] w-80 max-w-[calc(100vw-1rem)] flex-col overflow-hidden p-0 sm:w-96"
        >
            <div class="flex items-center justify-between gap-2 border-b px-4 py-3">
                <h2 class="text-sm font-semibold">{{ __('Notifications') }}</h2>
                <x-ui.button
                    variant="ghost"
                    size="xs"
                    x-on:click="markAllRead()"
                    x-bind:disabled="unread.length === 0"
                    class="text-muted-foreground"
                >
                    <x-lucide-check-check />
                    {{ __('Mark all read') }}
                </x-ui.button>
            </div>

            <x-ui.empty x-show="resolved.length === total" class="p-6 md:p-10">
                <x-ui.empty-header>
                    <x-ui.empty-media variant="icon"><x-lucide-bell-off /></x-ui.empty-media>
                    <x-ui.empty-title>{{ __("You're all caught up") }}</x-ui.empty-title>
                    <x-ui.empty-description>{{ __('No notifications right now.') }}</x-ui.empty-description>
                </x-ui.empty-header>
            </x-ui.empty>

            @if ($this->notifications->isNotEmpty())
                <ul role="list" class="min-h-0 flex-1 divide-y overflow-y-auto">
                    @foreach ($this->notifications as $notification)
                        @php($package = $this->packages->get($notification->owner))
                        @php($buttons = $notification->buttons())
                        <li
                            x-data="{ id: @js($notification->id), busy: false }"
                            x-show="! resolved.includes(id)"
                            x-on:click="markRead(id)"
                            :class="isUnread(id) ? 'bg-muted/60 hover:bg-muted' : 'hover:bg-accent/50'"
                            class="relative flex items-start gap-3 px-4 py-3 ps-5 transition-colors"
                        >
                            <span
                                x-show="isUnread(id)"
                                aria-hidden="true"
                                class="bg-primary absolute inset-y-0 start-0 w-1"
                            ></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-foreground text-sm font-medium">
                                    {{ $notification->data['title'] ?? '' }}
                                </p>
                                @if (filled($notification->data['body'] ?? null))
                                    <p class="text-muted-foreground mt-0.5 text-xs leading-snug">
                                        {{ $notification->data['body'] }}
                                    </p>
                                @endif
                                <p class="text-muted-foreground mt-1 text-[0.6875rem]">
                                    @if ($package)
                                        {{ $package['name'] }} &middot;
                                    @endif
                                    {{ $notification->created_at->diffForHumans() }}
                                </p>
                                @if ($buttons)
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($buttons as $index => $button)
                                            @if ($button['url'])
                                                <x-ui.button
                                                    :href="$button['url']"
                                                    :variant="$button['variant']"
                                                    size="xs"
                                                    x-on:click.stop="follow(id, $event)"
                                                    x-on:auxclick.stop="$event.button === 1 && markRead(id)"
                                                >
                                                    {{ $button['label'] }}
                                                </x-ui.button>
                                            @else
                                                <x-ui.button
                                                    :variant="$button['variant']"
                                                    size="xs"
                                                    x-on:click.stop="busy = true; await runAction(id, {{ $index }}); busy = false"
                                                    x-bind:disabled="busy"
                                                >
                                                    {{ $button['label'] }}
                                                </x-ui.button>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <button
                                type="button"
                                x-show="isUnread(id)"
                                x-on:click.stop="markRead(id)"
                                aria-label="{{ __('Mark as read') }}"
                                class="focus-visible:ring-ring/50 -m-1.5 flex size-5 shrink-0 items-center justify-center rounded-full outline-none focus-visible:ring-[3px]"
                            >
                                <span class="bg-primary size-2 rounded-full"></span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.popover-content>
    </x-ui.popover>
</div>
