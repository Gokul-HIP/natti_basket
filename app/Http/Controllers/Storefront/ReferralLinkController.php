<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The share link /r/{code}: remember the code (session + 30-day cookie) and send the visitor on. An unknown or
 * malformed code is ignored without an error, so a typo never shows a broken page.
 */
class ReferralLinkController extends Controller
{
    public function __invoke(Request $request, string $code, ReferralService $referrals): RedirectResponse
    {
        $referrals->rememberCode($request, $code);

        return Auth::check()
            ? redirect()->route('storefront.home')
            : redirect()->route('storefront.register');
    }
}
