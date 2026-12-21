<?php

namespace App\Services;

use App\Models\Ciudad;
use App\Models\Persona;
use App\Models\Sucursal;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use WeakMap;

final class Audit
{
    private const ENTITIES = [
        Ciudad::class => 'ciudad',
        Sucursal::class => 'sucursal',
        Persona::class => 'persona',
        User::class => 'users',
    ];

    private const EXCLUDED = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'two_factor_confirmed_at', 'email_verified_at', 'created_at', 'updated_at', 'deleted_at',
    ];

    private static int $paused = 0;

    /** @var array<int, array{context: string, command: string|null}> */
    private static array $contexts = [];

    /** @var WeakMap<Model, mixed>|null */
    private static ?WeakMap $restoring = null;

    public static function without(Closure $callback): mixed
    {
        self::$paused++;

        try {
            return $callback();
        } finally {
            self::$paused--;
        }
    }

    public static function context(string $context, Closure $callback, ?string $command = null): mixed
    {
        self::$contexts[] = ['context' => $context, 'command' => $command];

        try {
            return $callback();
        } finally {
            array_pop(self::$contexts);
        }
    }

    public static function restoring(Model $model): void
    {
        self::$restoring ??= new WeakMap;
        self::$restoring[$model] = $model->getRawOriginal('deleted_at');
    }

    public static function record(Model $model, string $action): void
    {
        $entity = self::ENTITIES[$model::class] ?? null;
        if (! $entity || ! config('audit.enabled') || self::$paused > 0) {
            return;
        }

        $old = self::values($model->getRawOriginal());
        $new = self::values($model->getAttributes());
        $restoring = isset(self::$restoring[$model]);
        if ($action === 'updated') {
            $fields = array_keys($model->getDirty());
            if ($restoring && in_array('deleted_at', $fields, true)) {
                $fields = array_values(array_diff($fields, ['deleted_at']));
            }
            $fields = array_values(array_diff($fields, self::EXCLUDED));
            if ($fields === []) {
                return;
            }
            $old = array_intersect_key($old, array_flip($fields));
            $new = array_intersect_key($new, array_flip($fields));
        } elseif ($action === 'created') {
            $old = null;
        } elseif ($action === 'deleted') {
            $old = $new;
            $new = null;
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                $old['deleted_at'] = null;
                $new = ['deleted_at' => $model->getRawOriginal('deleted_at')];
            }
        } elseif ($action === 'restored') {
            $old = ['deleted_at' => $restoring ? self::$restoring[$model] : null];
            $new = ['deleted_at' => null];
            if (isset(self::$restoring[$model])) {
                unset(self::$restoring[$model]);
            }
        }

        $user = Auth::user();
        $userId = $user?->getAuthIdentifier();
        $request = app()->bound('request') ? request() : null;
        $route = $request?->route();
        $routeName = is_object($route) && method_exists($route, 'getName') ? $route->getName() : null;
        $routeAction = is_object($route) && method_exists($route, 'getActionName') ? $route->getActionName() : null;
        $components = $request?->input('components');
        $livewire = is_array($components) && isset($components[0]) && is_array($components[0]);
        $console = app()->runningInConsole() && $route === null && ! $livewire;
        $context = self::$contexts === [] ? null : self::$contexts[array_key_last(self::$contexts)];
        if ($livewire) {
            $component = $components[0];
            $snapshot = is_string($component['snapshot'] ?? null) ? json_decode($component['snapshot'], true) : null;
            $name = is_array($snapshot) ? ($snapshot['memo']['name'] ?? null) : null;
            $calls = collect(is_array($component['calls'] ?? null) ? $component['calls'] : [])
                ->pluck('method')->filter(fn (mixed $method) => is_string($method))->implode(', ');
            $routeAction = (is_string($name) ? $name : 'Livewire').($calls !== '' ? '::'.$calls : '');
            $referer = $request?->headers->get('referer');
            $path = is_string($referer) ? parse_url($referer, PHP_URL_PATH) : null;
            if (is_string($path)) {
                $routeName = $path;
            }
        }

        $model->getConnection()->table('audit_logs')->insert([
            'entity' => $entity,
            'entity_id' => $model->getKey(),
            'action' => $action,
            'old_values' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR),
            'new_values' => $new === null ? null : json_encode($new, JSON_THROW_ON_ERROR),
            'user_id' => $userId,
            'actor_name' => $user?->name,
            'roles' => $user instanceof User ? json_encode($user->getRoleNames()->all(), JSON_THROW_ON_ERROR) : null,
            'context' => $context['context'] ?? ($console ? 'console' : 'web'),
            'route' => $routeName ? mb_substr($routeName, 0, 255) : ($console ? null : mb_substr((string) $request?->path(), 0, 255)),
            'action_name' => $routeAction ? mb_substr($routeAction, 0, 255) : null,
            'command' => $context['command'] ?? ($console ? mb_substr((string) ($_SERVER['argv'][1] ?? 'artisan'), 0, 255) : null),
            'ip' => $console ? null : $request?->ip(),
            'user_agent' => $console ? null : $request?->userAgent(),
            'created_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function values(array $values): array
    {
        return array_diff_key($values, array_flip(self::EXCLUDED));
    }
}
