<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceVisibility;
use App\Enums\AttendeeSource;
use Database\Factories\EventAttendeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property int|null $invited_by_user_id
 * @property AttendanceStatus $status
 * @property AttendanceVisibility $attendance_visibility
 * @property bool $forward_withheld
 * @property AttendeeSource $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['event_id', 'user_id', 'invited_by_user_id', 'status', 'attendance_visibility', 'forward_withheld', 'source'])]
class EventAttendee extends Model
{
    /** @use HasFactory<EventAttendeeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'attendance_visibility' => AttendanceVisibility::class,
            'forward_withheld' => 'boolean',
            'source' => AttendeeSource::class,
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    /**
     * Whether this attendance may be shown to the viewer at all, given the
     * attendee's visibility choice. The event owner and the attendee
     * themselves are handled by the caller; this is the choice as it
     * applies to everyone else.
     *
     * @param  Collection<int, int>  $viewerFriendIds
     */
    public function isVisibleGiven(Collection $viewerFriendIds): bool
    {
        return match ($this->attendance_visibility) {
            AttendanceVisibility::Everyone => true,
            AttendanceVisibility::Friends => $viewerFriendIds->contains($this->user_id),
            AttendanceVisibility::None => false,
        };
    }

    /**
     * Answers that forward the event to the attendee's friends: any answer
     * given (not "no response") that friends may see, that is, shown to
     * everyone or to friends (the same rule as isVisibleGiven() for a
     * viewer who is the attendee's friend), unless the attendee took the
     * forward back (forward_withheld, see EventForwardController).
     *
     * @param  Builder<EventAttendee>  $query
     * @return Builder<EventAttendee>
     */
    protected function scopeForwarding(Builder $query): Builder
    {
        return $query->whereIn('status', [AttendanceStatus::Attending, AttendanceStatus::Interested, AttendanceStatus::NotAttending])
            ->whereIn('attendance_visibility', [AttendanceVisibility::Everyone, AttendanceVisibility::Friends])
            ->where('forward_withheld', false);
    }

    /** Whether this answer forwards the event (see scopeForwarding). */
    public function forwards(): bool
    {
        return $this->status !== AttendanceStatus::NoResponse
            && $this->attendance_visibility !== AttendanceVisibility::None
            && ! $this->forward_withheld;
    }
}
