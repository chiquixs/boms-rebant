<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\BomsCache;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SalesReportController extends Controller
{
    private const STATUS_META = [
        'NEW' => ['label' => 'New',                'class' => 'new'],
        'WAITING_PRODUCTION' => ['label' => 'Waiting Production', 'class' => 'waiting'],
        'READY_TO_PACK' => ['label' => 'Ready to Pack',      'class' => 'ready'],
        'COMPLETED' => ['label' => 'Completed',          'class' => 'completed'],
    ];

    public function page()
    {
        $start = now()->startOfMonth()->toDateString();
        $end = now()->toDateString();

        return view('owner.sales-report.index', [
            'initialTransactions' => $this->transactionsForRange($start, $end),
        ]);
    }

    public function data(Request $request)
    {
        $range = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
        ]);

        return response()->json($this->transactionsForRange($range['start'], $range['end']));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function transactionsForRange(string $start, string $end): array
    {
        return BomsCache::remember(
            [BomsCache::DOMAIN_ORDERS, BomsCache::DOMAIN_CATALOG],
            "owner_sales_report:{$start}:{$end}",
            function () use ($start, $end): array {
                // Semua status dikirim. Penyaringan COMPLETED dilakukan di JS.
                $endExcl = Carbon::parse($end)->addDay()->toDateString();

                $orders = Order::with(['platform', 'items.product.group'])
                    ->where('order_date', '>=', $start)
                    ->where('order_date', '<', $endExcl)
                    ->orderBy('order_date')
                    ->orderBy('id')
                    ->get();

                return $orders->map(function ($order) {
                    $items = $order->items->map(function ($item) {
                        $group = $item->product?->group?->name ?? 'Produk dihapus';
                        $variant = $item->product?->variant_name;

                        return [
                            'name' => $variant ? "$group ($variant)" : $group,
                            'quantity' => (int) $item->qty,
                            'total' => (float) $item->subtotal,
                        ];
                    })->values();

                    $meta = self::STATUS_META[$order->status]
                        ?? ['label' => $order->status, 'class' => 'new'];

                    return [
                        'key' => $order->id, // unik, nomor order bisa kembar antar platform
                        'id' => $order->platform_order_no,
                        'date' => $order->order_date->format('Y-m-d'),
                        'product' => $items->pluck('name')->implode(', '),
                        'platform' => $order->platform?->name ?? '-', // nama asli dari tabel platforms
                        'quantity' => $items->sum('quantity'),
                        'total' => (float) $order->total_amount,
                        'status' => $meta['label'],
                        'status_code' => $order->status,
                        'status_class' => $meta['class'],
                        'items' => $items->all(),
                    ];
                })->all();
            }
        );
    }
}
