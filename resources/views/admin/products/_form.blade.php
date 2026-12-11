@php
$product = $product ?? null;
$active = count(old()) ? (bool) old('is_active') : ($product->is_active ?? true);
@endphp

<div class="grid gap-4 md:grid-cols-2">
    <div class="md:col-span-2">
        <label for="product_name" class="mb-1 block text-sm font-medium">Product name</label>
        <input id="product_name" name="product_name" required class="input" value="{{ old('product_name', $product?->product_name) }}">
    </div>

    <div>
        <label for="category_id" class="mb-1 block text-sm font-medium">Category</label>
        <select id="category_id" name="category_id" required class="input">
            <option value="">Select category</option>
            @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected(old('category_id', $product?->category_id) == $category->id)>
                {{ $category->category_name }}
            </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="price" class="mb-1 block text-sm font-medium">Price (Rp)</label>
        <input id="price" type="number" name="price" min="0" required class="input" value="{{ old('price', $product?->price) }}">
    </div>

    <div>
        <label for="weight_gram" class="mb-1 block text-sm font-medium">Weight (gram)</label>
        <input id="weight_gram" type="number" name="weight_gram" min="1" max="100000" class="input"
            value="{{ old('weight_gram', $product?->weight_gram ?? config('floristsync.default_item_weight_gram')) }}">
    </div>

    @unless ($product)
    <div>
        <label for="stock" class="mb-1 block text-sm font-medium">Initial stock</label>
        <input id="stock" type="number" name="stock" min="0" class="input" value="{{ old('stock', 0) }}">
    </div>
    @endunless

    <div>
        <label for="status" class="mb-1 block text-sm font-medium">Status</label>
        <select id="status" name="status" class="input">
            <option value="available" @selected(old('status', $product?->status ?? 'available') === 'available')>Available</option>
            <option value="unavailable" @selected(old('status', $product?->status) === 'unavailable')>Unavailable</option>
        </select>
    </div>

    <div class="md:col-span-2">
        <label for="description" class="mb-1 block text-sm font-medium">Description</label>
        <textarea id="description" name="description" rows="3" class="input">{{ old('description', $product?->description) }}</textarea>
    </div>

    <div class="md:col-span-2">
        <label for="image" class="mb-1 block text-sm font-medium">Image (max 2 MB)</label>

        @if ($product?->image && app(\App\Services\ProductImageService::class)->url($product->image))
        <img src="{{ app(\App\Services\ProductImageService::class)->url($product->image) }}" alt="" class="mb-2 h-24 w-24 rounded-xl object-cover">
        @endif

        <input id="image" type="file" name="image" accept="image/*" class="block text-sm">
    </div>

    <label class="flex items-center gap-2 text-sm md:col-span-2">
        <input type="checkbox" name="is_active" value="1" class="accent-moss" @checked($active)>
        Active (inactive products are hidden from customers and POS)
    </label>
</div>
