<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * website_settings.contact_email was NOT NULL with one hotel's address as the
 * default, so every new hotel's website silently showed that address (and
 * MySQL refused rows without it). Make it optional with no default. Existing
 * values are kept unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_settings', function (Blueprint $table) {
            $table->string('contact_email')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('website_settings')->whereNull('contact_email')->update(['contact_email' => '']);

        Schema::table('website_settings', function (Blueprint $table) {
            $table->string('contact_email')->nullable(false)->default('info@hardrockexecutivelodge.co.tz')->change();
        });
    }
};
