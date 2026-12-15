<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Light is the default theme for everyone (owner, 2026-11-27; docs/DESIGN.md Color). Until now new accounts followed
 * the OS setting ("system"), so a PC in dark mode showed the dark theme. Accounts still on "system" move to light;
 * anyone who wants dark or the OS setting picks it again under the account menu. A saved "dark" stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users MODIFY theme ENUM('system', 'light', 'dark') NOT NULL DEFAULT 'light'");
        DB::table('users')->where('theme', 'system')->update(['theme' => 'light']);
    }

    public function down(): void
    {
        // Who had "system" before is not known any more, so only the default goes back
        DB::statement("ALTER TABLE users MODIFY theme ENUM('system', 'light', 'dark') NOT NULL DEFAULT 'system'");
    }
};
