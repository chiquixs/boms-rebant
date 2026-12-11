<?php

namespace App\Providers;
use Illuminate\Support\Facades\URL;
use App\Auth\CachedEloquentUserProvider;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\MaterialShortage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAllocation;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductionLog;
use App\Models\ProductionLogMaterial;
use App\Models\ProductionRequest;
use App\Models\ProductMaterial;
use App\Models\ProductStockMovement;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Models\RawMaterialRemnant;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierMaterial;
use App\Models\User;
use App\Support\BomsCache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
    URL::forceScheme('https');
}
        Auth::provider('cached-eloquent', function (Application $app, array $config): CachedEloquentUserProvider {
            return new CachedEloquentUserProvider($app['hash'], $config['model']);
        });

        $domainMap = [
            ProductGroup::class => [BomsCache::DOMAIN_CATALOG],
            Product::class => [BomsCache::DOMAIN_CATALOG, BomsCache::DOMAIN_INVENTORY],
            ProductMaterial::class => [BomsCache::DOMAIN_CATALOG, BomsCache::DOMAIN_MATERIALS],
            Category::class => [BomsCache::DOMAIN_CATALOG],
            Platform::class => [BomsCache::DOMAIN_CATALOG, BomsCache::DOMAIN_ORDERS],
            RawMaterial::class => [BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_INVENTORY],
            RawMaterialRemnant::class => [BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_INVENTORY, BomsCache::DOMAIN_PRODUCTION],
            Supplier::class => [BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_PROCUREMENT],
            SupplierMaterial::class => [BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_PROCUREMENT],
            Order::class => [BomsCache::DOMAIN_ORDERS],
            OrderItem::class => [BomsCache::DOMAIN_ORDERS],
            OrderItemAllocation::class => [BomsCache::DOMAIN_ORDERS, BomsCache::DOMAIN_PRODUCTION],
            ProductionRequest::class => [BomsCache::DOMAIN_PRODUCTION],
            ProductionLog::class => [BomsCache::DOMAIN_PRODUCTION],
            ProductionLogMaterial::class => [BomsCache::DOMAIN_PRODUCTION],
            MaterialShortage::class => [BomsCache::DOMAIN_PRODUCTION, BomsCache::DOMAIN_PROCUREMENT],
            ProductStockMovement::class => [BomsCache::DOMAIN_INVENTORY],
            RawMaterialMovement::class => [BomsCache::DOMAIN_INVENTORY],
            PurchaseOrder::class => [BomsCache::DOMAIN_PROCUREMENT],
            PurchaseOrderItem::class => [BomsCache::DOMAIN_PROCUREMENT],
            ActivityLog::class => [BomsCache::DOMAIN_LOGS],
            User::class => [BomsCache::DOMAIN_USERS],
            Role::class => [BomsCache::DOMAIN_USERS],
        ];

        foreach ($domainMap as $modelClass => $domains) {
            $invalidate = static function () use ($domains): void {
                BomsCache::bump($domains);
            };

            $modelClass::saved($invalidate);
            $modelClass::deleted($invalidate);
        }
    }
}
