@props([
    'skin' => 'storefront',
    'mode' => 'dropzone',
    'wireProperty' => 'attachments',
    'maxFiles' => \App\Services\SupportTicketMediaService::MAX_FILES_PER_MESSAGE,
    'maxKb' => \App\Services\SupportTicketMediaService::MAX_FILE_SIZE_KB,
    'inputId' => null,
])

@php
    $id = $inputId ?: 'support-uploader-'.str_replace('.', '-', uniqid($wireProperty.'-', true));
    $accept = '.jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf';
    $helper = 'JPEG, PNG, WebP or PDF · up to '.($maxKb / 1024).' MB each · max '.$maxFiles.' files';
@endphp

<div
    {{ $attributes->merge(['class' => "nb-support-uploader nb-support-skin-{$skin}".($mode === 'compact' ? ' nb-support-uploader--compact' : '')]) }}
    data-support-uploader
    data-uploader-mode="{{ $mode }}"
    data-skin="{{ $skin }}"
    data-wire-property="{{ $wireProperty }}"
    data-max-files="{{ $maxFiles }}"
    data-max-kb="{{ $maxKb }}"
    data-accept="{{ $accept }}"
    wire:ignore
>
    @if ($mode === 'compact')
        <input
            id="{{ $id }}"
            type="file"
            class="sr-only"
            data-file-input
            multiple
            accept="{{ $accept }}"
            data-testid="support-attachments"
        />
        <div class="nb-support-strip" data-preview-strip hidden>
            <div class="nb-support-strip__head">
                <span class="nb-support-strip__count" data-count aria-live="polite">0 of {{ $maxFiles }}</span>
                <span class="nb-support-strip__limit-err" data-limit-error role="alert" hidden></span>
            </div>
            <div class="nb-support-strip__list" data-preview-grid role="list" hidden></div>
        </div>
        <div class="nb-support-uploader__live sr-only" data-uploader-live aria-live="polite"></div>
    @else
        <div
            class="nb-support-uploader__drop"
            data-dropzone
            tabindex="0"
            role="button"
            aria-controls="{{ $id }}"
            aria-label="Upload attachments. Drag files here or browse."
        >
            <input
                id="{{ $id }}"
                type="file"
                class="sr-only"
                data-file-input
                multiple
                accept="{{ $accept }}"
                data-testid="support-attachments"
            />
            <div class="nb-support-uploader__icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg>
            </div>
            <p class="nb-support-uploader__title">Drag files here or <span>browse</span></p>
            <p class="nb-support-uploader__help">{{ $helper }}</p>
            <p class="nb-support-uploader__count" data-count aria-live="polite">0 of {{ $maxFiles }} files</p>
        </div>

        <div class="nb-support-uploader__preview" data-preview-grid role="list" hidden></div>
        <div class="nb-support-uploader__live sr-only" data-uploader-live aria-live="polite"></div>
    @endif
</div>
