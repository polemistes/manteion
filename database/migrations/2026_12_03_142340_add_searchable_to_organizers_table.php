<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the organizer shows up in Contacts' search. On by default, as
     * every organizer could be found before the switch existed.
     */
    public function up(): void
    {
        Schema::table('organizers', function (Blueprint $table) {
            $table->boolean('searchable')->default(true)->after('avatar_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizers', function (Blueprint $table) {
            $table->dropColumn('searchable');
        });
    }
};
