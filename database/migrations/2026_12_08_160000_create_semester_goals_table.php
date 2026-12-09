<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 (U26): a student's own points goal for a semester, optional and private. Choice and a near
 * goal move people (UX plan, sources 8 and 9); nobody else sees it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('semester_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('points');
            $table->timestamps();

            $table->unique(['user_id', 'semester_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('semester_goals');
    }
};
