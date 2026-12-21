<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self-registration: the plan a hotel asked for, and the super admin's
 * review of the request. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plan', 32)->nullable()->after('status');
            $table->timestamp('approved_at')->nullable()->after('trial_ends_at');
            $table->timestamp('rejected_at')->nullable()->after('approved_at');
            $table->text('review_note')->nullable()->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['plan', 'approved_at', 'rejected_at', 'review_note']);
        });
    }
};
