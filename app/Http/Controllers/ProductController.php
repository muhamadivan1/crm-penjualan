<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Katalog produk & layanan. Semua bisa melihat, hanya manajer yang mengubah harga standar. */
class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->trim()->toString();

        return Inertia::render('Products/Index', [
            'products' => Product::query()
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")))
                // Berapa kali produk muncul di penawaran yang diterima (indikator produk laris)
                ->addSelect(['sold_quantity' => DB::table('quotation_items')
                    ->join('quotations', 'quotations.id', '=', 'quotation_items.quotation_id')
                    ->where('quotations.status', 'accepted')
                    ->whereColumn('quotation_items.product_id', 'products.id')
                    ->selectRaw('COALESCE(SUM(quotation_items.quantity), 0)')])
                ->orderBy('name')
                ->paginate(20)->withQueryString()
                ->through(fn (Product $p) => $p->only('id', 'sku', 'name', 'unit', 'price', 'description', 'is_active') + ['sold_quantity' => (int) $p->sold_quantity]),
            'filters' => ['q' => $q],
            'units' => config('crm.units'),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        Product::create($request->validated());

        return back()->with('success', 'Produk ditambahkan.');
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return back()->with('success', 'Produk diperbarui. Penawaran yang sudah dibuat tidak ikut berubah.');
    }
}
