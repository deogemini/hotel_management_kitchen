<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedBigInteger('website_visitors_today')->default(0);
            $table->date('website_visitors_today_date')->nullable();
            $table->unsignedBigInteger('website_visitors_this_week')->default(0);
            $table->date('website_visitors_week_start')->nullable();
            $table->unsignedBigInteger('website_visitors_this_month')->default(0);
            $table->date('website_visitors_month_start')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'website_visitors_today',
                'website_visitors_today_date',
                'website_visitors_this_week',
                'website_visitors_week_start',
                'website_visitors_this_month',
                'website_visitors_month_start',
            ]);
        });
    }
};
