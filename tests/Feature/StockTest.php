<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $owner;

    protected string $token;

    protected Category $category;

    protected Product $product;

    protected StockService $stockService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->stockService = app(StockService::class);

        $this->tenant = Tenant::create([
            'name' => 'Épicerie Bon Berger',
            'slug' => 'bon-berger',
            'business_type' => 'alimentation',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Principale',
            'code' => 'BP01',
            'currency' => 'XOF',
            'allow_negative_stock' => false,
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Gérant Test',
            'email' => 'gerant@bonberger.bj',
            'phone' => '+22997000001',
            'password' => bcrypt('Secret123!'),
            'role' => 'owner',
            'is_active' => true,
        ]);

        $this->owner->assignRole('owner');
        $this->owner->stores()->attach($this->store->id, ['is_default' => true]);

        $this->token = $this->owner->createToken('test-token')->plainTextToken;

        $this->category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boissons',
            'slug' => 'boissons',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'category_id' => $this->category->id,
            'name' => 'Coca Cola 33cl',
            'sku' => 'COCA-33',
            'purchase_price' => 350,
            'sale_price' => 500,
            'alert_threshold' => 10,
            'status' => 'active',
        ]);
    }

    /**
     * RG-01: Le stock est la somme des mouvements signés.
     */
    public function test_stock_is_strictly_the_sum_of_signed_movements(): void
    {
        // Initialement le stock est 0
        $this->assertEquals(0, $this->stockService->getCurrentStock($this->store, $this->product));

        // Entrée achat (+50)
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 50,
            type: 'purchase',
            unitCost: 350
        );
        $this->assertEquals(50, $this->stockService->getCurrentStock($this->store, $this->product));

        // Sortie vente (-15)
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: -15,
            type: 'sale',
            unitCost: 350
        );
        $this->assertEquals(35, $this->stockService->getCurrentStock($this->store, $this->product));
    }

    /**
     * F-STK-03: Ajustement manuel de stock avec motif obligatoire.
     */
    public function test_manual_adjustment_requires_valid_reason_and_records_movement(): void
    {
        // 1. Initialiser du stock
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 20,
            type: 'purchase',
            unitCost: 350
        );

        // 2. Tenter un ajustement sans motif => Erreur 422
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/stock/adjust', [
                'store_id' => $this->store->id,
                'product_id' => $this->product->id,
                'quantity' => 2,
                'direction' => 'out',
                // 'reason' manquant
            ]);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        // 3. Tenter un ajustement avec un motif invalide => Erreur 422
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/stock/adjust', [
                'store_id' => $this->store->id,
                'product_id' => $this->product->id,
                'quantity' => 2,
                'direction' => 'out',
                'reason' => 'envie_du_chef',
            ]);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        // 4. Ajustement valide avec motif 'casse' (2 bouteilles cassées)
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/stock/adjust', [
                'store_id' => $this->store->id,
                'product_id' => $this->product->id,
                'quantity' => 2,
                'direction' => 'out',
                'reason' => 'casse',
                'notes' => 'Bouteilles tombées du rayon',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.new_stock', 18);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'adjustment',
            'quantity' => -2,
            'reason' => 'casse',
            'notes' => 'Bouteilles tombées du rayon',
        ]);
    }

    /**
     * F-STK-08: Blocage et autorisation du stock négatif selon configuration de la boutique.
     */
    public function test_negative_stock_prohibition_and_authorization(): void
    {
        // 1. Boutique avec allow_negative_stock = false
        $this->assertFalse($this->store->allow_negative_stock);

        // On a 5 en stock
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 5,
            type: 'purchase'
        );

        // Essai de retirer 8 => rejeté avec 422
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/stock/adjust', [
                'store_id' => $this->store->id,
                'product_id' => $this->product->id,
                'quantity' => 8,
                'direction' => 'out',
                'reason' => 'perte',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        // 2. Activer allow_negative_stock = true sur la boutique
        $this->store->update(['allow_negative_stock' => true]);

        // Retirer 8 => accepté, nouveau stock = -3
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/stock/adjust', [
                'store_id' => $this->store->id,
                'product_id' => $this->product->id,
                'quantity' => 8,
                'direction' => 'out',
                'reason' => 'perte',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.new_stock', -3);

        $this->assertEquals(-3, $this->stockService->getCurrentStock($this->store, $this->product));
    }

    /**
     * F-STK-04: Alertes de stock bas en temps réel.
     */
    public function test_low_stock_alerts(): void
    {
        // Le seuil d'alerte du produit est 10
        $this->assertEquals(10, $this->product->alert_threshold);

        // On ajoute 25 en stock (pas d'alerte)
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 25,
            type: 'purchase'
        );

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/stock/alerts?store_id={$this->store->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.count', 0);

        // On sort 20 unités (reste 5 <= 10) => Alerte déclenchée
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: -20,
            type: 'sale'
        );

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/stock/alerts?store_id={$this->store->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.items.0.product_id', $this->product->id)
            ->assertJsonPath('data.items.0.current_stock', 5)
            ->assertJsonPath('data.items.0.deficit', 5);
    }

    /**
     * F-STK-05: Session d'inventaire physique, calcul d'écarts et réconciliation automatique.
     */
    public function test_physical_inventory_session_and_automatic_reconciliation(): void
    {
        // 1. Initialiser le stock à 50
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 50,
            type: 'purchase',
            unitCost: 350
        );

        // 2. Démarrer une session d'inventaire
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/inventories', [
                'store_id' => $this->store->id,
                'notes' => 'Inventaire fin de mois',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $inventoryId = $response->json('data.id');
        $inventory = Inventory::with('lines')->find($inventoryId);

        $this->assertNotNull($inventory);
        $this->assertEquals('in_progress', $inventory->status);
        $this->assertCount(1, $inventory->lines);

        $line = $inventory->lines->first();
        $this->assertEquals(50, $line->theoretical_quantity);

        // 3. Mettre à jour la quantité comptée : trouvé 45 unités réelles (écart = -5)
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/inventories/{$inventoryId}/lines/{$line->id}", [
                'counted_quantity' => 45,
                'notes' => '5 canettes endommagées non comptabilisées',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.counted_quantity', 45)
            ->assertJsonPath('data.gap', -5)
            ->assertJsonPath('data.gap_value', -1750); // -5 * 350 FCFA

        // Avant clôture, le stock en base est toujours à 50
        $this->assertEquals(50, $this->stockService->getCurrentStock($this->store, $this->product));

        // 4. Clôturer et valider l'inventaire
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/inventories/{$inventoryId}/complete");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.total_items_counted', 45)
            ->assertJsonPath('data.total_gap_value', -1750);

        // Après clôture, le mouvement de régularisation a été créé automatiquement !
        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'inventory',
            'quantity' => -5,
            'reference_type' => 'inventory',
            'reference_id' => $inventoryId,
        ]);

        // Le nouveau stock réel dans EyesComp est exactement 45 !
        $this->assertEquals(45, $this->stockService->getCurrentStock($this->store, $this->product));
    }
}
