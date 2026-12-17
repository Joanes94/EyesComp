<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamAndStoreTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $owner;

    protected string $ownerToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->tenant = Tenant::create([
            'name' => 'Quincaillerie Ste Trinité',
            'slug' => 'ste-trinite',
            'business_type' => 'quincaillerie',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Principale',
            'code' => 'BOUTIQUE-01',
            'currency' => 'XOF',
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Jean Propriétaire',
            'email' => 'owner@trinite.bj',
            'phone' => '+22997000000',
            'password' => bcrypt('OwnerPass123!'),
            'status' => 'active',
        ]);
        $this->owner->assignRole('owner');
        $this->owner->stores()->attach($this->store->id, ['is_default' => true]);

        $this->ownerToken = $this->owner->createToken('owner-token')->plainTextToken;
    }

    /**
     * Le propriétaire enregistre un caissier et un magasinier ;
     * ils peuvent ensuite se connecter par email/mot de passe OU par code PIN.
     */
    public function test_owner_creates_cashier_and_stock_keeper_who_can_login_via_email_or_pin(): void
    {
        // 1. Création d'un caissier avec email, mot de passe et code PIN
        $cashierRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/users', [
                'name' => 'Aïcha Caissière',
                'email' => 'aicha@trinite.bj',
                'phone' => '+22996111111',
                'password' => 'Caissier123',
                'pin_code' => '2468',
                'role' => 'cashier',
                'store_ids' => [$this->store->id],
                'default_store_id' => $this->store->id,
            ]);

        $cashierRes->assertStatus(201)
            ->assertJsonPath('data.name', 'Aïcha Caissière')
            ->assertJsonPath('data.has_pin', true)
            ->assertJsonPath('data.roles.0.name', 'cashier');

        // 2. Création d'un magasinier avec email, mot de passe et code PIN
        $keeperRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/users', [
                'name' => 'Koffi Magasinier',
                'email' => 'koffi@trinite.bj',
                'phone' => '+22996222222',
                'password' => 'Magasinier123',
                'pin_code' => '1357',
                'role' => 'stock_keeper',
                'store_ids' => [$this->store->id],
                'default_store_id' => $this->store->id,
            ]);

        $keeperRes->assertStatus(201)
            ->assertJsonPath('data.roles.0.name', 'stock_keeper');

        // 3. Connexion du caissier par Email + Mot de passe
        $loginEmailRes = $this->postJson('/api/auth/login', [
            'login' => 'aicha@trinite.bj',
            'password' => 'Caissier123',
        ]);
        $loginEmailRes->assertStatus(200)
            ->assertJsonPath('user.name', 'Aïcha Caissière')
            ->assertJsonPath('current_store.id', $this->store->id);

        // 4. Connexion du caissier par Email + Code PIN
        $pinEmailRes = $this->postJson('/api/auth/pin-login', [
            'login' => 'aicha@trinite.bj',
            'pin_code' => '2468',
        ]);
        $pinEmailRes->assertStatus(200)
            ->assertJsonPath('user.name', 'Aïcha Caissière')
            ->assertJsonPath('current_store.id', $this->store->id);

        // 5. Connexion du magasinier par Code Boutique + Code PIN
        $pinStoreCodeRes = $this->postJson('/api/auth/pin-login', [
            'store_code' => 'BOUTIQUE-01',
            'pin_code' => '1357',
        ]);
        $pinStoreCodeRes->assertStatus(200)
            ->assertJsonPath('user.name', 'Koffi Magasinier');

        // 6. Désactiver le magasinier => ses connexions doivent être refusées (403)
        $keeperId = $keeperRes->json('data.id');
        $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->putJson("/api/users/{$keeperId}", [
                'name' => 'Koffi Magasinier',
                'email' => 'koffi@trinite.bj',
                'phone' => '+22996222222',
                'status' => 'inactive',
            ])->assertStatus(200);

        $this->postJson('/api/auth/login', [
            'login' => 'koffi@trinite.bj',
            'password' => 'Magasinier123',
        ])->assertStatus(403);

        $this->postJson('/api/auth/pin-login', [
            'login' => 'koffi@trinite.bj',
            'pin_code' => '1357',
        ])->assertStatus(403);
    }

    /**
     * Création d'une deuxième boutique et bascule de boutique active.
     */
    public function test_owner_can_create_and_switch_stores(): void
    {
        $createRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/stores', [
                'name' => 'Quincaillerie Annexe Akpakpa',
                'code' => 'AKP-02',
                'address' => 'Akpakpa, Cotonou',
                'allow_negative_stock' => false,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.code', 'AKP-02');

        $newStoreId = $createRes->json('data.id');

        $switchRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson("/api/stores/{$newStoreId}/switch");

        $switchRes->assertStatus(200)
            ->assertJsonPath('current_store.id', $newStoreId);
    }

    /**
     * Le propriétaire peut affecter plusieurs rôles à un seul employé (ex: Caissier + Magasinier)
     * et toutes ses permissions de rôle sont retournées à la connexion.
     */
    public function test_owner_can_assign_multiple_roles_to_polyvalent_employee(): void
    {
        $createRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->postJson('/api/users', [
                'name' => 'Salif Polyvalent',
                'email' => 'salif@trinite.bj',
                'phone' => '+22996333333',
                'password' => 'PolyPass123',
                'pin_code' => '7788',
                'roles' => ['cashier', 'stock_keeper'],
                'store_ids' => [$this->store->id],
                'default_store_id' => $this->store->id,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonCount(2, 'data.roles');

        $loginRes = $this->postJson('/api/auth/login', [
            'login' => 'salif@trinite.bj',
            'password' => 'PolyPass123',
        ]);

        $loginRes->assertStatus(200);
        $roleNames = collect($loginRes->json('user.roles'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['cashier', 'stock_keeper'], $roleNames);

        $allPermissions = collect($loginRes->json('user.roles'))
            ->flatMap(fn ($r) => collect($r['permissions'] ?? [])->pluck('name'))
            ->unique()
            ->all();

        $this->assertContains('pos.access', $allPermissions);
        $this->assertContains('stock.inventory', $allPermissions);
        $this->assertNotContains('reports.cost_and_margin', $allPermissions);

        // Mise à jour vers un seul rôle puis retour multi-rôles
        $employeeId = $createRes->json('data.id');
        $updateRes = $this->withHeader('Authorization', 'Bearer '.$this->ownerToken)
            ->putJson("/api/users/{$employeeId}", [
                'name' => 'Salif Polyvalent',
                'email' => 'salif@trinite.bj',
                'phone' => '+22996333333',
                'roles' => ['manager'],
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonCount(1, 'data.roles')
            ->assertJsonPath('data.roles.0.name', 'manager');
    }
}
