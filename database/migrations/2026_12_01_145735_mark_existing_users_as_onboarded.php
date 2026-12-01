<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Accounts that existed before the onboarding tour shipped skip it: they
 * already know the system. Only accounts created from now on (e.g. invited
 * through the Users page) start the tour. Users who already finished or
 * dismissed it are left as they are.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('onboarding_completed_at')
            ->whereNull('onboarding_dismissed_at')
            ->update(['onboarding_completed_at' => now()]);
    }

    /**
     * Reverse the migrations.
     *
     * A no-op: the marked users can't be told apart from users who really
     * finished the tour, so nothing is undone.
     */
    public function down(): void
    {
        //
    }
};
