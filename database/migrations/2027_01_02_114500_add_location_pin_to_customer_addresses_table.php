<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            if (! Schema::hasColumn('customer_addresses', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('landmark');
            }
            if (! Schema::hasColumn('customer_addresses', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (! Schema::hasColumn('customer_addresses', 'location_source')) {
                $table->string('location_source', 20)->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('customer_addresses', 'location_set_at')) {
                $table->timestamp('location_set_at')->nullable()->after('location_source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['latitude', 'longitude', 'location_source', 'location_set_at'],
                static fn (string $col): bool => Schema::hasColumn('customer_addresses', $col),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
