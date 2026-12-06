<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An answer friends may see forwards the event to them; this is the
     * person saying "but do not forward it" (the Forwarded button, pressed
     * off), while the answer itself stays as it is.
     */
    public function up(): void
    {
        Schema::table('event_attendees', function (Blueprint $table) {
            $table->boolean('forward_withheld')->default(false)->after('attendance_visibility');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('event_attendees', function (Blueprint $table) {
            $table->dropColumn('forward_withheld');
        });
    }
};
