<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_website_stats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('website_visitors')->default(1000);
            $table->unsignedBigInteger('website_visitors_today')->default(0);
            $table->date('website_visitors_today_date')->nullable();
            $table->unsignedBigInteger('website_visitors_this_week')->default(0);
            $table->date('website_visitors_week_start')->nullable();
            $table->unsignedBigInteger('website_visitors_this_month')->default(0);
            $table->date('website_visitors_month_start')->nullable();
            $table->timestamps();
        });

        DB::table('platform_website_stats')->insert([
            'id' => 1,
            'website_visitors' => 1000,
            'website_visitors_today' => 0,
            'website_visitors_this_week' => 0,
            'website_visitors_this_month' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_website_stats');
    }
};
