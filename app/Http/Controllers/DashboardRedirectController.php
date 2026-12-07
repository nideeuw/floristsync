<?php

namespace App\Http\Controllers;

use App\Services\AreaHomeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardRedirectController
{
    public function __invoke(Request $request, AreaHomeService $home): RedirectResponse
    {
        return redirect()->route($home->routeFor($request->user()));
    }
}
