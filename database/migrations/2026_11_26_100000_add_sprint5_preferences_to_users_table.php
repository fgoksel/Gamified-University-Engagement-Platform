<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 (UX plan U10, U16, U21, U23): what a person chooses for themselves.
 *
 * - appearance may also be "system", which follows the device's light or dark setting (U21), so
 *   the enum of light and dark becomes a short string; the default stays "light".
 * - locale: the language the person picked (U10), or null for the app's default.
 * - email_reminders: whether event reminders also go out by e-mail (U16); the in-app notification
 *   is always written.
 * - onboarding_dismissed_at: when the person closed the first-steps checklist on Home (U23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('appearance', 10)->default('light')->change();
            $table->string('locale', 8)->nullable()->after('appearance');
            $table->boolean('email_reminders')->default(true)->after('locale');
            $table->timestamp('onboarding_dismissed_at')->nullable()->after('email_reminders');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locale', 'email_reminders', 'onboarding_dismissed_at']);
        });
    }
};
