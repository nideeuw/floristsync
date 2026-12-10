<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Services\ShiftService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    /** Without an active shift of today the page asks to open (or first close) a shift. */
    public function index(Request $request, ShiftService $shifts): View
    {
        return view('cashier.pos', [
            'shift' => $shifts->current($request->user()),
        ]);
    }
}
