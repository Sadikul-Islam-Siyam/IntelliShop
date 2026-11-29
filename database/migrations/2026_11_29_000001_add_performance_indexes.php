<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexes = [
            ['sales', ['status', 'sale_date', 'branch_id'], 'idx_sales_status_date_branch'],
            ['inventory_transactions', ['product_id', 'branch_id', 'created_at'], 'idx_inv_tx_prod_branch_created'],
            ['sales_anomalies', ['branch_id', 'detected_date'], 'idx_anomalies_branch_date'],
            ['stock_predictions', ['branch_id', 'risk_level', 'predicted_stockout_date'], 'idx_stock_pred_branch_risk_date'],
            ['demand_forecasts', ['branch_id', 'product_id', 'forecast_date'], 'idx_forecasts_branch_prod_date'],
        ];

        foreach ($indexes as [$tableName, $columns, $indexName]) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            try {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            } catch (\Throwable $e) {
                // Index already exists or engine skipped duplicate
            }
        }
    }

    public function down(): void
    {
        $indexes = [
            ['sales', 'idx_sales_status_date_branch'],
            ['inventory_transactions', 'idx_inv_tx_prod_branch_created'],
            ['sales_anomalies', 'idx_anomalies_branch_date'],
            ['stock_predictions', 'idx_stock_pred_branch_risk_date'],
            ['demand_forecasts', 'idx_forecasts_branch_prod_date'],
        ];

        foreach ($indexes as [$tableName, $indexName]) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            try {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            } catch (\Throwable $e) {
                // Ignore if already dropped
            }
        }
    }
};
