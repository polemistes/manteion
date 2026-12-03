<?php

use App\Notifications\NewFollower;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Friends now get each other's public events without following, and are
     * never listed as followers. Follows (and open requests to follow)
     * between people who are already friends go, with the notifications
     * they brought; accepting a friendship does the same from now on.
     */
    public function up(): void
    {
        $followIds = DB::table('follows')
            ->join('friendships', fn ($join) => $join
                ->where('friendships.status', 'accepted')
                ->where(fn ($pair) => $pair
                    ->where(fn ($query) => $query
                        ->whereColumn('friendships.requester_id', 'follows.follower_id')
                        ->whereColumn('friendships.addressee_id', 'follows.followed_id'))
                    ->orWhere(fn ($query) => $query
                        ->whereColumn('friendships.requester_id', 'follows.followed_id')
                        ->whereColumn('friendships.addressee_id', 'follows.follower_id'))))
            ->pluck('follows.id');

        foreach ($followIds->chunk(500) as $chunk) {
            DB::table('notifications')
                ->where('type', NewFollower::class)
                ->whereIn('data->follow_id', $chunk->all())
                ->delete();

            DB::table('follows')->whereIn('id', $chunk->all())->delete();
        }
    }

    /**
     * Reverse the migrations.
     *
     * The removed follows are not brought back: being friends covers them.
     */
    public function down(): void
    {
        //
    }
};
