@props([
    'items' => [],
    'group' => 'ticket',
    'skin' => 'storefront',
    'limit' => 8,
])

@php
    $collection = collect($items)->filter()->values();
    $images = $collection->filter(fn ($item) => str_starts_with((string) ($item->mime ?? ''), 'image/'))->values();
    $pdfs = $collection->reject(fn ($item) => str_starts_with((string) ($item->mime ?? ''), 'image/'))->values();
    $visibleImages = $images->take($limit);
    $overflow = max(0, $images->count() - $limit);

    $formatSize = static function (int $bytes): string {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / (1024 * 1024), 1).' MB';
    };
@endphp

@if ($collection->isNotEmpty())
    <div {{ $attributes->merge(['class' => "nb-support-attachments nb-support-skin-{$skin}"]) }}>
        @if ($visibleImages->isNotEmpty())
            <div class="nb-support-attachments__grid" role="list">
                @foreach ($visibleImages as $attachment)
                    @php
                        $inlineUrl = route('support.attachments.inline', $attachment);
                        $downloadUrl = route('support.attachments.download', $attachment);
                        $sizeLabel = $formatSize((int) $attachment->size_bytes);
                        $isLast = $loop->last && $overflow > 0;
                    @endphp
                    <button
                        type="button"
                        class="nb-support-attachments__thumb"
                        role="listitem"
                        data-lightbox="{{ $group }}"
                        data-full="{{ $inlineUrl }}"
                        data-download="{{ $downloadUrl }}"
                        data-name="{{ $attachment->original_name }}"
                        data-size="{{ $sizeLabel }}"
                        aria-label="View {{ $attachment->original_name }}"
                    >
                        <img
                            src="{{ $inlineUrl }}"
                            alt="{{ $attachment->original_name }}"
                            loading="lazy"
                            decoding="async"
                        />
                        <span class="nb-support-attachments__zoom" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><path d="M11 8v6M8 11h6"/></svg>
                        </span>
                        @if ($isLast)
                            <span class="nb-support-attachments__more">+{{ $overflow }}</span>
                        @endif
                    </button>
                @endforeach
            </div>
        @endif

        @if ($pdfs->isNotEmpty())
            <ul class="nb-support-attachments__files">
                @foreach ($pdfs as $attachment)
                    <li>
                        <a
                            class="nb-support-attachments__file"
                            href="{{ route('support.attachments.download', $attachment) }}"
                            target="_blank"
                            rel="noopener"
                        >
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M10 13h4M10 17h4M10 9h1"/></svg>
                            <span class="nb-support-attachments__file-meta">
                                <span class="nb-support-attachments__file-name">{{ $attachment->original_name }}</span>
                                <span class="nb-support-attachments__file-size">{{ $formatSize((int) $attachment->size_bytes) }}</span>
                            </span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
