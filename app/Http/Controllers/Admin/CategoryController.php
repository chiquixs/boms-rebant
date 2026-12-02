<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Support\BomsCache;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        $rows = BomsCache::remember(
            BomsCache::DOMAIN_CATALOG,
            'admin_categories',
            fn (): array => Category::orderBy('name')
                ->get()
                ->map(fn (Category $c): array => $c->getAttributes())
                ->all()
        );

        $categories = BomsCache::hydrateCollection(Category::class, $rows);

        return view('admin.categories.index', compact('categories'));
    }

    public function store(Request $request)
    {
        $this->normalizeName($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
        ], $this->messages());

        $category = Category::create($data);

        ActivityLog::record('create', 'category', $category->id, 'Kategori produk baru ditambahkan.', [
            'title' => $category->name,
            'subtitle' => 'Kategori produk',
        ]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function update(Request $request, Category $category)
    {
        $this->normalizeName($request);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('categories', 'name')->ignore($category->id),
            ],
        ], $this->messages());

        $oldName = $category->name;

        $category->update($data);

        ActivityLog::record('update', 'category', $category->id, 'Nama kategori diperbarui.', [
            'title' => $category->name,
            'subtitle' => $oldName !== $category->name ? 'Sebelumnya: '.$oldName : 'Kategori produk',
        ]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Category $category)
    {
        $id = $category->id;
        $name = $category->name;

        try {
            $category->delete();
        } catch (QueryException $e) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', 'Kategori tidak bisa dihapus karena masih digunakan.');
        }

        ActivityLog::record('delete', 'category', $id, 'Kategori produk dihapus.', [
            'title' => $name,
            'subtitle' => 'Kategori produk',
        ]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategori berhasil dihapus.');
    }

    private function normalizeName(Request $request): void
    {
        $request->merge([
            'name' => Str::upper(preg_replace('/\s+/', ' ', trim((string) $request->input('name')))),
        ]);
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Kategori dengan nama tersebut sudah tersedia.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
        ];
    }
}
