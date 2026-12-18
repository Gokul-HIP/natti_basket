@php
    $linkify = static function (string $text): string {
        $escaped = e($text);

        return preg_replace(
            '~(https?://[^\s<]+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer" class="underline text-primary">$1</a>',
            $escaped
        ) ?? $escaped;
    };

    $grouped = $ticket->messages->groupBy(function ($message) {
        $dt = $message->created_at?->timezone(config('app.timezone'));
        if ($dt === null) {
            return 'Earlier';
        }
        if ($dt->isToday()) {
            return 'Today';
        }
        if ($dt->isYesterday()) {
            return 'Yesterday';
        }

        return $dt->format('d M Y');
    });

    $customerProfile = $ticket->customerProfile;
@endphp

<div class="nb-chat-shell nb-chat-shell--admin" data-support-chat-workspace data-support-realtime-channels="{{ $staffChannel }}">
    <header class="nb-chat-head">
        <div class="nb-chat-head__top">
            <div class="nb-chat-head__title-wrap">
                <p class="nb-chat-head__eyebrow">
                    <a href="{{ route('admin.support-tickets.index') }}" wire:navigate>Support Tickets</a> • {{ $ticket->ticket_code }}
                </p>
                <h1 class="nb-chat-head__title" title="{{ $ticket->subject }}">{{ $ticket->subject }}</h1>
            </div>

            <div class="nb-chat-head__pills">
                <x-support.status-pill :status="$ticket->status" skin="admin" />
                <x-support.priority-pill :priority="$ticket->priority" skin="admin" />
                <button
                    type="button"
                    class="nb-chat-head__info-btn"
                    data-sheet-open="admin-ticket-info"
                    data-testid="admin-ticket-info-btn"
                    aria-label="Ticket info"
                >
                    <span class="material-symbols-outlined text-[18px]">info</span>
                    <span>Ticket info</span>
                </button>
                <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.support-tickets.index')" wire:navigate class="hidden sm:inline-flex">
                    Back to tickets
                </x-admin.button>
            </div>
        </div>

        <x-support.session-bar :session="$session" :can-extend="$canExtend" />
    </header>

    <div class="nb-chat-admin-grid">
        <div class="nb-chat-main-col">
            <div class="nb-chat-thread-wrap" data-chat-drop-target>
                <div class="nb-chat-drop-overlay" data-chat-drop-overlay hidden>
                    <span>Drop files to attach</span>
                </div>

                <section class="nb-chat-thread" aria-label="Conversation" data-support-thread data-testid="admin-ticket-thread">
                    @foreach ($grouped as $day => $messages)
                        <p class="nb-chat-day"><span>{{ $day }}</span></p>
                        @foreach ($messages as $message)
                            @php
                                $isStaff = $message->author_side->value === 'staff';
                                $isInternal = (bool) $message->is_internal;
                                $initials = collect(explode(' ', (string) ($message->author?->name ?? 'S')))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                                    ->implode('');
                                $align = $isStaff ? 'ml-auto' : 'mr-auto';
                                $tone = $isInternal
                                    ? 'border-dashed border-warning-border bg-warning-bg/50'
                                    : ($isStaff ? 'bg-success-bg/40 border-success-border/40' : 'bg-surface border-border-subtle');
                            @endphp
                            <article
                                wire:key="admin-msg-{{ $message->id }}"
                                data-support-message
                                data-message-id="{{ $message->id }}"
                                class="max-w-[min(40rem,92%)] rounded-xl border p-3 {{ $align }} {{ $tone }}"
                            >
                                <div class="mb-2 flex items-center gap-2 text-xs text-outline">
                                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-surface-container-low text-[11px] font-bold text-primary">
                                        {{ $initials !== '' ? $initials : 'S' }}
                                    </span>
                                    <span class="font-semibold text-on-surface">{{ $message->author?->name ?? 'Unknown' }}</span>
                                    <span class="rounded-full border border-border-subtle px-2 py-0.5">{{ $message->author_side->label() }}</span>
                                    @if ($isInternal)
                                        <span class="inline-flex items-center gap-1 rounded-full border border-warning-border bg-warning-bg px-2 py-0.5 text-warning-text">
                                            <span class="material-symbols-outlined text-[14px]">lock</span>
                                            Internal note, hidden from customer
                                        </span>
                                    @endif
                                    <span class="ms-auto font-data-mono">{{ $message->created_at?->format('H:i') }}</span>
                                </div>
                                <p class="whitespace-pre-wrap text-sm">{!! $linkify($message->body) !!}</p>
                                <x-support.attachments
                                    :items="$message->attachments"
                                    :group="'admin-ticket-'.$ticket->id"
                                    skin="admin"
                                />
                            </article>
                        @endforeach
                    @endforeach
                </section>

                <button type="button" class="nb-chat-new-btn" data-new-messages-btn hidden aria-label="Scroll to newest messages">
                    <span>New messages</span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
            </div>

            @if ($canRespond)
                <div class="nb-chat-composer-wrap">
                    @if (! $session['can_staff_post'])
                        <p class="nb-chat-closed-note mb-2" data-testid="admin-session-paused-note">
                            Replies to the customer are paused because the chat session {{ $session['state'] === 'ended' ? 'has ended' : 'has expired' }}.
                            @if ($canExtend && $session['state'] !== 'ended')
                                Extend the session to continue; internal notes are still available.
                            @else
                                Internal notes are still available.
                            @endif
                        </p>
                    @endif
                    <form
                        wire:submit="reply"
                        class="nb-chat-composer {{ $internal ? 'is-internal' : '' }}"
                        data-chat-composer
                        data-session-blocked="{{ ! $session['can_staff_post'] && ! $internal ? '1' : '0' }}"
                        data-testid="admin-ticket-reply"
                    >
                        <div class="nb-chat-composer__toolbar">
                            <div class="nb-chat-composer__internal-toggle" title="Only staff can see it">
                                <button
                                    type="button"
                                    role="switch"
                                    wire:click="$toggle('internal')"
                                    aria-checked="{{ $internal ? 'true' : 'false' }}"
                                    aria-label="Internal note — Only staff can see it"
                                    title="Only staff can see it"
                                    class="relative h-6 w-11 rounded-full transition-colors {{ $internal ? 'bg-warning-text' : 'bg-border-strong' }}"
                                    data-testid="admin-reply-internal"
                                >
                                    <span class="absolute top-0.5 {{ $internal ? 'left-5' : 'left-0.5' }} h-5 w-5 rounded-full bg-white shadow transition-all"></span>
                                </button>
                                <span class="inline-flex items-center gap-1 text-xs font-semibold">
                                    <span class="material-symbols-outlined text-[15px]">lock</span>
                                    <span>Internal note</span>
                                </span>
                            </div>

                            @unless ($internal)
                                <div class="nb-chat-composer__status-wrap">
                                    <label for="admin-reply-status-after">Status after reply</label>
                                    <div class="min-w-[165px] flex-1">
                                        <x-admin.select
                                            id="admin-reply-status-after"
                                            wire:model="replyStatus"
                                            :options="$statusOptions"
                                            aria-label="Status after reply"
                                            class="text-xs py-1.5"
                                        />
                                    </div>
                                </div>
                            @endunless
                        </div>

                        <x-support.uploader skin="admin" mode="compact" wire-property="attachments" :max-files="$maxFiles" :max-kb="$maxKb" input-id="admin-reply-files" />

                        <div class="nb-chat-composer__row">
                            <button
                                type="button"
                                class="nb-chat-composer__attach"
                                data-attach-trigger
                                aria-label="Attach files"
                                title="Attach files (max {{ $maxFiles }}, {{ $maxKb / 1024 }} MB each)"
                                data-testid="admin-attach-btn"
                            >
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                            </button>

                            <label class="sr-only" for="admin-reply-body">Message</label>
                            <textarea
                                id="admin-reply-body"
                                wire:model="body"
                                rows="1"
                                maxlength="5000"
                                required
                                class="nb-chat-composer__input"
                                data-chat-textarea
                                data-testid="admin-reply-body"
                                placeholder="{{ $internal ? 'Write a note only staff can see' : 'Write a reply…' }}"
                            ></textarea>

                            <button
                                type="submit"
                                class="nb-chat-composer__send"
                                wire:loading.attr="disabled"
                                data-support-submit
                                data-testid="admin-reply-submit"
                                aria-label="{{ $internal ? 'Add internal note' : 'Send reply' }}"
                            >
                                <span wire:loading.remove wire:target="reply">
                                    @if ($internal)
                                        <span class="material-symbols-outlined text-[20px]">lock</span>
                                    @else
                                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                    @endif
                                </span>
                                <span wire:loading wire:target="reply" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="animate-spin"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                                </span>
                            </button>
                        </div>

                        @error('body') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                        @error('attachments') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                    </form>
                    <p class="nb-chat-composer__hint">Enter to send, Shift+Enter for a new line</p>
                </div>
            @endif
        </div>

        <aside class="nb-chat-side-col" data-testid="admin-ticket-sidebar">
            <section class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3">
                <h2 class="font-display text-lg font-bold">Details</h2>
                <dl class="space-y-2 text-sm">
                    <div>
                        <dt class="text-outline">Customer</dt>
                        <dd class="font-semibold">
                            @if ($customerProfile)
                                <a class="text-primary underline" href="{{ route('admin.customers.show', $customerProfile) }}" wire:navigate>
                                    {{ $customerProfile->user?->name ?? '—' }}
                                </a>
                            @else
                                —
                            @endif
                        </dd>
                        <dd class="text-outline">{{ $customerProfile?->customer_code }}</dd>
                    </div>
                    <div>
                        <dt class="text-outline">Category</dt>
                        <dd>{{ $ticket->category->label() }}</dd>
                    </div>
                    <div>
                        <dt class="text-outline">Priority</dt>
                        <dd><x-support.priority-pill :priority="$ticket->priority" skin="admin" /></dd>
                    </div>
                    @if ($ticket->order)
                        <div>
                            <dt class="text-outline">Order</dt>
                            <dd>
                                <a class="text-primary underline" href="{{ route('admin.orders.show', $ticket->order) }}" wire:navigate>
                                    {{ $ticket->order->order_code }}
                                </a>
                            </dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-outline">Created</dt>
                        <dd class="font-data-mono">{{ $ticket->created_at?->format('d M Y H:i') }}</dd>
                    </div>
                </dl>
            </section>

            @if ($canAssign)
                <form wire:submit="assign" class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3" data-testid="admin-ticket-assign">
                    <h2 class="font-display text-lg font-bold">Assignment</h2>
                    <x-admin.select
                        wire:model="assigneeId"
                        :options="$assigneeOptions"
                        label="Assignee"
                        aria-label="Assignee"
                    />
                    @error('assigned_to') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                    <x-admin.button type="submit" variant="secondary" size="sm">Save assignment</x-admin.button>
                </form>
            @endif

            <form wire:submit="updateStatus" class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3" data-testid="admin-ticket-status">
                <h2 class="font-display text-lg font-bold">Status</h2>
                <x-admin.select
                    wire:model="status"
                    :options="$statusOptions"
                    label="Ticket status"
                    aria-label="Ticket status"
                />
                @error('status') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                <x-admin.button type="submit" variant="secondary" size="sm">Update status</x-admin.button>
            </form>

            <section class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3">
                <h2 class="font-display text-lg font-bold">History</h2>
                <ol class="relative space-y-3 border-s border-border-subtle ps-4">
                    @forelse ($ticket->events as $event)
                        <li wire:key="event-{{ $event->id }}" class="relative">
                            <span class="absolute -start-[1.29rem] top-1.5 h-2.5 w-2.5 rounded-full bg-primary"></span>
                            <p class="text-sm font-semibold">{{ $event->event_type->label() }}</p>
                            <p class="text-xs text-outline">
                                {{ $event->from_value ?? '—' }} → {{ $event->to_value ?? '—' }}
                                · {{ $event->actor?->name ?? 'System' }}
                                · {{ $event->created_at?->format('d M Y H:i') }}
                            </p>
                        </li>
                    @empty
                        <li class="text-outline text-sm">No history yet.</li>
                    @endforelse
                </ol>
            </section>
        </aside>
    </div>

    {{-- Mobile Ticket Info Bottom Sheet --}}
    <div class="nb-chat-sheet-backdrop" data-support-sheet="admin-ticket-info" data-testid="admin-ticket-info-sheet" hidden aria-hidden="true">
        <div class="nb-chat-sheet" role="dialog" aria-modal="true" aria-label="Ticket info">
            <div class="nb-chat-sheet__head">
                <strong>Ticket Info</strong>
                <button type="button" class="nb-chat-sheet__close" data-sheet-close aria-label="Close">×</button>
            </div>

            <section class="bg-card rounded-card border border-card-border p-4 space-y-3">
                <h2 class="font-display text-base font-bold">Details</h2>
                <dl class="space-y-2 text-sm">
                    <div>
                        <dt class="text-outline">Customer</dt>
                        <dd class="font-semibold">{{ $customerProfile?->user?->name ?? '—' }}</dd>
                        <dd class="text-outline">{{ $customerProfile?->customer_code }}</dd>
                    </div>
                    <div>
                        <dt class="text-outline">Category</dt>
                        <dd>{{ $ticket->category->label() }}</dd>
                    </div>
                    <div>
                        <dt class="text-outline">Created</dt>
                        <dd class="font-data-mono">{{ $ticket->created_at?->format('d M Y H:i') }}</dd>
                    </div>
                </dl>
            </section>

            @if ($canAssign)
                <form wire:submit="assign" class="bg-card rounded-card border border-card-border p-4 space-y-3">
                    <h2 class="font-display text-base font-bold">Assignment</h2>
                    <x-admin.select
                        id="mobile-assignee"
                        wire:model="assigneeId"
                        :options="$assigneeOptions"
                        label="Assignee"
                        aria-label="Assignee"
                    />
                    <x-admin.button type="submit" variant="secondary" size="sm">Save assignment</x-admin.button>
                </form>
            @endif

            <form wire:submit="updateStatus" class="bg-card rounded-card border border-card-border p-4 space-y-3">
                <h2 class="font-display text-base font-bold">Status</h2>
                <x-admin.select
                    id="mobile-status"
                    wire:model="status"
                    :options="$statusOptions"
                    label="Ticket status"
                    aria-label="Ticket status"
                />
                <x-admin.button type="submit" variant="secondary" size="sm">Update status</x-admin.button>
            </form>

            <section class="bg-card rounded-card border border-card-border p-4 space-y-3">
                <h2 class="font-display text-base font-bold">History</h2>
                <ol class="relative space-y-3 border-s border-border-subtle ps-4">
                    @forelse ($ticket->events as $event)
                        <li wire:key="mob-event-{{ $event->id }}" class="relative">
                            <span class="absolute -start-[1.29rem] top-1.5 h-2.5 w-2.5 rounded-full bg-primary"></span>
                            <p class="text-sm font-semibold">{{ $event->event_type->label() }}</p>
                            <p class="text-xs text-outline">
                                {{ $event->from_value ?? '—' }} → {{ $event->to_value ?? '—' }}
                                · {{ $event->actor?->name ?? 'System' }}
                                · {{ $event->created_at?->format('d M Y H:i') }}
                            </p>
                        </li>
                    @empty
                        <li class="text-outline text-sm">No history yet.</li>
                    @endforelse
                </ol>
            </section>
        </div>
    </div>
</div>
