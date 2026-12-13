<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freeze the ordered quantity of a purchase-order line at receipt time.
 *
 * The over-receipt limit must not depend on the mutable legacy `articles.quantity` (shared by
 * invoices/estimates/BC and editable by the generic commercial forms on some database engines).
 * Each receipt line now stores the ordered quantity it was validated against, so:
 *   remaining = ordered_quantity (snapshot) − SUM(received)
 * and later edits to `articles.quantity` cannot move the ceiling.
 *
 * Compatibility: nullable, so every existing receipt line keeps ordered_quantity = NULL and its
 * history is untouched. Historical receipt rows are never rewritten by this task. New receipts
 * (via PurchaseReceiptService) always write it. Over-receipt checks fall back to the article
 * quantity only for legacy rows that predate this column (see PurchaseReceiptService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_receipt_lines', function (Blueprint $table): void {
            $table->decimal('ordered_quantity', 12, 2)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('stock_receipt_lines', function (Blueprint $table): void {
            $table->dropColumn('ordered_quantity');
        });
    }
};
