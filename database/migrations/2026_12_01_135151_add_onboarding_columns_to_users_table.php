<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('onboarding_progress')->nullable()->after('is_active');
            $table->timestamp('onboarding_completed_at')->nullable()->after('onboarding_progress');
            $table->timestamp('onboarding_dismissed_at')->nullable()->after('onboarding_completed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['onboarding_progress', 'onboarding_completed_at', 'onboarding_dismissed_at']);
        });
    }
};
