<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // Safely migrate any legacy failure_reason keys in order_delivery_histories
        DB::table('order_delivery_histories')
            ->where('failure_reason', 'customer_rejected_at_door')
            ->update(['failure_reason' => 'customer_refused']);

        DB::table('order_delivery_histories')
            ->where('failure_reason', 'wrong_address')
            ->update(['failure_reason' => 'address_issue']);

        DB::table('order_delivery_histories')
            ->where('failure_reason', 'partner_unable_to_deliver')
            ->update(['failure_reason' => 'delivery_partner_delay']);

        // Safely migrate legacy policy rows without losing admin-customized rows
        $this->migrateLegacyRow(
            oldKey: 'customer_rejected_at_door',
            newKey: 'customer_refused',
            newLabel: 'Customer Refused',
            defaultPct: 0,
            oldDefaultPct: 0,
            defaultNotes: 'Default non-refundable delivery charge when customer refuses delivery.',
        );

        $this->migrateLegacyRow(
            oldKey: 'wrong_address',
            newKey: 'address_issue',
            newLabel: 'Address Issue',
            defaultPct: 0,
            oldDefaultPct: 100,
            defaultNotes: 'Default non-refundable delivery charge when delivery address has an issue.',
        );

        $this->migrateLegacyRow(
            oldKey: 'partner_unable_to_deliver',
            newKey: 'delivery_partner_delay',
            newLabel: 'Delivery Partner Delay',
            defaultPct: 100,
            oldDefaultPct: 100,
            defaultNotes: 'Default refundable delivery charge for delivery partner delay.',
        );

        // Fix uncustomized customer_unavailable row from old 100% default to 0%
        DB::table('delivery_failure_refund_policies')
            ->where('failure_reason', 'customer_unavailable')
            ->whereNull('updated_by')
            ->where('refund_percentage', 100)
            ->update([
                'refund_percentage' => 0,
                'notes' => 'Default non-refundable delivery charge when customer was unavailable.',
                'updated_at' => $now,
            ]);

        // Ensure all six canonical reasons exist
        DB::table('delivery_failure_refund_policies')->insertOrIgnore([
            [
                'failure_reason' => 'store_damaged',
                'label' => 'Store Damaged',
                'refund_percentage' => 100,
                'is_active' => true,
                'notes' => 'Default refundable delivery charge for store-damaged items.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'delivery_partner_delay',
                'label' => 'Delivery Partner Delay',
                'refund_percentage' => 100,
                'is_active' => true,
                'notes' => 'Default refundable delivery charge for delivery partner delay.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'short_expiry',
                'label' => 'Short Expiry',
                'refund_percentage' => 100,
                'is_active' => true,
                'notes' => 'Default refundable delivery charge for short-expiry items.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'customer_unavailable',
                'label' => 'Customer Unavailable',
                'refund_percentage' => 0,
                'is_active' => true,
                'notes' => 'Default non-refundable delivery charge when customer was unavailable.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'customer_refused',
                'label' => 'Customer Refused',
                'refund_percentage' => 0,
                'is_active' => true,
                'notes' => 'Default non-refundable delivery charge when customer refuses delivery.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'address_issue',
                'label' => 'Address Issue',
                'refund_percentage' => 0,
                'is_active' => true,
                'notes' => 'Default non-refundable delivery charge when delivery address has an issue.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        // Preserve configured policy data on rollback
    }

    private function migrateLegacyRow(
        string $oldKey,
        string $newKey,
        string $newLabel,
        int $defaultPct,
        int $oldDefaultPct,
        string $defaultNotes,
    ): void {
        $oldRow = DB::table('delivery_failure_refund_policies')
            ->where('failure_reason', $oldKey)
            ->first();

        if ($oldRow === null) {
            return;
        }

        $newExists = DB::table('delivery_failure_refund_policies')
            ->where('failure_reason', $newKey)
            ->exists();

        if ($newExists) {
            return;
        }

        $isUncustomized = $oldRow->updated_by === null && (int) $oldRow->refund_percentage === $oldDefaultPct;

        DB::table('delivery_failure_refund_policies')
            ->where('id', $oldRow->id)
            ->update([
                'failure_reason' => $newKey,
                'label' => $newLabel,
                'refund_percentage' => $isUncustomized ? $defaultPct : (int) $oldRow->refund_percentage,
                'notes' => $isUncustomized ? $defaultNotes : $oldRow->notes,
                'updated_at' => now(),
            ]);
    }
};
