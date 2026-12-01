<?php

namespace App\Http\Resources;

use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Product */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->product_name,
            'description' => $this->description,
            'price' => (int) $this->price,
            'weight_gram' => $this->weight_gram,
            'image_url' => app(ProductImageService::class)->url($this->image),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->category_name,
            ] : null),
            'stock' => $this->stock,
        ];
    }
}
