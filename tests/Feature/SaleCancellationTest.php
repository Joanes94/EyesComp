<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $owner;

    protected User $cashier;

    protected string $ownerToken;

    protected string $cashierToken;

    protected Product $product;

    protected StockService $stockService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->stockService = app(StockService::class);

        $this->tenant = Tenant::create([
            'name' => 'Quincaillerie Test RG-04',
            'slug' => 'test-rg04',
            'business_type' => 'quincaillerie',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Centrale',
            'code' => 'BC01',
            'currency' => 'XOF',
            'allow_negative_stock' => false,
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Propriétaire',
            'email' => 'owner@rg04.bj',
            'phone' => '+22997000010',
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
        ]);
        $this->owner->assignRole('owner');
        $this->owner->stores()->attach($this->store->id, ['is_default' => true]);
        $this->ownerToken = $this->owner->createToken('owner')->plainTextToken;

        $this->cashier = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Caissier',
            'email' => 'cashier@rg04.bj',
            'phone' => '+22997000011',
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
        ]);
        $this->cashier->assignRole('cashier');
        $this->cashier->stores()->attach($this->store->id, ['is_default' => true]);
        $this->cashierToken = $this->cashier->createToken('cashier')->plainTextToken;

        $category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Outillage',
            'slug' => 'outillage',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'category_id' => $category->id,
            'name' => 'Marteau',
            'sku' => 'MRT-01',
            'purchase_price' => 2000,
            'sale_price' => 3500,
            'status' => 'active',
        ]);

        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 10,
            type: 'purchase',
            unitCost: 2000
        );
    }

    /**
     * RG-04 : L'annulation d'une vente en espèces restaure le stock et génère une sortie de caisse.
     */
    public function test_owner_can_cancel_cash_sale_with_stock_and_cash_reversal(): void
    {
        // 1. Ouvrir la caisse avec 5 000 FCFA
        $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/cash-sessions/open', [
                'store_id' => $this->store->id,
                'opening_amount' => 5000,
            ])->assertStatus(201);

        // 2. Vendre 3 marteaux = 10 500 FCFA (stock passe de 10 à 7)
        $saleRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 3, 'unit_price' => 3500],
                ],
                'payment_method' => 'cash',
                'paid_amount' => 10500,
            ]);
        $saleRes->assertStatus(201);
        $saleId = $saleRes->json('data.id');

        $this->assertEquals(7, $this->stockService->getCurrentStock($this->store, $this->product));

        // 3. Le propriétaire annule la vente avec un motif obligatoire
        $cancelRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson("/api/sales/{$saleId}/cancel", [
                'reason' => 'Erreur de caisse client',
            ]);

        $cancelRes->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Erreur de caisse client');

        // Le stock est immédiatement revenu à 10 !
        $this->assertEquals(10, $this->stockService->getCurrentStock($this->store, $this->product));

        // Le mouvement 'return' a bien été tracé
        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'return',
            'quantity' => 3,
        ]);

        // La caisse théorique est revenue au fond initial (5 000 + 10 500 - 10 500 = 5 000 FCFA)
        $sessionCheck = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->getJson("/api/cash-sessions/current?store_id={$this->store->id}");
        $this->assertEquals(5000, $sessionCheck->json('data.theoretical_cash'));
    }

    /**
     * RG-04 : L'annulation d'une vente à crédit décrémente la dette du client.
     */
    public function test_cancelling_credit_sale_reverses_customer_debt(): void
    {
        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Client Crédit',
            'phone' => '+22995000099',
            'credit_limit' => 50000,
            'current_debt' => 0,
        ]);

        $saleRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'customer_id' => $customer->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 3500],
                ],
                'payment_method' => 'credit',
                'paid_amount' => 0,
            ]);
        $saleRes->assertStatus(201);
        $saleId = $saleRes->json('data.id');

        $this->assertEquals(7000, $customer->fresh()->current_debt);

        $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson("/api/sales/{$saleId}/cancel", [
                'reason' => 'Client a retourné les articles',
            ])->assertStatus(200);

        $this->assertEquals(0, $customer->fresh()->current_debt);
        $this->assertEquals(10, $this->stockService->getCurrentStock($this->store, $this->product));
    }

    /**
     * Un simple caissier n'a pas la permission d'annuler une vente (403).
     */
    public function test_cashier_cannot_cancel_sale(): void
    {
        $saleRes = $this->withHeader('Authorization', 'Bearer '.$this->cashierToken)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 3500],
                ],
                'payment_method' => 'cash',
                'paid_amount' => 3500,
            ]);
        $saleRes->assertStatus(201);
        $saleId = $saleRes->json('data.id');

        $this->withHeader('Authorization', 'Bearer '.$this->cashierToken)
            ->postJson("/api/sales/{$saleId}/cancel", [
                'reason' => 'Tentative non autorisée',
            ])->assertStatus(403);
    }
}
