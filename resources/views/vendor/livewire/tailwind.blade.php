@php
    $rawPath = method_exists($paginator, 'path') ? (string) parse_url((string) $paginator->path(), PHP_URL_PATH) : '';
    $path = ltrim($rawPath, '/');
    $isAdmin = str_starts_with($path, 'admin') || str_starts_with($path, 'agronomist') || request()->is('admin', 'admin/*', 'agronomist', 'agronomist/*');
@endphp
@include('vendor.pagination.shared', ['paginator' => $paginator, 'skin' => $isAdmin ? 'admin' : 'storefront', 'mode' => 'livewire', 'simple' => false])
