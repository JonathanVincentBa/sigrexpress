<?php

namespace App\Models\Concerns;

use App\Services\Audit;
use Illuminate\Database\Eloquent\Model;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => Audit::record($model, 'created'));
        static::updated(fn (Model $model) => Audit::record($model, 'updated'));
        static::deleted(fn (Model $model) => Audit::record($model, 'deleted'));

        if (method_exists(static::class, 'restore')) {
            static::restoring(fn (Model $model) => Audit::restoring($model));
            static::restored(fn (Model $model) => Audit::record($model, 'restored'));
        }
    }
}
