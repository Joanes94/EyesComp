<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $manager;

    protected string $token;

    protected Supplier $supplier;

    protected Product $product;

    protected StockService $stockService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->stockService = app(StockService::class);

        $this->tenant = Tenant::create([
            'name' => 'Quincaillerie Moderne',
            'slug' => 'quincaillerie-moderne',
            'business_type' => 'quincaillerie',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Dépôt Central',
            'code' => 'DC01',
            'currency' => 'XOF',
            'allow_negative_stock' => false,
            'is_active' => true,
        ]);

        $this->manager = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Gérant Kodjo',
            'email' => 'kodjo@quincaillerie.bj',
            'phone' => '+22997554433',
            'password' => bcrypt('Password123!'),
            'role' => 'manager',
            'is_active' => true,
        ]);
        $this->manager->assignRole('manager');
        $this->manager->stores()->attach($this->store->id, ['is_default' => true]);

        $this->token = $this->manager->createToken('test-token')->plainTextToken;

        $this->supplier = Supplier::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Ciments du Bénin (SCB)',
            'contact_person' => 'Service Commercial',
            'phone' => '+22921300000',
            'current_debt' => 0,
        ]);

        $category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Matériaux de Construction',
            'slug' => 'materiaux',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'category_id' => $category->id,
            'name' => 'Sac de Ciment 50kg CPJ 35',
            'sku' => 'CIM-50KG',
            'purchase_price' => 5000, // Coût unitaire initial
            'sale_price' => 6000,
            'status' => 'active',
        ]);
    }

    /**
     * F-PUR-02, F-PUR-03, RG-01, RG-02 :
     * Achat reçu avec entrée automatique en stock et calcul dynamique du CMUP.
     */
    public function test_purchase_reception_updates_stock_and_cmup(): void
    {
        // 1. Initialiser un stock existant : 10 sacs à 5 000 FCFA
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 10,
            type: 'adjustment',
            unitCost: 5000,
            reason: 'autre',
            notes: 'Stock initial'
        );

        $this->assertEquals(10, $this->stockService->getCurrentStock($this->store, $this->product));
        $this->assertEquals(5000, $this->product->fresh()->purchase_price);

        // 2. Réception d'un nouvel approvisionnement : 10 sacs achetés à 7 000 FCFA
        // Formule CMUP : ((10 * 5000) + (10 * 7000)) / (10 + 10) = (50 000 + 70 000) / 20 = 120 000 / 20 = 6 000 FCFA
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/purchases', [
                'store_id' => $this->store->id,
                'supplier_id' => $this->supplier->id,
                'status' => 'received',
                'paid_amount' => 70000,
                'payment_method' => 'cash',
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 10,
                        'unit_cost' => 7000,
                    ],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.total_amount', 70000)
            ->assertJsonPath('data.status', 'received');

        // Vérification du nouveau stock (RG-01) : 10 + 10 = 20 sacs
        $this->assertEquals(20, $this->stockService->getCurrentStock($this->store, $this->product));

        // Vérification du nouveau CMUP calculé (RG-02) : 6 000 FCFA
        $this->assertEquals(6000, $this->product->fresh()->purchase_price);
    }

    /**
     * Un achat avec solde impayé incrémente la dette envers le fournisseur.
     */
    public function test_credit_purchase_increments_supplier_debt(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/purchases', [
                'store_id' => $this->store->id,
                'supplier_id' => $this->supplier->id,
                'status' => 'received',
                'paid_amount' => 20000, // Acompte payé
                'payment_method' => 'cash',
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 10,
                        'unit_cost' => 5000, // Total = 50 000 FCFA
                    ],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.total_amount', 50000)
            ->assertJsonPath('data.paid_amount', 20000)
            ->assertJsonPath('data.payment_status', 'partial');

        // La dette fournisseur augmente de 50 000 - 20 000 = 30 000 FCFA
        $this->assertEquals(30000, $this->supplier->fresh()->current_debt);
    }

    /**
     * Bon de commande créé en 'ordered', puis réceptionné plus tard.
     */
    public function test_order_then_receive_purchase(): void
    {
        // 1. Commande en statut 'ordered'
        $orderRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/purchases', [
                'store_id' => $this->store->id,
                'supplier_id' => $this->supplier->id,
                'status' => 'ordered',
                'paid_amount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 5,
                        'unit_cost' => 5000,
                    ],
                ],
            ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('data.status', 'ordered');
        $purchaseId = $orderRes->json('data.id');

        // Le stock n'a pas encore changé
        $this->assertEquals(0, $this->stockService->getCurrentStock($this->store, $this->product));

        // 2. Réception ultérieure de la commande
        $receiveRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/purchases/{$purchaseId}/receive");

        $receiveRes->assertStatus(200)
            ->assertJsonPath('data.status', 'received');

        // Le stock est désormais incrémenté de 5 sacs
        $this->assertEquals(5, $this->stockService->getCurrentStock($this->store, $this->product));
    }
}
