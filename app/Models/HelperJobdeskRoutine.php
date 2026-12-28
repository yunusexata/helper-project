<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Muhammadyunus1072\TrackHistory\HasTrackHistory;

/**
 * @property int $id
 * @property int $helper_jobdesk_routine_group_id
 * @property int $employee_whitelists_id
 * @property string $day
 * @property string $activity_name
 * @property string|null $note
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read HelperJobdeskRoutineGroup|null $routineGroup
 */
#[Fillable([
    'helper_jobdesk_routine_group_id',
    'employee_whitelists_id',
    'day',
    'activity_name',
    'note',
    'sort_order',
])]
class HelperJobdeskRoutine extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory, HasTrackHistory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'helper_jobdesk_routine_group_id' => 'integer',
            'employee_whitelists_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Get the parent routine group.
     *
     * @return BelongsTo<HelperJobdeskRoutineGroup, $this>
     */
    public function routineGroup(): BelongsTo
    {
        return $this->belongsTo(HelperJobdeskRoutineGroup::class, 'helper_jobdesk_routine_group_id');
    }

    /**
     * Get the helper owner whitelist entry.
     *
     * @return BelongsTo<EmployeeWhitelist, $this>
     */
    public function employeeWhitelist(): BelongsTo
    {
        return $this->belongsTo(EmployeeWhitelist::class, 'employee_whitelists_id');
    }

    /**
     * Get the user who created this routine.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this routine.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this routine.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get all daily histories logged for this routine item.
     *
     * @return MorphMany<HelperJobdeskDailyHistory, $this>
     */
    public function dailyHistories(): MorphMany
    {
        return $this->morphMany(HelperJobdeskDailyHistory::class, 'subject');
    }
}
