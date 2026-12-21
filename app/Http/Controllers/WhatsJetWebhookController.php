<?php

namespace App\Http\Controllers;

use App\Services\WhatsappInboundMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsJetWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, WhatsappInboundMessageService $messages): JsonResponse
    {
        $expectedSecret = (string) config('whatsjet.webhook_secret');

        abort_if($expectedSecret === '' || ! hash_equals($expectedSecret, $secret), 404);

        return response()->json([
            'status' => $messages->intake($request->all()),
        ]);
    }
}
