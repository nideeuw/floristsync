<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithApiTokens;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class ProductsApiTest extends TestCase
{
    use InteractsWithApiTokens;
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    private const ITEM_KEYS = ['id', 'name', 'description', 'price', 'weight_gram', 'image_url', 'category', 'stock'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
    }

    private function token(string $role = Role::MEMBER): string
    {
        return $this->tokenFor($this->userForRole($role));
    }

    public function test_list_needs_a_token(): void
    {
        $this->api('GET', '/api/v1/products')->assertUnauthorized();
    }

    public function test_list_needs_the_catalog_ability(): void
    {
        $token = $this->tokenWithoutAbility($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/products', $token)->assertForbidden();
    }

    public function test_list_rejects_bad_input(): void
    {
        $token = $this->token();

        $this->api('GET', '/api/v1/products?per_page=abc', $token)
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->api('GET', '/api/v1/products?per_page=0', $token)
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->api('GET', '/api/v1/products?category_id=abc', $token)
            ->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->api('GET', '/api/v1/products?search='.str_repeat('a', 101), $token)
            ->assertStatus(422)->assertJsonValidationErrors('search');
    }

    public function test_list_returns_the_exact_keys_and_only_available_products(): void
    {
        $category = Category::factory()->create();
        $shown = Product::factory()->create(['category_id' => $category->id, 'product_name' => 'Rose Bouquet', 'stock' => 7]);
        Product::factory()->create(['status' => Product::STATUS_UNAVAILABLE]);
        Product::factory()->create(['is_active' => false]);

        $response = $this->api('GET', '/api/v1/products', $this->token())->assertOk();

        $response->assertJsonStructure([
            'data',
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'from', 'last_page', 'path', 'per_page', 'to', 'total'],
        ]);
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertKeys(self::ITEM_KEYS, $response->json('data.0'));
        $this->assertKeys(['id', 'name'], $response->json('data.0.category'));
        $this->assertSame($shown->id, $response->json('data.0.id'));
        $this->assertSame('Rose Bouquet', $response->json('data.0.name'));
        $this->assertSame(7, $response->json('data.0.stock'));
    }

    public function test_list_filters_come_from_the_whitelist_only(): void
    {
        Product::factory()->create(['product_name' => 'Pink Tulip']);
        Product::factory()->create(['product_name' => 'Red Rose']);
        $token = $this->token();

        $this->assertSame(1, $this->api('GET', '/api/v1/products?search=tulip', $token)->assertOk()->json('meta.total'));
        // Unknown filters are ignored, not applied to the query.
        $this->assertSame(2, $this->api('GET', '/api/v1/products?price=1&is_active=0', $token)->assertOk()->json('meta.total'));
    }

    public function test_per_page_is_capped_at_fifty(): void
    {
        Product::factory()->count(3)->create();

        $this->api('GET', '/api/v1/products?per_page=500', $this->token())
            ->assertOk()
            ->assertJsonPath('meta.per_page', 50);
    }

    public function test_detail_needs_a_token(): void
    {
        $product = Product::factory()->create();

        $this->api('GET', '/api/v1/products/'.$product->id)->assertUnauthorized();
    }

    public function test_detail_needs_the_catalog_ability(): void
    {
        $product = Product::factory()->create();
        $token = $this->tokenWithoutAbility($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/products/'.$product->id, $token)->assertForbidden();
    }

    public function test_detail_returns_404_for_missing_unavailable_and_non_numeric_ids(): void
    {
        $unavailable = Product::factory()->create(['status' => Product::STATUS_UNAVAILABLE]);
        $token = $this->token();

        $this->api('GET', '/api/v1/products/999999', $token)->assertNotFound();
        $this->api('GET', '/api/v1/products/'.$unavailable->id, $token)->assertNotFound();
        $this->api('GET', '/api/v1/products/abc', $token)->assertNotFound();
    }

    public function test_detail_returns_the_exact_keys(): void
    {
        $product = Product::factory()->create(['stock' => 4]);

        $response = $this->api('GET', '/api/v1/products/'.$product->id, $this->token())->assertOk();

        $this->assertKeys(['data'], $response->json());
        $this->assertKeys(self::ITEM_KEYS, $response->json('data'));
        $this->assertSame($product->id, $response->json('data.id'));
        $this->assertSame(4, $response->json('data.stock'));
    }

    public function test_every_role_can_read_the_catalog(): void
    {
        foreach ([Role::MEMBER, Role::ADMIN_ORDER, Role::ADMIN_INVENTORY, Role::CASHIER, Role::OWNER] as $role) {
            $this->api('GET', '/api/v1/products', $this->token($role))->assertOk();
        }
    }
}
