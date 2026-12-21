<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    protected $fillable = [
        'actor_id',
        'action',
        'target_username',
        'details',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function log(string $action, ?User $actor, ?string $targetUsername = null, array $details = []): void
    {
        try {
            static::create([
                'actor_id' => $actor?->id,
                'action' => $action,
                'target_username' => $targetUsername,
                'details' => $details ?: null,
                'ip' => request()->ip(),
                'user_agent' => Str::limit((string) request()->userAgent(), 255),
            ]);
        } catch (\Throwable $e) {
            // Auditing must never break the primary action.
            report($e);
        }
    }
}