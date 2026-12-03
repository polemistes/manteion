<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Automatic read receipts are gone (owner's decision 2026-12-03): "Seen"
     * is only ever a deliberate mark on a message, so the switch goes too.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('share_read_receipts');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('share_read_receipts')->default(false)->after('share_typing');
        });
    }
};
