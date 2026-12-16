<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index('date', 'transactions_date_idx');
            $table->index(['cash_account_id', 'date'], 'transactions_account_date_idx');
            $table->index('finance_category_id', 'transactions_category_idx');
            $table->index('voided_at', 'transactions_voided_at_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['invoice_id', 'voided_at'], 'payments_invoice_voided_idx');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_date_idx');
            $table->dropIndex('transactions_account_date_idx');
            $table->dropIndex('transactions_category_idx');
            $table->dropIndex('transactions_voided_at_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_invoice_voided_idx');
        });
    }
};
