<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 (U27, P5): a course challenge, a shared goal for an area ("80% of us at three events by
 * 20 December"). When it is reached everyone in the area is told and wins its badge together:
 * belonging without individual pressure (UX plan, source 5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedTinyInteger('events_required');
            $table->unsignedTinyInteger('share_percent');
            $table->date('ends_on');
            $table->string('badge_name', 60);
            $table->string('badge_icon', 30)->nullable();
            $table->timestamp('achieved_at')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenges');
    }
};
