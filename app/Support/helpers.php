<?php

use App\Services\BrandSettings;

if (! function_exists('brand')) {
    function brand(): BrandSettings
    {
        return app(BrandSettings::class);
    }
}
