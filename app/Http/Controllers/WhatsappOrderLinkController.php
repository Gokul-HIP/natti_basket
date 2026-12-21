<?php

namespace App\Http\Controllers;

use App\Services\WhatsappOrderLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * WhatsApp webview entry: a one-time link signs the customer into the limited
 * "webview" guard, which is separate from the main-site "web" guard.
 */
class WhatsappOrderLinkController extends Controller
{
    public const GUARD = 'webview';

    public function redeem(Request $request, string $token, WhatsappOrderLinkService $orderLinks): RedirectResponse|Response
    {
        $result = $orderLinks->redeem($token, $request->session());

        if ($result['status'] !== WhatsappOrderLinkService::REDEEMED) {
            return $orderLinks->unavailableResponse($result['status']);
        }

        $user = $result['link']->customerProfile->user;

        Auth::guard(self::GUARD)->login($user);
        $request->session()->regenerate();
        $request->session()->put(WhatsappOrderLinkService::SESSION_LINK_KEY, $result['link']->id);

        return redirect()->route('whatsapp.webview.home');
    }
}
