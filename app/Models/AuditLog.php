<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const ENTITIES = ['ciudad', 'sucursal', 'persona', 'users'];

    public const ACTIONS = ['created', 'updated', 'deleted', 'restored'];

    public $timestamps = false;

    protected $fillable = [
        'entity', 'entity_id', 'action', 'old_values', 'new_values', 'user_id', 'actor_name',
        'roles', 'context', 'route', 'action_name', 'command', 'ip', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'roles' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeFiltered(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['entity'] ?? '', fn (Builder $query, string $entity) => $query->where('entity', $entity))
            ->when($filters['action'] ?? '', fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($filters['actor'] ?? '', function (Builder $query, string $actor): void {
                if ($actor === 'system') {
                    $query->whereNull('user_id');
                } elseif (ctype_digit($actor)) {
                    $query->where('user_id', (int) $actor);
                }
            })
            ->when($filters['recordId'] ?? '', fn (Builder $query, string $recordId) => $query->where('entity_id', (int) $recordId))
            ->when($filters['from'] ?? '', fn (Builder $query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? '', fn (Builder $query, string $to) => $query->where('created_at', '<', now()->parse($to)->addDay()->toDateString().' 00:00:00'));
    }
}
