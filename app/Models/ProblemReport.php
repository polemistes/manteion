<?php

namespace App\Models;

use Database\Factories\ProblemReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something a tester says went wrong, for staff to read on the moderation
 * page. Not about anyone's content (that is a Report).
 *
 * @property int $id
 * @property int $user_id
 * @property string $body
 * @property string|null $page_url
 * @property string|null $device
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'body', 'page_url', 'device', 'resolved_by', 'resolved_at'])]
class ProblemReport extends Model
{
    /** @use HasFactory<ProblemReportFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<ProblemReport>  $query
     * @return Builder<ProblemReport>
     */
    protected function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }
}
