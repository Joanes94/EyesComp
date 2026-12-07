<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebtSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $cashier;

    protected string $token;

    protected Customer $customer;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->tenant = Tenant::create([
            'name' => 'Alimentation Générale Ganhi',
            'slug' => 'alimentation-ganhi',
            'business_type' => 'supermarche',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Principale',
            'code' => 'BP01',
            'currency' => 'XOF',
            'allow_negative_stock' => true,
            'is_active' => true,
        ]);

        $this->cashier = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Caissier Jean',
            'email' => 'jean@ganhi.bj',
            'phone' => '+22997112233',
            'password' => bcrypt('Password123!'),
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->cashier->assignRole('cashier');
        $this->cashier->stores()->attach($this->store->id, ['is_default' => true]);

        $this->token = $this->cashier->createToken('test-token')->plainTextToken;

        $category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boissons',
            'slug' => 'boissons',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'category_id' => $category->id,
            'name' => 'Pack Eau Possotomé',
            'sku' => 'EAU-POSSO',
            'purchase_price' => 2000,
            'sale_price' => 3000,
            'status' => 'active',
        ]);

        $this->customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Monsieur Dossou',
            'phone' => '+22995001122',
            'credit_limit' => 50000,
            'current_debt' => 0,
        ]);
    }

    /**
     * RG-08, F-CRM-02, F-CRM-03 : Remboursement partiel avec imputation FIFO sur ventes à crédit.
     */
    public function test_credit_sale_and_fifo_debt_settlement(): void
    {
        // 1. Créer 2 ventes à crédit successives
        // Vente 1 : 3 000 FCFA
        $sale1 = Sale::create([
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'customer_id' => $this->customer->id,
            'receipt_number' => 'VTE-2611-0001',
            'subtotal' => 3000,
            'total_amount' => 3000,
            'paid_amount' => 0,
            'credit_settled_amount' => 0,
            'payment_method' => 'credit',
            'status' => 'completed',
            'created_at' => now()->subDays(2),
        ]);

        // Vente 2 : 5 000 FCFA
        $sale2 = Sale::create([
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'customer_id' => $this->customer->id,
            'receipt_number' => 'VTE-2611-0002',
            'subtotal' => 5000,
            'total_amount' => 5000,
            'paid_amount' => 0,
            'credit_settled_amount' => 0,
            'payment_method' => 'credit',
            'status' => 'completed',
            'created_at' => now()->subDay(),
        ]);

        // La dette totale est de 8 000 FCFA
        $this->customer->update(['current_debt' => 8000]);

        // 2. Ouvrir une session de caisse
        $sessionRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/cash-sessions/open', [
                'store_id' => $this->store->id,
                'opening_amount' => 10000,
            ]);
        $sessionRes->assertStatus(201);
        $sessionId = $sessionRes->json('data.id');

        // 3. Remboursement de 4 000 FCFA en espèces
        $repayRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/customers/{$this->customer->id}/settle-debt", [
                'amount' => 4000,
                'payment_method' => 'cash',
                'cash_session_id' => $sessionId,
                'notes' => 'Acompte versé par le client',
            ]);

        $repayRes->assertStatus(201)
            ->assertJsonPath('data.amount', 4000)
            ->assertJsonPath('data.payment_method', 'cash');

        // Vérification du solde résiduel de dette client : 8000 - 4000 = 4000 FCFA
        $this->assertEquals(4000, $this->customer->fresh()->current_debt);

        // Vérification de l'imputation FIFO (RG-08) :
        // Vente 1 (la plus ancienne, 3000 FCFA) doit être soldée à 100% (3000 FCFA)
        $this->assertEquals(3000, $sale1->fresh()->credit_settled_amount);

        // Vente 2 doit avoir reçu le reliquat (4000 - 3000 = 1000 FCFA)
        $this->assertEquals(1000, $sale2->fresh()->credit_settled_amount);

        // Vérification de l'impact en caisse : le solde théorique de caisse a augmenté de 4000 FCFA
        $sessionCheck = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/cash-sessions/current?store_id={$this->store->id}");

        $sessionCheck->assertStatus(200);
        // Fond initial (10 000) + Remboursement (4 000) = 14 000 FCFA
        $this->assertEquals(14000, $sessionCheck->json('data.theoretical_cash'));
    }

    /**
     * Le remboursement est bloqué si le montant dépasse la dette actuelle.
     */
    public function test_debt_settlement_fails_if_amount_exceeds_debt(): void
    {
        $this->customer->update(['current_debt' => 2000]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/customers/{$this->customer->id}/settle-debt", [
                'amount' => 5000,
                'payment_method' => 'cash',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    /**
     * Consultation de l'historique de dettes et paiements d'un client.
     */
    public function test_debt_history_endpoint(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/customers/{$this->customer->id}/debt-history");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'customer',
                    'credit_sales',
                    'payments',
                ],
            ]);
    }
}
