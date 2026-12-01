<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PaginatesWithCap;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    use PaginatesWithCap;

    /** Public catalog: only active, available products. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $products = Product::withStock()
            ->with('category:id,category_name')
            ->available()
            ->when(filled($filters['category_id'] ?? null), fn ($q) => $q->where('products.category_id', $filters['category_id']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where('products.product_name', 'ilike', '%'.escape_like($filters['search']).'%'))
            ->orderBy('products.product_name')
            ->paginate($this->perPage($request, 12))
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(string $product): ProductResource
    {
        $found = Product::withStock()
            ->with('category:id,category_name')
            ->available()
            ->where('products.id', (int) $product)
            ->first();

        abort_if($found === null, 404);

        return new ProductResource($found);
    }
}
