@php
    $showIntro = request()->routeIs('storefront.home')
        && brand()->hasLogo()
        && brand()->introEnabled();
    $logoUrl = brand()->logoUrl();
    $brandName = brand()->name();
@endphp

@if ($showIntro && $logoUrl)
    <div id="nf-logo-intro" class="nf-intro nf-intro--hidden" aria-hidden="true">
        <div class="nf-intro__backdrop"></div>
        <div class="nf-intro__stage">
            <img src="{{ $logoUrl }}" alt="" class="nf-intro__layer nf-intro__layer--leaves" />
            <img src="{{ $logoUrl }}" alt="" class="nf-intro__layer nf-intro__layer--body" />
            <img src="{{ $logoUrl }}" alt="" class="nf-intro__layer nf-intro__layer--bottom" />
        </div>
        <button type="button" class="nf-intro__skip">Skip intro</button>
    </div>
    <script type="module" src="{{ storefront_asset('storefront/js/logo-intro.js') }}"></script>
@endif
