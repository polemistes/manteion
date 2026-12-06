<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Organizers whose events a user keeps out of both event lists. The
     * organizer is never told.
     */
    public function up(): void
    {
        Schema::create('organizer_mutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organizer_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'organizer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizer_mutes');
    }
};
