<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The e-mail template editor was never routed and wrote posted content into Blade files (BL-91);
 * it was removed on 2026-12-01 with its model, so its table (empty) goes too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('mail_templates');
    }

    public function down(): void
    {
        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();

            $table->string('name');
            $table->string('slug')->unique();
            $table->longText('content');
            $table->boolean('active')->default(false);

            $table->timestamps();
        });
    }
};
