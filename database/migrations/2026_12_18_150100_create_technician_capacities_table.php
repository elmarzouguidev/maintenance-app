<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weekly capacity per technician, used by the planning board to weigh workload.
 *
 * A new InnoDB table: user_id references the legacy MyISAM `users` table, so it is a plain
 * indexed column with no foreign key (MySQL cannot build an FK to a MyISAM table). A missing
 * row means the default capacity (App\Support\TicketPlanning::DEFAULT_WEEKLY_MINUTES).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technician_capacities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedInteger('weekly_minutes')->default(2400);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_capacities');
    }
};
