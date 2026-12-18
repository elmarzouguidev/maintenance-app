<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Composite index for the technician planning board: active tickets are always selected by
 * assigned technician (user_id) and narrowed to the open statuses (status). The legacy tickets
 * table only has single-column indexes, so the planner had to scan every ticket of a technician
 * before filtering on status. The index is idempotent (a manual index with the same name is
 * kept) and additive: no column or existing index is touched.
 */
return new class extends Migration
{
    private const INDEX = 'tickets_user_id_status_index';

    public function up(): void
    {
        if (Schema::hasIndex('tickets', self::INDEX)) {
            return;
        }

        Schema::table('tickets', function (Blueprint $table): void {
            $table->index(['user_id', 'status'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('tickets', self::INDEX)) {
            return;
        }

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
        });
    }
};
