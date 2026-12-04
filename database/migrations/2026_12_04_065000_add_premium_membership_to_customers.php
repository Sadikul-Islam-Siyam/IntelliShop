<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'is_premium')) {
                $table->boolean('is_premium')->default(false)->after('segment');
            }
            if (!Schema::hasColumn('customers', 'premium_started_at')) {
                $table->timestamp('premium_started_at')->nullable()->after('is_premium');
            }
            if (!Schema::hasColumn('customers', 'premium_expires_at')) {
                $table->timestamp('premium_expires_at')->nullable()->index()->after('premium_started_at');
            }
        });

        if (!Schema::hasTable('customer_memberships')) {
            Schema::create('customer_memberships', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('plan_code', 40)->default('monthly');
                $table->unsignedInteger('duration_days');
                $table->decimal('fee_paid', 10, 2);
                $table->string('payment_method', 30)->default('cash');
                $table->timestamp('starts_at');
                $table->timestamp('expires_at');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_memberships');

        Schema::table('customers', function (Blueprint $table) {
            $cols = array_filter(
                ['is_premium', 'premium_started_at', 'premium_expires_at'],
                fn (string $col) => Schema::hasColumn('customers', $col)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
