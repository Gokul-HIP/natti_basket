<?php

namespace App\Http\Controllers;

use App\Services\RazorpayWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayWebhookService $webhooks): JsonResponse
    {
        $result = $webhooks->handle(
            $request->getContent(),
            (string) $request->header('X-Razorpay-Signature', ''),
            (string) $request->header('X-Razorpay-Event-Id', ''),
        );

        return response()->json([
            'status' => $result['status'],
        ], $result['http_status']);
    }
}
