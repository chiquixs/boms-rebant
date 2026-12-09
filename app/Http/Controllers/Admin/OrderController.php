<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Services\OrderStockService;
use App\Support\BomsCache;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderStockService $stockService
    ) {}

    // ========== TAHAP 1: BACA DATA ==========
    public function index(Request $request)
    {
        $pageKey = md5(json_encode([$request->url(), $request->query()]));

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $ordersPayload = BomsCache::remember(
            [BomsCache::DOMAIN_ORDERS, BomsCache::DOMAIN_CATALOG],
            "admin_orders_page:{$pageKey}",
            function () use ($request, $likeOp): array {
                $paginator = Order::with('platform')
                    ->when($request->filled('search'), fn ($q) => $q->where('platform_order_no', $likeOp, '%'.$request->search.'%'))
                    ->when($request->filled('platform'), fn ($q) => $q->where('platform_id', $request->platform))
                    ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                    ->orderByDesc('order_date')
                    ->orderByDesc('id')
                    ->paginate(10);

                return [
                    'items' => collect($paginator->items())->map(fn (Order $o): array => [
                        'attributes' => $o->getAttributes(),
                        'platform' => $o->platform?->getAttributes(),
                    ])->all(),
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage(),
                    'current_page' => $paginator->currentPage(),
                ];
            }
        );

        $orderModels = collect($ordersPayload['items'])->map(function (array $row): Order {
            /** @var Order $order */
            $order = BomsCache::hydrateModel(Order::class, $row['attributes']);
            $order->setRelation('platform', BomsCache::hydrateModel(Platform::class, $row['platform']));

            return $order;
        });

        $orders = (new LengthAwarePaginator(
            $orderModels,
            $ordersPayload['total'],
            $ordersPayload['per_page'],
            $ordersPayload['current_page'],
            ['path' => $request->url()]
        ))->withQueryString();

        // Hitung jumlah per status untuk kartu ringkasan
        $counts = collect(BomsCache::remember(
            BomsCache::DOMAIN_ORDERS,
            'admin_order_counts',
            fn (): array => Order::selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all()
        ));

        $catalogBundle = BomsCache::remember(
            BomsCache::DOMAIN_CATALOG,
            'admin_order_catalog',
            function (): array {
                $platforms = Platform::orderBy('name')
                    ->get()
                    ->map(fn (Platform $p): array => $p->getAttributes())
                    ->all();

                $catalog = ProductGroup::with(['products' => fn ($q) => $q->where('is_active', true)->orderBy('variant_name')])
                    ->orderBy('name')
                    ->get()
                    ->filter(fn ($g) => $g->products->isNotEmpty())
                    ->map(fn ($g) => [
                        'id' => $g->id,
                        'name' => $g->name,
                        'price' => (float) $g->price,
                        'variants' => $g->products->map(fn ($p) => [
                            'id' => $p->id,
                            'sku' => $p->sku,
                            'name' => $p->variant_name ?: $p->sku,
                            'image' => $p->image_url,
                        ])->values()->all(),
                    ])
                    ->values()
                    ->all();

                return compact('platforms', 'catalog');
            }
        );

        $platforms = BomsCache::hydrateCollection(Platform::class, $catalogBundle['platforms']);
        $catalog = collect($catalogBundle['catalog']);

        return view('admin.orders.index', compact('orders', 'counts', 'platforms', 'catalog'));
    }

    public function show(Order $order)
    {
        $order->load(['platform', 'creator', 'items.product.group']);

        return view('admin.orders.show', compact('order'));
    }

    public function complete(Order $order)
    {
        if ($order->status !== Order::STATUS_READY_TO_PACK) {
            return back()->with('error', 'Order hanya bisa diselesaikan dari status Ready to Pack.');
        }

        $order->update([
            'status' => Order::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        return back()->with('success', 'Order '.$order->platform_order_no.' berhasil ditandai selesai.');
    }

    // ========== TAHAP 2: SIMPAN DATA ==========
    public function store(Request $request)
    {
        $data = $request->validate([
            'platform_id' => ['required', 'exists:platforms,id'],
            'platform_order_no' => [
                'required',
                'max:100',
                'unique:orders,platform_order_no,NULL,id,platform_id,'.$request->platform_id,
            ],
            'customer_name' => ['required', 'max:150'],
            'order_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                Rule::exists('products', 'id')->where('is_active', true),
            ],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ], [
            'items.required' => 'Tambahkan minimal satu produk.',
            'items.*.product_id.required' => 'Pilih produk dan varian di semua baris.',
            'items.*.product_id.exists' => 'Ada varian yang tidak valid atau tidak aktif.',
        ]);

        DB::transaction(function () use ($data, $request) {

            // Harga diambil dari database (product_groups), bukan dari browser
            $products = Product::with('group')
                ->whereIn('id', collect($data['items'])->pluck('product_id'))
                ->get()
                ->keyBy('id');

            $total = 0;
            $rows = [];

            foreach ($data['items'] as $item) {
                $product = $products[$item['product_id']];
                $price = $product->group->price;
                $subtotal = $price * $item['qty'];
                $total += $subtotal;

                $rows[] = [
                    'product_id' => $item['product_id'],
                    'qty' => $item['qty'],
                    'unit_price' => $price,
                    'subtotal' => $subtotal,
                    // Snapshot: histori pesanan tidak berubah saat master produk diedit
                    'sku_snapshot' => $product->sku,
                    'product_name_snapshot' => $product->variant_name
                        ? $product->group->name.' - '.$product->variant_name
                        : $product->group->name,
                    'production_method' => strtoupper($product->group->production_method),
                ];
            }

            $order = Order::create([
                'platform_id' => $data['platform_id'],
                'created_by' => $request->user()->id,
                'platform_order_no' => $data['platform_order_no'],
                'customer_name' => $data['customer_name'],
                'order_date' => $data['order_date'],
                'status' => Order::STATUS_NEW,
                'total_amount' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            $order->items()->createMany($rows);
            ActivityLog::record('create', 'order', $order->id, 'Order baru ditambahkan.', [
                'title' => $order->platform_order_no,
                'subtitle' => 'Status New',
            ]);
            $this->stockService->allocateForNewOrder($order);
        });

        return redirect()->route('admin.orders.index')
            ->with('success', 'Order berhasil ditambahkan.');
    }
}
