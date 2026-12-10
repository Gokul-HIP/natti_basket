<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_verifications', function (Blueprint $table): void {
            $table->foreignId('assigned_by')->nullable()->after('is_current')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('assigned_by');
            $table->text('assignment_instructions')->nullable()->after('assigned_at');
            $table->timestamp('submitted_by_agronomist_at')->nullable()->after('assignment_instructions');
            $table->string('agronomist_decision', 32)->nullable()->after('submitted_by_agronomist_at');
            $table->text('agronomist_remarks')->nullable()->after('agronomist_decision');
            $table->foreignId('reviewed_by')->nullable()->after('agronomist_remarks')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('admin_remarks')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('product_verifications', function (Blueprint $table): void {
            $table->dropForeign(['assigned_by']);
            $table->dropForeign(['reviewed_by']);
            $table->dropColumn([
                'assigned_by',
                'assigned_at',
                'assignment_instructions',
                'submitted_by_agronomist_at',
                'agronomist_decision',
                'agronomist_remarks',
                'reviewed_by',
                'reviewed_at',
                'admin_remarks',
            ]);
        });
    }
};
