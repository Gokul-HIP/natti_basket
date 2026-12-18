<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="support-index" data-support-realtime-channels="{{ $realtimeChannel }}">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('storefront.profile') }}">Account</a> • <span aria-current="page">My Support</span>
                    </nav>
                    <h1 class="display-title">My Support</h1>
                    <p class="lede">Track conversations with our farm support team.</p>
                </div>
                <a href="{{ route('storefront.support.create') }}" class="btn btn-primary" data-testid="support-new">Contact Us</a>
            </div>

            @if (session('status'))
                <p class="notice notice-success" role="status">{{ session('status') }}</p>
            @endif

            <div class="nb-support-filters" role="tablist" aria-label="Ticket status filters">
                @foreach (['all' => 'All', 'open' => 'Open', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $key => $label)
                    <button
                        type="button"
                        role="tab"
                        class="nb-support-filters__chip {{ $statusFilter === $key ? 'is-active' : '' }}"
                        wire:click="setStatusFilter('{{ $key }}')"
                        aria-selected="{{ $statusFilter === $key ? 'true' : 'false' }}"
                        data-testid="support-filter-{{ $key }}"
                    >
                        {{ $label }}
                        <span class="nb-support-filters__count">{{ $statusCounts[$key] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>

            @if ($tickets->isEmpty())
                <section class="nb-support-empty" data-testid="support-empty">
                    <div class="nb-support-empty__icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <h2 class="display-title" style="font-size:1.25rem;margin:0 0 .35rem">No support tickets yet</h2>
                    <p class="muted">When you contact us, your conversations will show up here.</p>
                    <a href="{{ route('storefront.support.create') }}" class="btn btn-primary">Contact Us</a>
                </section>
            @else
                <ul class="nb-support-ticket-list" data-testid="support-list">
                    @foreach ($tickets as $ticket)
                        <li wire:key="ticket-{{ $ticket->id }}">
                            <a href="{{ route('storefront.support.show', $ticket->ticket_code) }}" class="nb-support-ticket-card">
                                <div>
                                    <p class="nb-support-ticket-card__subject">{{ $ticket->subject }}</p>
                                    <div class="nb-support-ticket-card__meta">
                                        <span class="nb-support-ticket-card__code">{{ $ticket->ticket_code }}</span>
                                        <span class="nb-support-chip">{{ $ticket->category->label() }}</span>
                                        <x-support.status-pill :status="$ticket->status" skin="storefront" />
                                        @if (
                                            $ticket->status->value !== 'closed'
                                            && $ticket->last_staff_reply_at !== null
                                            && ($ticket->last_customer_reply_at === null || $ticket->last_staff_reply_at->gt($ticket->last_customer_reply_at))
                                        )
                                            <span class="nb-support-chip" data-testid="support-new-reply">New reply</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="nb-support-ticket-card__aside">
                                    <span title="{{ $ticket->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}">
                                        {{ $ticket->updated_at?->diffForHumans() }}
                                    </span>
                                    <span aria-label="{{ $ticket->messages_count }} messages">{{ $ticket->messages_count }}</span>
                                    @if ($ticket->attachments_count > 0)
                                        <span aria-label="Has attachments">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                        </span>
                                    @endif
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-4">
                    {{ $tickets->links() }}
                </div>
            @endif
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
