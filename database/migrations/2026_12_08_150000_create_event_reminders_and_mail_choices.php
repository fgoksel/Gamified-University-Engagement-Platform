<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 (U16): reminders before an event and the "check-in is open" alert, each sent once per
 * student (event_reminders), and an e-mail choice per kind of message (users.mail_choices). The
 * reminder e-mail itself follows users.email_reminders; null now means "the default", which the
 * system admin sets with the P6 switch (Task #179).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            // "day" (24 hours before), "hour" (1 hour before) or "checkin" (check-in opened)
            $table->string('kind', 10);
            $table->timestamp('sent_at');

            $table->unique(['event_id', 'student_id', 'kind']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_reminders')->nullable()->default(null)->change();
            $table->json('mail_choices')->nullable()->after('email_reminders');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('mail_choices');
            $table->boolean('email_reminders')->default(true)->change();
        });

        Schema::dropIfExists('event_reminders');
    }
};
