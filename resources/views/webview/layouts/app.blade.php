@php
    $webviewAsset = static function (string $relativePath): string {
        $fullPath = public_path($relativePath);
        $version = is_file($fullPath) ? (int) filemtime($fullPath) : 1;

        return asset($relativePath).'?v='.$version;
    };
    $extraStyles = is_array($styles ?? null) ? $styles : [];
    $allStyles = array_values(array_unique(array_merge(
        ['tokens', 'base', 'layout', 'components'],
        $extraStyles,
        ['webview'],
    )));
    $showChrome = $showChrome ?? true;
    $showSearch = $showSearch ?? false;
    $showFooter = $showFooter ?? false;
    $cartCount = (int) ($cartCount ?? 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1a4a2e">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? brand()->name() }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&amp;family=Inter:wght@400;600&amp;display=swap">
    <link rel="icon" href="{{ $webviewAsset('webview/favicon.ico') }}" type="image/x-icon">
    @foreach ($allStyles as $sheet)
        <link rel="stylesheet" href="{{ $webviewAsset('webview/css/'.$sheet.'.css') }}">
    @endforeach
    @livewireStyles
</head>
<body class="page-body {{ $bodyClass ?? '' }}">
    @if ($showChrome)
        @include('webview.partials.header', [
            'showSearch' => $showSearch,
            'searchQuery' => $searchQuery ?? '',
            'cartCount' => $cartCount,
        ])
    @endif

    {{ $slot }}

    @if ($showChrome && $showFooter)
        @include('webview.partials.footer')
    @endif

    @include('webview.partials.toast')

    @livewireScripts
    <script type="module" src="{{ $webviewAsset('webview/js/layout.js') }}"></script>
    @foreach (is_array($scripts ?? null) ? $scripts : [] as $script)
        <script src="{{ $webviewAsset('webview/js/'.$script.'.js') }}" defer></script>
    @endforeach
</body>
</html>
