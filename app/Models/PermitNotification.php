<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PermitNotification extends Model
{
    protected $fillable = [
        'user_id',
        'permit_id',
        'work_permit_id',
        'workspace_division',
        'type',
        'title',
        'body',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function permit(): BelongsTo
    {
        return $this->belongsTo(LoadingPermit::class, 'permit_id');
    }

    public function workPermit(): BelongsTo
    {
        return $this->belongsTo(WorkPermit::class);
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    public function scopeVisibleToWorkspace(Builder $query, User $user, ?string $workspaceDivision): Builder
    {
        $query->where('user_id', $user->id);

        if ($user->isValidator() && in_array($workspaceDivision, ['TR', 'MEP', 'FIN', 'EP'], true)) {
            $query->where('workspace_division', $workspaceDivision);
        }

        return $query;
    }

    public function markRead(): void
    {
        if (! $this->read_at) {
            $this->update(['read_at' => now()]);
        }
    }
}
