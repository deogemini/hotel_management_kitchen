<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('guest_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('invoices')->whereNull('guest_id')->exists()) {
            throw new RuntimeException('Cannot make invoice guest_id required while company-only invoices exist.');
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('guest_id')->nullable(false)->change();
        });
    }
};
