<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Http\Request;

trait PaginatesWithCap
{
    /** Largest page size any v1 list endpoint will return. */
    protected const MAX_PER_PAGE = 50;

    /** Page size from ?per_page (already validated as an integer >= 1), never above the cap. */
    protected function perPage(Request $request, int $default = 15): int
    {
        return min(max($request->integer('per_page', $default), 1), self::MAX_PER_PAGE);
    }
}
