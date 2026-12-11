<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::withStock()->with('category')
            ->when(filled($request->query('q')), fn ($q) => $q->where('product_name', 'ilike', '%'.escape_like($request->query('q')).'%'))
            ->when(filter_var($request->query('category'), FILTER_VALIDATE_INT), fn ($q, $v) => $q->where('category_id', $v))
            ->orderBy('view_stock.stock')
            ->paginate(10)
            ->withQueryString();

        return view('admin.stock.index', [
            'products' => $products,
            'categories' => Category::orderBy('category_name')->get(['id', 'category_name']),
        ]);
    }
}
