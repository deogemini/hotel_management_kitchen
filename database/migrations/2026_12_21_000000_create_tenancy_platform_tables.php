<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS phase 2, step 1: platform tables for organizations (tenants).
 * Purely additive: no existing data is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('slug', 63)->unique();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('region')->nullable();
            $table->text('address')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('timezone', 64)->default('Africa/Dar_es_Salaam');
            $table->string('currency', 3)->default('TZS');
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('domain')->unique();
            $table->boolean('is_primary')->default(false);
            $table->string('verification_token', 64)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // super_admin | platform_admin | billing_officer | support_officer; null for hotel staff.
            $table->string('platform_role', 32)->nullable()->after('role_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('platform_role');
        });

        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
    }
};
