<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL does not index foreign keys by itself. Without these indexes every order looked up its payment
 * and its items with a full table scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->indexes() as [$table, $columns]) {
            if (! Schema::hasIndex($table, $columns)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as [$table, $columns]) {
            if (Schema::hasIndex($table, $columns)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($columns));
            }
        }
    }

    private function indexes(): array
    {
        return [
            // Latest payment of an order (report views, latestOfMany).
            ['payments', ['transaction_id', 'id']],
            ['payment_attempts', ['payment_id']],
            ['transaction_details', ['transaction_id']],
            ['transaction_details', ['product_id']],
            // POS history, cancel page and cash reconciliation.
            ['transactions', ['cashier_id', 'created_on']],
            ['transactions', ['shift_id']],
            ['shifts', ['cashier_id', 'closed_at']],
            ['shifts', ['opened_at']],
            // view_stock sums this column for every product.
            ['stocks', ['product_id', 'quantity_change']],
            // Unread badge.
            ['notifications', ['user_id', 'is_read']],
        ];
    }
};
