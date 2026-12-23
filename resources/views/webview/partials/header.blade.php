<header id="site-header" class="site-header{{ ($showSearch ?? false) ? ' site-header--home' : '' }}">
    <div class="wrap site-header__bar">
        <a class="logo" href="{{ route('whatsapp.webview.home') }}">
            <img
                src="{{ asset('webview/images/naati-fresh-logo.png') }}"
                alt="Naati Fresh"
                class="logo__img"
                width="47"
                height="30"
                decoding="async"
            >
        </a>

        @if ($showSearch ?? false)
            <label class="search">
                @include('webview.partials.icon', ['name' => 'search', 'class' => 'icon-4'])
                <input
                    type="search"
                    id="product-search"
                    value="{{ $searchQuery ?? '' }}"
                    placeholder="Search"
                    aria-label="Search products"
                    autocomplete="off"
                    enterkeyhint="search"
                >
            </label>
        @endif

        <div class="header-actions">
            @livewire(\App\Livewire\Webview\HeaderAddress::class, ['opensSheet' => (bool) ($opensAddressSheet ?? false)])
            <a class="icon-link" href="{{ route('whatsapp.webview.wallet') }}" aria-label="My wallet" data-testid="wallet-link">
                @include('webview.partials.icon', ['name' => 'wallet', 'class' => 'icon-5'])
            </a>
            <a class="icon-link" href="{{ route('whatsapp.webview.cart') }}" aria-label="Open basket" data-testid="cart-count" data-count-link="cart">
                @include('webview.partials.icon', ['name' => 'shopping-basket', 'class' => 'icon-5'])
                @if (($cartCount ?? 0) > 0)
                    <span class="icon-count">{{ (int) $cartCount }}</span>
                @endif
            </a>
        </div>
    </div>
</header>
