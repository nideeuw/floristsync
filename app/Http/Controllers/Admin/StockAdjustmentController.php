<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StockAdjustmentStoreRequest;
use App\Models\Product;
use App\Services\AuditService;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockAdjustmentController extends Controller
{
    public function __construct(private InventoryService $inventory, private AuditService $audit) {}

    public function index(Request $request): View
    {
        return view('admin.stock.adjust', [
            'products' => Product::active()->withStock()->orderBy('product_name')
                ->get(),
        ]);
    }

    public function store(StockAdjustmentStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $product = Product::findOrFail($data['product_id']);

        try {
            $this->inventory->adjust($product, (int) $data['change'], $data['notes'], $data['reason'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->audit->log('stock.adjusted', 'product', $product->id, null, ['change' => (int) $data['change'], 'reason' => $data['reason'] ?? null, 'notes' => $data['notes']]);

        return back()->with('success', "Stock adjusted for {$product->product_name}.");
    }
}
