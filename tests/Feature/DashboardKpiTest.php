<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardKpiTest extends TestCase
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
            'name' => 'EyesComp Retail',
            'slug' => 'eyescomp-retail',
            'business_type' => 'supermarche',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Haie Vive',
            'code' => 'BHV1',
            'currency' => 'XOF',
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Propriétaire Boss',
            'email' => 'boss@eyescomp.bj',
            'phone' => '+22997000001',
            'password' => bcrypt('Secret123!'),
            'role' => 'owner',
            'is_active' => true,
        ]);
        $this->owner->assignRole('owner');
        $this->owner->stores()->attach($this->store->id, ['is_default' => true]);
        $this->ownerToken = $this->owner->createToken('owner-token')->plainTextToken;

        $this->cashier = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Caissier Luc',
            'email' => 'luc@eyescomp.bj',
            'phone' => '+22997000002',
            'password' => bcrypt('Secret123!'),
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->cashier->assignRole('cashier');
        $this->cashier->stores()->attach($this->store->id, ['is_default' => true]);
        $this->cashierToken = $this->cashier->createToken('cashier-token')->plainTextToken;

        $category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boissons',
            'slug' => 'boissons',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'category_id' => $category->id,
            'name' => 'Jus Ananas 1L',
            'sku' => 'JUS-1L',
            'purchase_price' => 600,
            'sale_price' => 1000,
            'alert_threshold' => 15,
            'status' => 'active',
        ]);

        // Stock actuel = 10 unités (< seuil 15 => en alerte stock bas)
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 10,
            type: 'purchase',
            unitCost: 600
        );
    }

    /**
     * Vérifier les statistiques journalières, hebdomadaires, mensuelles, annuelles et générales du propriétaire.
     */
    public function test_owner_dashboard_returns_multi_period_kpis_and_snapshot(): void
    {
        $session = CashSession::create([
            'store_id' => $this->store->id,
            'user_id' => $this->owner->id,
            'opening_amount' => 10000,
            'total_sales_amount' => 5000,
            'total_cash_sales' => 5000,
            'total_cash_out' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        CashMovement::create([
            'cash_session_id' => $session->id,
            'user_id' => $this->owner->id,
            'type' => 'out',
            'amount' => 1000,
            'reason' => 'Frais livraison',
        ]);

        // 1. Vente d'aujourd'hui : 5 x 1000 = 5000 FCFA (coût = 3000 => marge = 2000 FCFA)
        $todaySale = Sale::create([
            'store_id' => $this->store->id,
            'user_id' => $this->owner->id,
            'cash_session_id' => $session->id,
            'receipt_number' => 'BHV1-TODAY-001',
            'subtotal' => 5000,
            'total_amount' => 5000,
            'paid_amount' => 5000,
            'payment_method' => 'cash',
            'status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $todaySale->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 1000,
            'unit_cost' => 600,
            'subtotal' => 5000,
            'total_price' => 5000,
        ]);

        SalePayment::create([
            'sale_id' => $todaySale->id,
            'cash_session_id' => $session->id,
            'payment_method' => 'cash',
            'amount' => 5000,
        ]);

        // 2. Vente de l'année passée (pour tester la séparation annuelle vs générale)
        $oldSale = Sale::create([
            'store_id' => $this->store->id,
            'user_id' => $this->owner->id,
            'receipt_number' => 'BHV1-OLD-001',
            'subtotal' => 20000,
            'total_amount' => 20000,
            'paid_amount' => 20000,
            'payment_method' => 'momo_mtn',
            'status' => 'completed',
        ]);
        $oldSale->forceFill([
            'created_at' => now()->subYear(),
            'updated_at' => now()->subYear(),
        ])->saveQuietly();

        SaleItem::create([
            'sale_id' => $oldSale->id,
            'product_id' => $this->product->id,
            'quantity' => 20,
            'unit_price' => 1000,
            'unit_cost' => 600,
            'subtotal' => 20000,
            'total_price' => 20000,
        ]);

        // 3. Client avec dette et remboursement aujourd'hui
        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Client Fidèle',
            'phone' => '+22995000001',
            'credit_limit' => 50000,
            'current_debt' => 12000,
        ]);

        CustomerPayment::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'user_id' => $this->owner->id,
            'payment_number' => 'REMB-TEST-001',
            'amount' => 3000,
            'payment_method' => 'cash',
        ]);

        // 4. Fournisseur & Achat aujourd'hui
        $supplier = Supplier::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Fournisseur Grossiste',
            'current_debt' => 15000,
        ]);

        Purchase::create([
            'tenant_id' => $this->tenant->id,
            'store_id' => $this->store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $this->owner->id,
            'purchase_number' => 'ACH-TEST-001',
            'status' => 'received',
            'total_amount' => 25000,
            'paid_amount' => 10000,
            'payment_status' => 'partial',
        ]);

        // Appel API KPI pour le propriétaire (période 'day')
        $res = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->getJson('/api/dashboard/kpis?period=day');

        $res->assertStatus(200)
            ->assertJsonPath('data.can_view_margins', true)
            // Journalière
            ->assertJsonPath('data.periods.day.revenue', 5000)
            ->assertJsonPath('data.periods.day.tickets_count', 1)
            ->assertJsonPath('data.periods.day.gross_margin', 2000)
            ->assertJsonPath('data.periods.day.cash_expenses', 1000)
            ->assertJsonPath('data.periods.day.debt_collections', 3000)
            ->assertJsonPath('data.periods.day.purchases_total', 25000)
            // Annuelle (ne doit pas inclure la vente de l'année passée)
            ->assertJsonPath('data.periods.year.revenue', 5000)
            // Générale (inclut tout : 5000 + 20000 = 25000)
            ->assertJsonPath('data.periods.all.revenue', 25000)
            ->assertJsonPath('data.periods.all.tickets_count', 2)
            ->assertJsonPath('data.periods.all.gross_margin', 10000)
            // Instantané global
            ->assertJsonPath('data.global_snapshot.open_sessions_count', 1)
            ->assertJsonPath('data.global_snapshot.open_sessions_theoretical_cash', 14000) // 10000 + 5000 - 1000
            ->assertJsonPath('data.global_snapshot.stock_valuation_cost', 6000) // 10 * 600
            ->assertJsonPath('data.global_snapshot.stock_valuation_sale', 10000) // 10 * 1000
            ->assertJsonPath('data.global_snapshot.low_stock_count', 1)
            ->assertJsonPath('data.global_snapshot.total_customer_debt', 12000)
            ->assertJsonPath('data.global_snapshot.total_supplier_debt', 15000);
    }

    /**
     * Vérifier qu'un caissier ne reçoit pas les données sensibles de marge et valeur d'achat.
     */
    public function test_cashier_cannot_view_margins_or_cost_valuation(): void
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$this->cashierToken)
            ->getJson('/api/dashboard/kpis?period=month');

        $res->assertStatus(200)
            ->assertJsonPath('data.can_view_margins', false)
            ->assertJsonPath('data.periods.month.gross_margin', null)
            ->assertJsonPath('data.global_snapshot.stock_valuation_cost', null);
    }
}
