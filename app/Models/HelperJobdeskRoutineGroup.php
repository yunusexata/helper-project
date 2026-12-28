<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Muhammadyunus1072\TrackHistory\HasTrackHistory;

/**
 * @property int $id
 * @property int $employee_whitelists_id
 * @property string|null $employee_whitelists_name
 * @property string $day
 * @property string $name
 * @property string|null $note
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, HelperJobdeskRoutine> $routines
 */
#[Fillable([
    'employee_whitelists_id',
    'employee_whitelists_name',
    'day',
    'name',
    'note',
    'sort_order',
])]
class HelperJobdeskRoutineGroup extends Model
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
            'employee_whitelists_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Scope query to a specific helper owner.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function forOwner(Builder $query, int $whitelistId): Builder
    {
        return $query->where('employee_whitelists_id', $whitelistId);
    }

    /**
     * Scope query to a specific day name (senin..minggu).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function forDay(Builder $query, string $day): Builder
    {
        return $query->where('day', strtolower($day));
    }

    /**
     * Get the helper owner whitelist record.
     *
     * @return BelongsTo<EmployeeWhitelist, $this>
     */
    public function employeeWhitelist(): BelongsTo
    {
        return $this->belongsTo(EmployeeWhitelist::class, 'employee_whitelists_id');
    }

    /**
     * Get all checklist routine items inside this group, ordered sequentially.
     *
     * @return HasMany<HelperJobdeskRoutine, $this>
     */
    public function routines(): HasMany
    {
        return $this->hasMany(HelperJobdeskRoutine::class, 'helper_jobdesk_routine_group_id')
            ->orderBy('sort_order');
    }

    /**
     * Get the user who created this routine group.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this routine group.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this routine group.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
