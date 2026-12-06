<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a person chose for their event lists (User::eventListSettings):
     * the everyone list's place, distance and categories, and whether
     * friends' forwards show in the contacts list. Only explicit choices
     * are stored; the method fills in the defaults.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('event_list_settings')->nullable()->after('notification_settings');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('event_list_settings');
        });
    }
};
