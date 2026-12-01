<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BL-63: spatie/laravel-settings 3 saves with an upsert on (group, name) that does not write
 * `locked`, so every save failed ("Field 'locked' doesn't have a default value"), and without a
 * unique (group, name) index the upsert would insert a new row instead of updating. The table
 * gets the package's own definition for both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->boolean('locked')->default(false)->change();
            $table->unique(['group', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->dropUnique(['group', 'name']);
            $table->boolean('locked')->change();
        });
    }
};
