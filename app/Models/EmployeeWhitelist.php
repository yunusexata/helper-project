<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property int|null $user_id
 * @property string $employee_id
 * @property string $email
 * @property string $name
 * @property string|null $division
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'employee_id', 'email', 'name', 'division'])]
class EmployeeWhitelist extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory, HasTrackHistory, SoftDeletes;

    /**
     * Resolve an existing whitelist entry for the given user, or create one automatically.
     */
    public static function resolveOrCreateForUser(User $user): self
    {
        $existing = static::where('user_id', $user->id)->first()
            ?? static::where('email', $user->email)->first();

        if ($existing) {
            $updates = [];
            if ($existing->user_id !== $user->id) {
                $updates['user_id'] = $user->id;
            }
            if ($existing->email !== $user->email) {
                $updates['email'] = $user->email;
            }
            if ($existing->name !== $user->name) {
                $updates['name'] = $user->name;
            }

            if ($updates !== []) {
                $existing->update($updates);
            }

            return $existing;
        }

        $candidateId = 'EMP-USR-'.$user->id;
        $suffix = 1;
        while (static::withTrashed()->where('employee_id', $candidateId)->exists()) {
            $candidateId = 'EMP-USR-'.$user->id.'-'.$suffix;
            $suffix++;
        }

        return static::create([
            'user_id' => $user->id,
            'employee_id' => $candidateId,
            'email' => $user->email,
            'name' => $user->name,
            'division' => 'Helper Office',
        ]);
    }

    /**
     * Sync an employee whitelist entry when a user is created or updated in User Management.
     */
    public static function syncForUser(User $user, ?string $previousEmail = null): ?self
    {
        $existing = static::where('user_id', $user->id)->first()
            ?? static::where('email', $user->email)->first()
            ?? ($previousEmail !== null && $previousEmail !== '' ? static::where('email', $previousEmail)->first() : null);

        if ($existing) {
            $existing->update([
                'user_id' => $user->id,
                'email' => $user->email,
                'name' => $user->name,
            ]);

            return $existing;
        }

        try {
            if ($user->hasRole('Helper')) {
                return static::resolveOrCreateForUser($user);
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Get the user account linked to this whitelist entry.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the user who created this whitelist entry.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this whitelist entry.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this whitelist entry.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get all routine groups owned by this helper.
     *
     * @return HasMany<HelperJobdeskRoutineGroup, $this>
     */
    public function routineGroups(): HasMany
    {
        return $this->hasMany(HelperJobdeskRoutineGroup::class, 'employee_whitelists_id');
    }

    /**
     * Get all individual routine items owned by this helper.
     *
     * @return HasMany<HelperJobdeskRoutine, $this>
     */
    public function routines(): HasMany
    {
        return $this->hasMany(HelperJobdeskRoutine::class, 'employee_whitelists_id');
    }

    /**
     * Get all daily histories linked to this employee.
     *
     * @return HasMany<HelperJobdeskDailyHistory, $this>
     */
    public function dailyHistories(): HasMany
    {
        return $this->hasMany(HelperJobdeskDailyHistory::class, 'employee_whitelists_id');
    }

    /**
     * Get all jobdesk requests linked to this employee.
     *
     * @return HasMany<HelperJobdeskRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(HelperJobdeskRequest::class, 'employee_whitelists_id');
    }
}
