<?php

namespace App\Auth;

use App\Models\Role;
use App\Support\BomsCache;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

class CachedEloquentUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier): ?Authenticatable
    {
        if ($identifier === null) {
            return null;
        }

        $payload = BomsCache::remember(
            BomsCache::DOMAIN_USERS,
            'auth_user:'.$identifier,
            function () use ($identifier): ?array {
                $model = $this->createModel();

                $user = $this->newModelQuery($model)
                    ->with('role')
                    ->where($model->getAuthIdentifierName(), $identifier)
                    ->first();

                if (! $user) {
                    return null;
                }

                return [
                    'attributes' => $user->getAttributes(),
                    'role' => $user->role?->getAttributes(),
                ];
            }
        );

        if ($payload === null) {
            return null;
        }

        $model = $this->createModel();
        $hydrated = $model->newFromBuilder($payload['attributes']);

        if ($payload['role'] !== null) {
            $hydrated->setRelation('role', BomsCache::hydrateModel(Role::class, $payload['role']));
        }

        return $hydrated;
    }
}
