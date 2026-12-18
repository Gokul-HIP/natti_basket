@php
    $linkify = static function (string $text): string {
        $escaped = e($text);

        return preg_replace(
            '~(https?://[^\s<]+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>',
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
@endphp

<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="support-show">
        <div class="nb-chat-shell nb-chat-shell--storefront" data-support-chat-workspace data-support-realtime-channels="{{ $customerChannel }}">
            <header class="nb-chat-head">
                <div class="nb-chat-head__top">
                    <div class="nb-chat-head__title-wrap">
                        <nav class="nb-chat-head__eyebrow" aria-label="Breadcrumb">
                            <a href="{{ route('storefront.profile') }}">Account</a> •
                            <a href="{{ route('storefront.support.index') }}">My Support</a> •
                            <span aria-current="page">{{ $ticket->ticket_code }}</span>
                        </nav>
                        <h1 class="nb-chat-head__title" title="{{ $ticket->subject }}">{{ $ticket->subject }}</h1>
                    </div>

                    <div class="nb-chat-head__pills">
                        <x-support.status-pill :status="$ticket->status" />
                        <x-support.priority-pill :priority="$ticket->priority" />
                        <button
                            type="button"
                            class="nb-chat-head__info-btn"
                            data-sheet-open="customer-ticket-details"
                            aria-label="Details"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                            <span>Details</span>
                        </button>
                    </div>
                </div>

                <div class="nb-chat-head__meta">
                    <span class="nb-support-ticket-card__code">{{ $ticket->ticket_code }}</span>
                    <span class="nb-support-chip">{{ $ticket->category->label() }}</span>
                    @if ($ticket->order)
                        <a href="{{ route('storefront.orders.show', $ticket->order->order_code) }}">{{ $ticket->order->order_code }}</a>
                    @endif
                    <span>Opened {{ $ticket->created_at?->timezone(config('app.timezone'))->format('d M Y') }}</span>
                </div>

                <x-support.session-bar :session="$session" />
            </header>

            <div class="nb-chat-thread-wrap" data-chat-drop-target>
                <div class="nb-chat-drop-overlay" data-chat-drop-overlay hidden>
                    <span>Drop files to attach</span>
                </div>

                <section class="nb-chat-thread" aria-label="Conversation" data-support-thread data-testid="support-thread">
                    @if (session('status'))
                        <div class="nb-chat-system-pill" role="status" data-testid="support-system-notice">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                            <span>{{ session('status') }}</span>
                        </div>
                    @endif

                    @foreach ($grouped as $day => $messages)
                        <p class="nb-chat-day"><span>{{ $day }}</span></p>
                        @foreach ($messages as $message)
                            @php
                                $isCustomer = $message->author_side->value === 'customer';
                                $initials = collect(explode(' ', (string) ($message->author?->name ?? 'S')))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                                    ->implode('');
                            @endphp
                            <article
                                wire:key="msg-{{ $message->id }}"
                                class="nb-support-bubble {{ $isCustomer ? 'nb-support-bubble--customer' : 'nb-support-bubble--staff' }}"
                                data-support-message
                                data-message-id="{{ $message->id }}"
                                data-testid="support-message-{{ $message->id }}"
                                @if ($loop->parent->last && $loop->last) id="support-latest" @endif
                            >
                                <div class="nb-support-bubble__head">
                                    @unless ($isCustomer)
                                        <span class="nb-support-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : 'S' }}</span>
                                        <span>Support team</span>
                                    @else
                                        <span>You</span>
                                    @endunless
                                    <span>· {{ $message->created_at?->timezone(config('app.timezone'))->format('H:i') }}</span>
                                </div>
                                <p class="nb-support-bubble__body">{!! $linkify($message->body) !!}</p>
                                <x-support.attachments
                                    :items="$message->attachments"
                                    :group="'ticket-'.$ticket->id"
                                    skin="storefront"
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

            @if ($canReply)
                <div class="nb-chat-composer-wrap">
                    <form wire:submit="reply" class="nb-chat-composer" data-chat-composer data-testid="support-reply-form">
                        <x-support.uploader skin="storefront" mode="compact" wire-property="attachments" :max-files="$maxFiles" :max-kb="$maxKb" input-id="support-reply-files" />

                        <div class="nb-chat-composer__row">
                            <button
                                type="button"
                                class="nb-chat-composer__attach"
                                data-attach-trigger
                                aria-label="Attach files"
                                title="Attach files (max {{ $maxFiles }}, {{ $maxKb / 1024 }} MB each)"
                                data-testid="support-attach-btn"
                            >
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                            </button>

                            <label class="sr-only" for="support-reply-body">Your reply</label>
                            <textarea
                                id="support-reply-body"
                                wire:model="body"
                                rows="1"
                                maxlength="5000"
                                required
                                class="nb-chat-composer__input"
                                data-chat-textarea
                                data-testid="support-reply-body"
                                placeholder="Write a message…"
                            ></textarea>

                            <button
                                type="submit"
                                class="nb-chat-composer__send"
                                wire:loading.attr="disabled"
                                data-support-submit
                                data-testid="support-reply-submit"
                                aria-label="Send reply"
                            >
                                <span wire:loading.remove wire:target="reply">
                                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                </span>
                                <span wire:loading wire:target="reply" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="animate-spin"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                                </span>
                            </button>
                        </div>

                        @error('body') <span class="field-error">{{ $message }}</span> @enderror
                        @error('attachments') <span class="field-error">{{ $message }}</span> @enderror
                    </form>
                    <p class="nb-chat-composer__hint">Enter to send, Shift+Enter for a new line</p>
                </div>
            @elseif ($ticket->status->allowsCustomerReply())
                <p class="nb-chat-closed-note" data-testid="support-session-expired-note">
                    This chat session has expired. Replies are paused until our support team reopens it.
                </p>
            @else
                <p class="nb-chat-closed-note" data-testid="support-closed-note">This ticket is closed and cannot accept new replies.</p>
            @endif
        </div>

        {{-- Mobile Details Bottom Sheet --}}
        <div class="nb-chat-sheet-backdrop" data-support-sheet="customer-ticket-details" hidden aria-hidden="true">
            <div class="nb-chat-sheet" role="dialog" aria-modal="true" aria-label="Ticket details">
                <div class="nb-chat-sheet__head">
                    <strong>Ticket Details</strong>
                    <button type="button" class="nb-chat-sheet__close" data-sheet-close aria-label="Close">×</button>
                </div>
                <dl class="space-y-2 text-sm">
                    <div>
                        <dt class="text-outline">Ticket</dt>
                        <dd class="font-semibold">{{ $ticket->ticket_code }}</dd>
                    </div>
                    <div>
                        <dt class="text-outline">Category</dt>
                        <dd>{{ $ticket->category->label() }}</dd>
                    </div>
                    @if ($ticket->order)
                        <div>
                            <dt class="text-outline">Order</dt>
                            <dd><a href="{{ route('storefront.orders.show', $ticket->order->order_code) }}">{{ $ticket->order->order_code }}</a></dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-outline">Opened</dt>
                        <dd>{{ $ticket->created_at?->timezone(config('app.timezone'))->format('d M Y') }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </main>
</div>
