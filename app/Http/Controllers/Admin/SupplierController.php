<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\SupplierMaterial;
use App\Support\BomsCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    public function index()
    {
        $payload = BomsCache::remember(
            BomsCache::DOMAIN_MATERIALS,
            'admin_suppliers',
            function (): array {
                $suppliers = Supplier::with('materials.rawMaterial')
                    ->orderBy('name')
                    ->get();

                $activeCount = $suppliers->where('is_active', true)->count();
                $inactiveCount = $suppliers->count() - $activeCount;

                $rawMaterials = RawMaterial::where('is_active', true)
                    ->orderBy('name')
                    ->get()
                    ->map(fn (RawMaterial $rm): array => $rm->getAttributes())
                    ->all();

                $supplierRows = $suppliers->map(fn (Supplier $s): array => [
                    'attributes' => $s->getAttributes(),
                    'materials' => $s->materials->map(fn (SupplierMaterial $sm): array => [
                        'attributes' => $sm->getAttributes(),
                        'raw_material' => $sm->rawMaterial?->getAttributes(),
                    ])->all(),
                ])->all();

                return [
                    'suppliers' => $supplierRows,
                    'activeCount' => $activeCount,
                    'inactiveCount' => $inactiveCount,
                    'rawMaterials' => $rawMaterials,
                ];
            }
        );

        $suppliers = BomsCache::hydrateCollection(
            Supplier::class,
            array_column($payload['suppliers'], 'attributes')
        )->values();

        foreach ($suppliers as $idx => $supplier) {
            $matCollection = collect($payload['suppliers'][$idx]['materials'])->map(function (array $mRow): SupplierMaterial {
                /** @var SupplierMaterial $sm */
                $sm = BomsCache::hydrateModel(SupplierMaterial::class, $mRow['attributes']);
                $sm->setRelation('rawMaterial', BomsCache::hydrateModel(RawMaterial::class, $mRow['raw_material']));

                return $sm;
            });
            $supplier->setRelation('materials', new Collection($matCollection->all()));
        }

        $activeCount = $payload['activeCount'];
        $inactiveCount = $payload['inactiveCount'];
        $rawMaterials = BomsCache::hydrateCollection(RawMaterial::class, $payload['rawMaterials']);

        return view('admin.procurement.suppliers', compact(
            'suppliers',
            'activeCount',
            'inactiveCount',
            'rawMaterials'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $supplier = Supplier::create($data['supplier']);

            if (! empty($data['materials'])) {
                $supplier->materials()->createMany($data['materials']);
            }

            ActivityLog::record('create', 'supplier', $supplier->id, 'Supplier baru ditambahkan.', [
                'title' => $supplier->name,
                'subtitle' => count($data['materials']).' bahan dipasok',
            ]);
        });

        return redirect()
            ->route('admin.procurement.suppliers')
            ->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data, $supplier) {
            $supplier->update($data['supplier']);

            $supplier->materials()->delete();

            if (! empty($data['materials'])) {
                $supplier->materials()->createMany($data['materials']);
            }

            ActivityLog::record('update', 'supplier', $supplier->id, 'Data supplier diperbarui.', [
                'title' => $supplier->name,
                'subtitle' => count($data['materials']).' bahan dipasok',
            ]);
        });

        return redirect()
            ->route('admin.procurement.suppliers')
            ->with('success', 'Supplier berhasil diperbarui.');
    }

    public function destroy(Supplier $supplier)
    {
        $id = $supplier->id;
        $name = $supplier->name;

        try {
            DB::transaction(function () use ($supplier, $id, $name) {
                $supplier->materials()->delete();
                $supplier->delete();

                ActivityLog::record('delete', 'supplier', $id, 'Supplier dihapus.', [
                    'title' => $name,
                    'subtitle' => 'Master supplier',
                ]);
            });
        } catch (QueryException $e) {
            return redirect()
                ->route('admin.procurement.suppliers')
                ->with('error', 'Supplier tidak bisa dihapus karena masih direferensikan oleh purchase order.');
        }

        return redirect()
            ->route('admin.procurement.suppliers')
            ->with('success', 'Supplier berhasil dihapus.');
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'is_active' => ['required', 'in:0,1'],

            'materials' => ['nullable', 'array'],
            'materials.*.raw_material_id' => ['required_with:materials', 'exists:raw_materials,id'],
            'materials.*.unit_price' => ['required_with:materials', 'numeric', 'min:0'],
            'materials.*.lead_time_days' => ['nullable', 'integer', 'min:0'],
            'materials.*.min_order_qty' => ['nullable', 'numeric', 'min:0'],
        ], [
            'required' => ':attribute wajib diisi.',
            'required_with' => ':attribute wajib diisi untuk setiap baris bahan.',
            'email' => 'Format email tidak valid.',
            'numeric' => ':attribute harus berupa angka.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'min' => ':attribute tidak boleh negatif.',
            'exists' => 'Bahan baku tidak valid.',
        ], [
            'name' => 'Nama supplier',
        ]);

        if (! empty($validated['materials'])) {
            $ids = array_column($validated['materials'], 'raw_material_id');

            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages([
                    'materials' => 'Satu bahan tidak boleh dipilih lebih dari sekali untuk supplier yang sama.',
                ]);
            }
        }

        return [
            'supplier' => [
                'name' => trim(preg_replace('/\s+/', ' ', $validated['name'])),
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'is_active' => (bool) $validated['is_active'],
            ],
            'materials' => collect($validated['materials'] ?? [])->map(fn ($m) => [
                'raw_material_id' => $m['raw_material_id'],
                'unit_price' => $m['unit_price'],
                'lead_time_days' => $m['lead_time_days'] ?? 0,
                'min_order_qty' => $m['min_order_qty'] ?? 0,
            ])->all(),
        ];
    }
}
