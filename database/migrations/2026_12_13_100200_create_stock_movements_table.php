<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The append-only stock ledger. Every quantity change of a stock item is one row here; the
 * stock_items.quantity / reserved_quantity columns are derived from these rows.
 *
 * quantity is always stored as a positive magnitude; `direction` says whether the movement adds
 * to or removes from physical stock, and is_reservation marks the reserved-on-hand side. The
 * source is a polymorphic reference (ticket, purchase order, ...) plus a free note.
 *
 * Rows are never updated or deleted by the application; a wrong movement is corrected by writing
 * an opposite one.
 *
 * ENGINE SAFETY: user_id references the legacy `users` table, which is MyISAM on some databases,
 * so it is a plain indexed column, not a foreign key (mysql error 1824 otherwise). The only
 * foreign key here is stock_item_id -> stock_items, both on the same transactional engine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {

            $table->id();
            $table->uuid('uuid')->unique();

            $table->foreignId('stock_item_id')->index()->constrained('stock_items')->restrictOnDelete();

            $table->string('type', 40)->index();
            $table->string('direction', 3); // 'in' | 'out'
            $table->decimal('quantity', 12, 2);
            $table->boolean('is_reservation')->default(false);

            $table->nullableMorphs('source'); // ticket, b_command, ...

            $table->string('note')->nullable();

            // No foreign key: users is a legacy table (MyISAM on some databases).
            $table->unsignedBigInteger('user_id')->nullable()->index();

            $table->timestamp('occurred_at')->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
