<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CustomerImportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CustomerImportAndFilterTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Store $store;

    protected User $manager;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->tenant = Tenant::create([
            'name' => 'Établissements Zinsou',
            'slug' => 'ets-zinsou',
            'business_type' => 'commerce_general',
            'currency' => 'XOF',
            'status' => 'active',
        ]);

        $this->store = Store::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boutique Centrale',
            'code' => 'BC01',
            'currency' => 'XOF',
            'is_active' => true,
        ]);

        $this->manager = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Gérant Marc',
            'email' => 'marc@zinsou.bj',
            'phone' => '+22997001122',
            'password' => bcrypt('Password123!'),
            'role' => 'manager',
            'is_active' => true,
        ]);
        $this->manager->assignRole('manager');
        $this->manager->stores()->attach($this->store->id, ['is_default' => true]);

        $this->token = $this->manager->createToken('test-token')->plainTextToken;
    }

    /**
     * Vérifier le tri alphabétique par défaut et les filtres avancés sur les clients.
     */
    public function test_customers_alphabetical_sorting_and_filters(): void
    {
        Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Zinsou Paul',
            'phone' => '+22997000001',
            'credit_limit' => 50000,
            'current_debt' => 10000,
        ]);

        Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Adjanohoun Clarisse',
            'phone' => '+22997000002',
            'credit_limit' => 0,
            'current_debt' => 0,
        ]);

        Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Boko Bernard',
            'phone' => '+22997000003',
            'credit_limit' => 20000,
            'current_debt' => 18000, // 90% du plafond (near_limit)
        ]);

        // 1. Par défaut : ordre alphabétique A -> Z
        $res = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/customers?all=1');

        $res->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Adjanohoun Clarisse')
            ->assertJsonPath('data.1.name', 'Boko Bernard')
            ->assertJsonPath('data.2.name', 'Zinsou Paul')
            ->assertJsonPath('summary.total_customers', 3)
            ->assertJsonPath('summary.indebted_count', 2)
            ->assertJsonPath('summary.total_debt', 28000);

        // 2. Filtre par initiale alphabétique 'B'
        $letterRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/customers?all=1&letter=B');

        $letterRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Boko Bernard');

        // 3. Filtre plafond >= 80% ('near_limit')
        $nearRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/customers?all=1&debt_status=near_limit');

        $nearRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Boko Bernard');

        // 4. Filtre sans crédit autorisé
        $noCreditRes = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/customers?all=1&credit_filter=no_limit');

        $noCreditRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Adjanohoun Clarisse');
    }

    /**
     * Importation de clients via un fichier CSV et gestion des doublons.
     */
    public function test_customers_csv_import_and_duplicate_handling(): void
    {
        Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Client Existant',
            'phone' => '+22997888888',
            'credit_limit' => 10000,
        ]);

        $csvContent = implode("\n", [
            'Nom;Téléphone;Email;Adresse;Plafond Crédit;Dette Initiale;Notes',
            'Dossou Félix;+22995111111;felix@exemple.bj;Cotonou;75000;5000;Grossiste',
            'Client Existant;+22997888888;new@exemple.bj;Porto-Novo;25000;0;Mise à jour',
            ';+22990000000;;;;;', // Ligne invalide (nom vide)
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'csv_test_');
        file_put_contents($tempPath, $csvContent);

        $uploadedFile = new UploadedFile($tempPath, 'clients.csv', 'text/csv', null, true);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post('/api/customers/import', [
                'file' => $uploadedFile,
                'on_duplicate' => 'skip',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.updated_count', 0)
            ->assertJsonPath('data.skipped_count', 2);

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $this->tenant->id,
            'name' => 'Dossou Félix',
            'credit_limit' => 75000,
            'current_debt' => 5000,
        ]);

        @unlink($tempPath);
    }

    /**
     * Génération et importation d'un vrai fichier Excel (.xlsx).
     */
    public function test_customers_xlsx_template_and_import(): void
    {
        /** @var CustomerImportService $service */
        $service = app(CustomerImportService::class);
        $xlsxPath = $service->generateExcelTemplate();

        $this->assertFileExists($xlsxPath);

        $uploadedFile = new UploadedFile(
            $xlsxPath,
            'modele_import_clients_eyescomp.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post('/api/customers/import', [
                'file' => $uploadedFile,
                'on_duplicate' => 'skip',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.imported_count', 2)
            ->assertJsonPath('data.skipped_count', 0);

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $this->tenant->id,
            'name' => 'AGBODJAN Pascal',
            'credit_limit' => 100000,
        ]);

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $this->tenant->id,
            'name' => 'HOUNTONDJI Clarisse',
            'current_debt' => 15000,
        ]);

        @unlink($xlsxPath);
    }
}
