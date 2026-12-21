@component('webview.layouts.app', [
    'title' => $title.' — '.brand()->name(),
    'bodyClass' => 'page-unavailable',
    'styles' => [],
    'showChrome' => false,
    'showFooter' => false,
])
    <main class="link-unavailable-wrap" data-testid="webview-link-unavailable">
        <div class="link-unavailable-card">
            <p class="eyebrow eyebrow--primary">{{ brand()->name() }}</p>
            <h1>{{ $title }}</h1>
            <p class="muted">{{ $message }}</p>
        </div>
    </main>
@endcomponent
