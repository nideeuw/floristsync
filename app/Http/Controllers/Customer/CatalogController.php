<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CategoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request, CategoryService $categories): View
    {
        $sort = $request->query('sort', 'newest');
        $category = filter_var($request->query('category'), FILTER_VALIDATE_INT) ?: null;
        $search = is_string($request->query('q')) ? $request->query('q') : null;

        $products = Product::withStock()->with('category')
            ->available()
            ->when($category, fn ($q, $v) => $q->where('category_id', $v))
            ->when(filled($search), fn ($q) => $q->where('product_name', 'ilike', '%'.escape_like($search).'%'))
            ->when($sort === 'price_asc', fn ($q) => $q->orderBy('price'))
            ->when($sort === 'price_desc', fn ($q) => $q->orderByDesc('price'))
            ->when($sort === 'name', fn ($q) => $q->orderBy('product_name'))
            ->when(! in_array($sort, ['price_asc', 'price_desc', 'name'], true), fn ($q) => $q->latest('id'))
            ->paginate(12)
            ->withQueryString();

        return view('customer.catalog', [
            'products' => $products,
            'categories' => $categories->options(),
        ]);
    }

    public function show(Product $product): View
    {
        abort_unless($product->is_active && $product->status === Product::STATUS_AVAILABLE, 404);

        $product->load('category');

        return view('customer.show', [
            'product' => $product,
            'related' => Product::withStock()->with('category')
                ->available()
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->take(4)
                ->get(),
        ]);
    }
}
