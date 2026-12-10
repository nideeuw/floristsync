<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class CategoryService
{
    private const CACHE_KEY = 'categories.active';

    private const CACHE_TTL = 3600;

    /**
     * Active categories for filters and selects. Cached, and cleared by the Category model on every save.
     *
     * @return Collection<int, object{id: int, category_name: string}>
     */
    public function options(): Collection
    {
        $rows = Cache::memo()->remember(
            self::CACHE_KEY,
            self::CACHE_TTL,
            fn () => Category::active()
                ->orderBy('category_name')
                ->get(['id', 'category_name'])
                ->map(fn (Category $category) => $category->only(['id', 'category_name']))
                ->all()
        );

        return collect($rows)->map(fn (array $row) => (object) $row);
    }

    public static function forgetOptions(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }
}
