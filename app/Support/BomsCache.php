<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class BomsCache
{
    public const DOMAIN_CATALOG = 'catalog';

    public const DOMAIN_MATERIALS = 'materials';

    public const DOMAIN_ORDERS = 'orders';

    public const DOMAIN_PRODUCTION = 'production';

    public const DOMAIN_INVENTORY = 'inventory';

    public const DOMAIN_PROCUREMENT = 'procurement';

    public const DOMAIN_LOGS = 'logs';

    public const DOMAIN_USERS = 'users';

    /**
     * @var list<string>
     */
    public const ALL_DOMAINS = [
        self::DOMAIN_CATALOG,
        self::DOMAIN_MATERIALS,
        self::DOMAIN_ORDERS,
        self::DOMAIN_PRODUCTION,
        self::DOMAIN_INVENTORY,
        self::DOMAIN_PROCUREMENT,
        self::DOMAIN_LOGS,
        self::DOMAIN_USERS,
    ];

    public const DEFAULT_TTL_SECONDS = 180;

    public static function version(string $domain): int
    {
        return (int) Cache::get(self::versionCacheKey($domain), 1);
    }

    /**
     * @param  string|list<string>  $domains
     */
    public static function bump(string|array $domains): void
    {
        foreach ((array) $domains as $domain) {
            $cacheKey = self::versionCacheKey($domain);
            $next = ((int) Cache::get($cacheKey, 1)) + 1;
            Cache::forever($cacheKey, $next);
        }
    }

    public static function bumpAll(): void
    {
        self::bump(self::ALL_DOMAINS);
    }

    /**
     * @param  string|list<string>  $domains
     */
    public static function key(string|array $domains, string $suffix): string
    {
        $domainList = (array) $domains;
        sort($domainList);

        $versions = [];
        foreach ($domainList as $domain) {
            $versions[] = $domain.':'.self::version($domain);
        }

        return 'boms:'.implode('|', $versions).':'.$suffix;
    }

    /**
     * @template T
     *
     * @param  string|list<string>  $domains
     * @param  Closure(): T  $resolver
     * @return T
     */
    public static function remember(string|array $domains, string $suffix, Closure $resolver, int $ttlSeconds = self::DEFAULT_TTL_SECONDS): mixed
    {
        return Cache::remember(
            self::key($domains, $suffix),
            now()->addSeconds($ttlSeconds),
            $resolver
        );
    }

    /**
     * Hydrate satu Eloquent Model dari array atribut mentah agar aman dengan serializable_classes=false.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>|null  $attributes
     * @return TModel|null
     */
    public static function hydrateModel(string $modelClass, ?array $attributes): ?Model
    {
        if ($attributes === null) {
            return null;
        }

        /** @var TModel $instance */
        $instance = new $modelClass;

        return $instance->newFromBuilder($attributes);
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<int, array<string, mixed>>  $rows
     * @return EloquentCollection<int, TModel>
     */
    public static function hydrateCollection(string $modelClass, array $rows): EloquentCollection
    {
        $items = [];
        foreach ($rows as $row) {
            $model = self::hydrateModel($modelClass, $row);
            if ($model !== null) {
                $items[] = $model;
            }
        }

        return new EloquentCollection($items);
    }

    private static function versionCacheKey(string $domain): string
    {
        return 'boms:ver:'.$domain;
    }
}
