<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock items: the spare parts and products a technician can consume. Separate from
 * Finance\Article, which is a per-document line, never a catalogue entry.
 *
 * quantity and reserved_quantity are a read model of the stock_movements ledger, kept in sync
 * by App\Services\Stock\StockService inside a row lock. They are stored as fixed-point decimals
 * to avoid floating-point drift; quantities never go negative unless explicitly allowed.
 *
 * ENGINE SAFETY: provider_id references the legacy `providers` table, which is MyISAM on some
 * production databases. MySQL/MariaDB cannot build a foreign key to a non-InnoDB table (error
 * 1824), so provider_id is a plain indexed column, NOT a foreign key. The relation is still
 * available in the model (StockItem::provider()). stock_category_id references the new InnoDB
 * stock_categories table and keeps its foreign key.
 *
 * This migration is idempotent: a previous failed run may have left a partially-built
 * stock_items table behind (the table is created before the failing statement). It only creates
 * the table when missing, and only adds the provider index when missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_items')) {
            Schema::create('stock_items', function (Blueprint $table): void {


                $table->id();
                $table->uuid('uuid')->unique();

                $table->string('reference')->nullable()->unique();
                $table->string('barcode')->nullable()->index();
                $table->string('name');
                $table->text('description')->nullable();

                $table->foreignId('stock_category_id')->nullable()->index()->constrained('stock_categories')->nullOnDelete();
                // No foreign key: providers is a legacy table (MyISAM on some databases).
                $table->unsignedBigInteger('provider_id')->nullable()->index();

                $table->string('unit', 20)->default('unité');

                $table->decimal('purchase_price', 12, 2)->default(0);
                $table->decimal('selling_price', 12, 2)->default(0);

                $table->decimal('minimum_stock', 12, 2)->default(0);
                $table->decimal('quantity', 12, 2)->default(0);
                $table->decimal('reserved_quantity', 12, 2)->default(0);

                $table->boolean('active')->default(true);

                $table->timestamps();
                $table->softDeletes();

                $table->index(['active', 'quantity']);
            });

            return;
        }

        // Partially-built table from a previous failed run: ensure provider_id is indexed.
        $hasProviderIndex = collect(Schema::getIndexes('stock_items'))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === 'stock_items_provider_id_index');

        if (! $hasProviderIndex) {
            Schema::table('stock_items', function (Blueprint $table): void {
                $table->index('provider_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_items');
    }
};
