<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Role extends Model
{
    private const CACHE_KEY = 'auth.roles.by_id';

    protected $fillable = ['name'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * @return array<int, string>
     */
    public static function cachedNamesById(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addHours(6),
            fn (): array => static::query()->pluck('name', 'id')->all()
        );
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
