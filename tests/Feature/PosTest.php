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

class PosTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $cashier;

    protected string $token;

    protected Product $product;

    protected StockService $stockService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->stockService = app(StockService::class);

        $this->tenant = Tenant::create([
            'name' => 'Supermarché Le Rocher',
            'slug' => 'le-rocher',
            'business_type' => 'supermarche',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Cadjehoun',
            'code' => 'BC01',
            'currency' => 'XOF',
            'allow_negative_stock' => false,
            'is_active' => true,
        ]);

        $this->cashier = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Caissière Aïcha',
            'email' => 'aicha@lerocher.bj',
            'phone' => '+22997000002',
            'password' => bcrypt('Secret123!'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $this->cashier->assignRole('cashier');
        $this->cashier->stores()->attach($this->store->id, ['is_default' => true]);

        $this->token = $this->cashier->createToken('pos-token')->plainTextToken;

        $category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Epicerie',
            'slug' => 'epicerie',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'category_id' => $category->id,
            'name' => 'Riz Parfumé 1kg',
            'sku' => 'RIZ-1KG',
            'purchase_price' => 700,
            'sale_price' => 1000,
            'alert_threshold' => 5,
            'status' => 'active',
        ]);
    }

    /**
     * F-CSH-01, F-CSH-02, F-CSH-03 : Ouverture, mouvements intermédiaires et clôture de caisse avec écart.
     */
    public function test_cash_session_lifecycle_and_gap_calculation(): void
    {
        // 1. Ouverture de caisse avec fond initial de 10 000 FCFA
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/cash-sessions/open', [
                'store_id' => $this->store->id,
                'opening_amount' => 10000,
                'notes' => 'Fond de caisse du matin',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.opening_amount', 10000)
            ->assertJsonPath('data.status', 'open');

        $sessionId = $response->json('data.id');

        // 2. Mouvements de caisse intermédiaires (F-CSH-03)
        // Entrée exceptionnelle (apport de petite monnaie +5 000)
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/cash-sessions/{$sessionId}/movements", [
                'type' => 'in',
                'amount' => 5000,
                'reason' => 'Apport monnaie de 500 FCFA',
            ])->assertStatus(201);

        // Sortie exceptionnelle (achat de papier rouleau caisse -2 000)
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/cash-sessions/{$sessionId}/movements", [
                'type' => 'out',
                'amount' => 2000,
                'reason' => 'Rouleaux papier thermique',
            ])->assertStatus(201);

        // 3. Clôture de caisse : théorique attendu = 10 000 + 5 000 - 2 000 = 13 000 FCFA
        // Montant réel compté dans le tiroir = 12 700 FCFA (manquant de 300 FCFA)
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/cash-sessions/{$sessionId}/close", [
                'closing_amount_cash' => 12700,
                'notes' => 'Écart de 300 FCFA sur la petite monnaie',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.theoretical_amount_cash', 13000)
            ->assertJsonPath('data.closing_amount_cash', 12700)
            ->assertJsonPath('data.cash_gap', -300);
    }

    /**
     * F-POS-01 à F-POS-05, RG-01 : Vente en espèces, calcul rendu de monnaie et DÉSTOCKAGE AUTOMATIQUE.
     */
    public function test_cash_sale_process_and_automatic_stock_deduction(): void
    {
        // 1. Initialiser le stock à 20 paquets de riz
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 20,
            type: 'purchase',
            unitCost: 700
        );
        $this->assertEquals(20, $this->stockService->getCurrentStock($this->store, $this->product));

        // 2. Ouvrir la caisse
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/cash-sessions/open', [
                'store_id' => $this->store->id,
                'opening_amount' => 5000,
            ]);

        // 3. Effectuer une vente : 3 paquets de riz @ 1000 FCFA = 3000 FCFA. Le client donne 5000 FCFA en espèces.
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 3,
                        'unit_price' => 1000,
                        'discount_amount' => 0,
                    ],
                ],
                'payment_method' => 'cash',
                'paid_amount' => 5000,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total_amount', 3000)
            ->assertJsonPath('data.paid_amount', 5000)
            ->assertJsonPath('data.change_amount', 2000); // 2000 FCFA de monnaie rendue

        // 4. VÉRIFICATION DU DÉSTOCKAGE AUTOMATIQUE (RG-01)
        // Le stock est automatiquement passé de 20 à 17 !
        $this->assertEquals(17, $this->stockService->getCurrentStock($this->store, $this->product));

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'sale',
            'quantity' => -3,
        ]);
    }

    /**
     * F-STK-08 : Blocage de la vente si stock insuffisant et stocks négatifs interdits.
     */
    public function test_sale_blocks_when_negative_stock_not_allowed(): void
    {
        // Stock actuel = 2
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 2,
            type: 'purchase'
        );

        // Tentative de vente de 5 paquets de riz
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 5,
                        'unit_price' => 1000,
                    ],
                ],
                'payment_method' => 'cash',
                'paid_amount' => 5000,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        // Le stock n'a pas bougé
        $this->assertEquals(2, $this->stockService->getCurrentStock($this->store, $this->product));
    }

    /**
     * F-POS-04, F-CRM-01, F-CRM-02 : Vente à crédit et contrôle du plafond client.
     */
    public function test_credit_sale_and_customer_debt_tracking(): void
    {
        // Approvisionner le stock
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 10,
            type: 'purchase'
        );

        // Créer un client avec un plafond de crédit de 5 000 FCFA et 4 000 FCFA de dette existante
        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Mme Tossou',
            'phone' => '+22996112233',
            'credit_limit' => 5000,
            'current_debt' => 4000,
        ]);

        // Essayer d'acheter pour 2 000 FCFA à crédit (4000 + 2000 = 6000 > 5000) => Rejet 422
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'customer_id' => $customer->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 1000],
                ],
                'payment_method' => 'credit',
                'paid_amount' => 0,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);

        // Acheter pour 1 000 FCFA à crédit (4000 + 1000 = 5000 <= 5000) => Accepté
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'customer_id' => $customer->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 1000],
                ],
                'payment_method' => 'credit',
                'paid_amount' => 0,
            ]);

        $response->assertStatus(201);

        // La dette du client a augmenté exactement de 1 000 FCFA
        $customer->refresh();
        $this->assertEquals(5000, $customer->current_debt);
    }

    /**
     * F-POS-04 : Vente par Mobile Money (MTN MoMo / Moov Money / Wave / Celtiis).
     */
    public function test_mobile_money_sale(): void
    {
        // Approvisionner le stock
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 10,
            type: 'purchase'
        );

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 1000],
                ],
                'payment_method' => 'momo_mtn',
                'paid_amount' => 2000,
                'notes' => 'TXN-MOMO-BENIN-9948271',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.payment_method', 'momo_mtn')
            ->assertJsonPath('data.total_amount', 2000);

        // Stock déduit
        $this->assertEquals(8, $this->stockService->getCurrentStock($this->store, $this->product));
    }

    /**
     * Consultation de l'historique des sessions de caisse et du détail complet (ventes, dépenses, recettes).
     */
    public function test_cash_session_history_and_detailed_consultation(): void
    {
        $this->stockService->recordMovement(
            store: $this->store,
            product: $this->product,
            quantity: 10,
            type: 'purchase',
            unitCost: 700
        );

        // 1. Ouvrir une session de caisse avec 15 000 FCFA
        $openRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/cash-sessions/open', [
                'store_id' => $this->store->id,
                'opening_amount' => 15000,
                'notes' => 'Session matin',
            ]);
        $openRes->assertStatus(201);
        $sessionId = $openRes->json('data.id');

        // 2. Effectuer une vente de 2 000 FCFA en espèces
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/sales', [
                'store_id' => $this->store->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 1000],
                ],
                'payment_method' => 'cash',
                'paid_amount' => 2000,
            ])->assertStatus(201);

        // 3. Enregistrer une recette (entrée) de 3 000 FCFA et une dépense (sortie) de 1 500 FCFA
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/cash-sessions/{$sessionId}/movements", [
                'type' => 'in',
                'amount' => 3000,
                'reason' => 'Apport caisse',
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/cash-sessions/{$sessionId}/movements", [
                'type' => 'out',
                'amount' => 1500,
                'reason' => 'Achat carburant groupe',
            ])->assertStatus(201);

        // 4. Clôturer la caisse : théorique = 15000 + 2000 + 3000 - 1500 = 18500
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/cash-sessions/{$sessionId}/close", [
                'closing_amount_cash' => 18500,
            ])->assertStatus(200);

        // 5. Consulter l'historique des caisses avec filtres et résumé
        $historyRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/cash-sessions/history?store_id={$this->store->id}&status=closed");

        $historyRes->assertStatus(200)
            ->assertJsonPath('summary.closed_count', 1)
            ->assertJsonPath('summary.total_sales_amount', 2000)
            ->assertJsonPath('summary.total_cash_in', 3000)
            ->assertJsonPath('summary.total_cash_out', 1500)
            ->assertJsonPath('data.data.0.id', $sessionId);

        // 6. Consulter le détail complet de cette session clôturée (ventes + dépenses + recettes)
        $showRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/cash-sessions/{$sessionId}");

        $showRes->assertStatus(200)
            ->assertJsonPath('data.id', $sessionId)
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonCount(2, 'data.movements')
            ->assertJsonCount(1, 'data.sales');
    }
}
