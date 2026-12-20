<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The terminal "Clôturé" ticket status (App\Constants\Status::CLOSED = 14).
 *
 * Only populated status lookups are touched: fresh installations get the row from StatusSeeder,
 * and the test suite inserts the lookup rows itself from Status::TICKET_STATUS. That keeps the
 * explicit id 14 (the constants contract) available to both paths.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('statuses')->doesntExist()) {
            return;
        }

        if (DB::table('statuses')->where('id', 14)->exists() || DB::table('statuses')->where('slug', 'closed')->exists()) {
            return;
        }

        DB::table('statuses')->insert([
            'id' => 14,
            'uuid' => (string) Str::uuid(),
            'name' => 'Clôturé',
            'slug' => 'closed',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('ticket_status')->where('status_id', 14)->exists()) {
            return;
        }

        DB::table('statuses')->where('id', 14)->where('slug', 'closed')->delete();
    }
};
