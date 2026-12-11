<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /** Who created or changed a product is not public. */
    private const INTERNAL = ['created_by', 'created_on', 'modified_by', 'modified_on'];

    public function index(Request $request): JsonResponse
    {
        $products = Product::with('category:id,category_name')
            ->available()
            ->when($request->query('category_id'), fn ($q, $v) => $q->where('category_id', $v))
            ->when(filled($request->query('q')), fn ($q) => $q->where('product_name', 'ilike', '%'.escape_like($request->query('q')).'%'))
            ->orderBy('product_name')
            ->paginate(min($request->integer('per_page', 12), 50));

        $products->getCollection()->each->makeHidden(self::INTERNAL);

        return response()->json($products);
    }

    public function show(Product $product): JsonResponse
    {
        abort_unless($product->is_active && $product->status === Product::STATUS_AVAILABLE, 404);

        return response()->json(['data' => $product->load('category:id,category_name')->makeHidden(self::INTERNAL)]);
    }
}
