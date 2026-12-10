<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\DashboardService;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PageSpeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_categories_follow_every_change(): void
    {
        $names = fn () => app(CategoryService::class)->options()->pluck('category_name')->all();

        $category = Category::create(['category_name' => 'Roses']);
        $this->assertSame(['Roses'], $names());

        $category->update(['category_name' => 'Tulips']);
        $this->assertSame(['Tulips'], $names());

        $category->update(['is_active' => false]);
        $this->assertSame([], $names());
    }

    public function test_totals_use_only_the_latest_payment_of_an_order(): void
    {
        $order = $this->onlineOrder(120000, 20000);
        $this->payment($order, 'qris', 'expire');
        $this->payment($order, 'bank_transfer', 'settlement');
        $this->onlineOrder(50000, 0);

        $share = app(ReportService::class)->paymentMethodShare(today(), today()->endOfDay())->keyBy('label');

        $this->assertSame(['BANK TRANSFER', 'UNKNOWN'], $share->keys()->sort()->values()->all());
        $this->assertSame(1, $share['BANK TRANSFER']['orders']);
        $this->assertSame(100000, $share['BANK TRANSFER']['revenue']);

        $summary = app(DashboardService::class)->orderSummary();

        $this->assertStringContainsString('"settlement":1', json_encode($summary));
        $this->assertStringContainsString('"unknown":1', json_encode($summary));
    }

    public function test_foreign_keys_used_by_lists_are_indexed(): void
    {
        $this->assertTrue(Schema::hasIndex('payments', ['transaction_id', 'id']));
        $this->assertTrue(Schema::hasIndex('transaction_details', ['transaction_id']));
        $this->assertTrue(Schema::hasIndex('transactions', ['shift_id']));
    }

    private function onlineOrder(int $total, int $shipping): Transaction
    {
        return Transaction::create([
            'user_id' => User::factory()->create([
                'role_id' => Role::firstOrCreate(['role_name' => Role::MEMBER])->id,
            ])->id,
            'transaction_type' => Transaction::TYPE_ONLINE,
            'status' => Transaction::PROCESSING,
            'total' => $total,
            'shipping_cost' => $shipping,
        ]);
    }

    private function payment(Transaction $order, string $method, string $status): void
    {
        Payment::create([
            'transaction_id' => $order->id,
            'payment_method' => $method,
            'payment_status' => $status,
            'amount' => $order->total,
            'payment_date' => now(),
        ]);
    }
}
