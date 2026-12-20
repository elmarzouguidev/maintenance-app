<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A receipt line: how much of a purchase-order line was physically received, when, and by whom.
 * It is the audit of partial receipts and the source of the "remaining to receive" figure. The
 * matching stock increase is a separate stock_movements row (type "receipt").
 *
 * ENGINE SAFETY: b_command_id (b_commands), article_id (articles) and user_id (users) reference
 * legacy tables that are MyISAM on some databases, so they are plain indexed columns, not foreign
 * keys. The only foreign key is stock_item_id -> stock_items, both on the same transactional engine. Receipt history is
 * never deleted by the application, so a lost FK cascade is not needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();

            // No foreign keys: these reference legacy tables (MyISAM on some databases).
            $table->unsignedBigInteger('b_command_id')->index();
            $table->unsignedBigInteger('article_id')->nullable()->index();
            $table->foreignId('stock_item_id')->index()->constrained('stock_items')->restrictOnDelete();

            $table->decimal('quantity', 12, 2);

            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamp('received_at');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_receipt_lines');
    }
};
