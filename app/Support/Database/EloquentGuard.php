<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

final class EloquentGuard
{
    public static function enforce(bool $production): void
    {
        Model::preventSilentlyDiscardingAttributes();
        Model::preventAccessingMissingAttributes();

        if ($production) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(static function (Model $model, string $relation): void {
                Log::warning('Lazy-loading violation.', [
                    'model' => $model::class,
                    'relation' => $relation,
                ]);
            });

            return;
        }

        Model::handleLazyLoadingViolationUsing(null);
        Model::shouldBeStrict();
    }
}
