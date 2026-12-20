<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The parts a repair ticket requests: one row per (ticket, stock item). The row tracks the
 * lifecycle quantities (requested, reserved, consumed, returned) so the ticket view can show,
 * and the service can reconcile, what was asked, held, used and sent back.
 *
 * requested <-> reserved <-> consumed <-> returned transitions are all recorded as
 * stock_movements; this table is the per-ticket roll-up.
 *
 * ENGINE SAFETY: ticket_id (tickets) and added_by (users) reference legacy tables that are
 * MyISAM on some databases, so they are plain indexed columns, not foreign keys. The only foreign
 * key is stock_item_id -> stock_items, both on the same transactional engine. Deleting a ticket is handled by the
 * application (the pivot rows are removed explicitly), since MyISAM cannot cascade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_item_ticket', function (Blueprint $table): void {

            $table->id();

            // No foreign key: tickets is a legacy table (MyISAM on some databases).
            $table->unsignedBigInteger('ticket_id')->index();
            $table->foreignId('stock_item_id')->index()->constrained('stock_items')->restrictOnDelete();

            $table->decimal('requested_quantity', 12, 2)->default(0);
            $table->decimal('reserved_quantity', 12, 2)->default(0);
            $table->decimal('consumed_quantity', 12, 2)->default(0);
            $table->decimal('returned_quantity', 12, 2)->default(0);

            $table->string('note')->nullable();

            // No foreign key: users is a legacy table (MyISAM on some databases).
            $table->unsignedBigInteger('added_by')->nullable()->index();

            $table->timestamps();

            $table->unique(['ticket_id', 'stock_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_item_ticket');
    }
};
