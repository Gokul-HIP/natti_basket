<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Issue one invoice for an order after successful delivery. Repeat calls return the existing row.
     */
    public function issueForDeliveredOrder(Order $order): Invoice
    {
        try {
            return $this->issueInsideTransaction($order);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Invoice::query()->where('order_id', $order->id)->first();
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function issueInsideTransaction(Order $order): Invoice
    {
        return DB::transaction(function () use ($order): Invoice {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = Invoice::query()->where('order_id', $locked->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($locked->delivery_status !== OrderDeliveryStatus::Delivered) {
                throw ValidationException::withMessages([
                    'order' => 'An invoice can be issued only after the order is delivered.',
                ]);
            }

            $locked->load(['items', 'customerProfile.user']);
            $invoiceNumber = $this->sequences->nextCode('invoice_number', 'NB-INV-', 5);
            $pdfPath = 'invoices/'.$invoiceNumber.'.pdf';
            Storage::disk('local')->put($pdfPath, $this->pdfStub($invoiceNumber, $locked->order_code));

            $profile = $locked->customerProfile;
            $user = $profile?->user;

            $invoice = Invoice::query()->create([
                'order_id' => $locked->id,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => now('Asia/Kolkata')->toDateString(),
                'status' => InvoiceStatus::Issued,
                'currency' => $locked->currency ?: 'INR',
                'customer_snapshot' => [
                    'customer_profile_id' => $locked->customer_profile_id,
                    'customer_code' => $profile?->customer_code,
                    'name' => $user?->name,
                    'mobile' => $user?->mobile_number,
                    'email' => $user?->email,
                ],
                'billing_address_snapshot' => $locked->delivery_address_snapshot,
                'delivery_address_snapshot' => $locked->delivery_address_snapshot,
                'subtotal_paise' => (int) $locked->subtotal_paise,
                'delivery_charge_paise' => (int) $locked->delivery_charge_paise,
                'discount_paise' => (int) $locked->discount_paise + (int) $locked->admin_adjustment_paise,
                'tax_paise' => 0,
                'total_paise' => (int) $locked->payable_amount_paise,
                'line_items_snapshot' => $locked->items
                    ->map(fn (OrderItem $item): array => $this->lineSnapshot($item))
                    ->values()
                    ->all(),
                'pdf_path' => $pdfPath,
                'generated_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'orders.invoice_issued',
                subject: $invoice,
                targetLabel: $invoice->invoice_number,
                newState: [
                    'order_code' => $locked->order_code,
                    'total_paise' => $invoice->total_paise,
                    'pdf_path' => $invoice->pdf_path,
                ],
            );

            return $invoice;
        }, 5);
    }

    /**
     * @return array<string, mixed>
     */
    private function lineSnapshot(OrderItem $item): array
    {
        return [
            'line_type' => $item->line_type?->value,
            'name' => $item->product_name_snapshot,
            'package_label' => $item->package_label_snapshot,
            'quantity' => (string) $item->quantity,
            'unit_price_paise' => (int) $item->unit_price_paise,
            'deal_unit_price_paise' => $item->deal_unit_price_paise !== null ? (int) $item->deal_unit_price_paise : null,
            'deal_discount_paise' => (int) $item->deal_discount_paise,
            'line_subtotal_paise' => (int) $item->line_subtotal_paise,
            'net_line_paise' => (int) $item->net_line_paise,
            'components' => $item->line_type === OrderItemLineType::WeeklyBasket ? $item->components_snapshot : null,
        ];
    }

    private function pdfStub(string $invoiceNumber, string $orderCode): string
    {
        $text = brand()->name().' invoice '.$invoiceNumber.' for '.$orderCode;

        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
            ."2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 144]/Contents 4 0 R>>endobj\n"
            .'4 0 obj<</Length '.strlen($text).">>stream\n".$text."\nendstream\nendobj\n"
            ."trailer<</Root 1 0 R>>\n%%EOF\n";
    }
}
