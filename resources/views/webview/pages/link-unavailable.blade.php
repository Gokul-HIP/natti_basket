@php
    $webviewAsset = static function (string $relativePath): string {
        $fullPath = public_path($relativePath);
        $version = is_file($fullPath) ? (int) filemtime($fullPath) : 1;

        return asset($relativePath).'?v='.$version;
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1a4a2e">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — {{ brand()->name() }}</title>
    <link rel="stylesheet" href="{{ $webviewAsset('webview/css/tokens.css') }}">
    <link rel="stylesheet" href="{{ $webviewAsset('webview/css/base.css') }}">
    <link rel="stylesheet" href="{{ $webviewAsset('webview/css/layout.css') }}">
    <link rel="stylesheet" href="{{ $webviewAsset('webview/css/components.css') }}">
    <link rel="stylesheet" href="{{ $webviewAsset('webview/css/webview.css') }}">
</head>
<body class="page-body page-unavailable">
    <main class="link-unavailable-wrap" data-testid="webview-link-unavailable">
        <div class="link-unavailable-card">
            <p class="eyebrow eyebrow--primary">{{ brand()->name() }}</p>
            <h1>{{ $title }}</h1>
            <p class="muted">{{ $message }}</p>
        </div>
    </main>
</body>
</html>
