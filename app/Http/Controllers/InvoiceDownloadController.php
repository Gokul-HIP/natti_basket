<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceDownloadController extends Controller
{
    public function forCustomer(string $orderCode): StreamedResponse
    {
        $order = Order::query()->where('order_code', $orderCode)->firstOrFail();

        return $this->download($order);
    }

    public function forAdmin(Order $order): StreamedResponse
    {
        return $this->download($order);
    }

    private function download(Order $order): StreamedResponse
    {
        Gate::authorize('view', $order);

        $invoice = $order->invoice;
        if ($invoice === null || $invoice->pdf_path === null || ! Storage::disk('local')->exists($invoice->pdf_path)) {
            abort(404);
        }

        return Storage::disk('local')->download($invoice->pdf_path, $invoice->invoice_number.'.pdf');
    }
}
