<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DepotStMarcCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::where('name', 'like', '%Marc%')->first();

        if (! $tenant) {
            $this->command?->error('Tenant Dépôt St Marc introuvable dans la base de données.');

            return;
        }

        $store = Store::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();
        if (! $store) {
            $this->command?->error("Aucune boutique trouvée pour {$tenant->name}.");

            return;
        }

        $owner = User::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();
        /** @var StockService $stockService */
        $stockService = app(StockService::class);

        $catalog = [
            [
                'category' => [
                    'name' => 'Boisson',
                    'slug' => 'boisson',
                    'description' => 'Bières locales, bières importées et panachés en casier ou pack.',
                ],
                'products' => [
                    [
                        'name' => 'Beaufort Lager 50cl (Casier 12)',
                        'sku' => 'BOI-BEAU-12',
                        'barcode' => '618100100101',
                        'base_unit' => 'casier',
                        'purchase_price' => 6800,
                        'sale_price' => 7800,
                        'alert_threshold' => 10,
                        'initial_stock' => 35,
                    ],
                    [
                        'name' => 'Castel Beer 65cl (Casier 12)',
                        'sku' => 'BOI-CAST-12',
                        'barcode' => '618100100102',
                        'base_unit' => 'casier',
                        'purchase_price' => 6600,
                        'sale_price' => 7500,
                        'alert_threshold' => 10,
                        'initial_stock' => 40,
                    ],
                    [
                        'name' => 'Flag Spéciale 65cl (Casier 12)',
                        'sku' => 'BOI-FLAG-12',
                        'barcode' => '618100100103',
                        'base_unit' => 'casier',
                        'purchase_price' => 6700,
                        'sale_price' => 7600,
                        'alert_threshold' => 8,
                        'initial_stock' => 28,
                    ],
                    [
                        'name' => 'Guinness Foreign Extra 33cl (Casier 24)',
                        'sku' => 'BOI-GUIN-24',
                        'barcode' => '618100100104',
                        'base_unit' => 'casier',
                        'purchase_price' => 12500,
                        'sale_price' => 14400,
                        'alert_threshold' => 6,
                        'initial_stock' => 20,
                    ],
                    [
                        'name' => '33 Export 65cl (Casier 12)',
                        'sku' => 'BOI-33EX-12',
                        'barcode' => '618100100105',
                        'base_unit' => 'casier',
                        'purchase_price' => 6500,
                        'sale_price' => 7400,
                        'alert_threshold' => 8,
                        'initial_stock' => 24,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Eau',
                    'slug' => 'eau',
                    'description' => 'Eaux minérales en pack et eau traitée en sachet.',
                ],
                'products' => [
                    [
                        'name' => 'Eau Minérale Possotomè 1,5L (Pack de 6)',
                        'sku' => 'EAU-POSS-150',
                        'barcode' => '618100200101',
                        'base_unit' => 'pack',
                        'purchase_price' => 1650,
                        'sale_price' => 2100,
                        'alert_threshold' => 15,
                        'initial_stock' => 60,
                    ],
                    [
                        'name' => 'Eau Minérale Possotomè 50cl (Pack de 12)',
                        'sku' => 'EAU-POSS-050',
                        'barcode' => '618100200102',
                        'base_unit' => 'pack',
                        'purchase_price' => 1800,
                        'sale_price' => 2400,
                        'alert_threshold' => 15,
                        'initial_stock' => 45,
                    ],
                    [
                        'name' => 'Eau Minérale Fifa de Ste Luce 1,5L (Pack de 6)',
                        'sku' => 'EAU-FIFA-150',
                        'barcode' => '618100200103',
                        'base_unit' => 'pack',
                        'purchase_price' => 1550,
                        'sale_price' => 2000,
                        'alert_threshold' => 15,
                        'initial_stock' => 50,
                    ],
                    [
                        'name' => 'Eau Minérale Awa 1,5L (Pack de 6)',
                        'sku' => 'EAU-AWA-150',
                        'barcode' => '618100200104',
                        'base_unit' => 'pack',
                        'purchase_price' => 1600,
                        'sale_price' => 2000,
                        'alert_threshold' => 12,
                        'initial_stock' => 40,
                    ],
                    [
                        'name' => 'Eau en Sachet Pure Water (Sac de 30)',
                        'sku' => 'EAU-PURE-30',
                        'barcode' => '618100200105',
                        'base_unit' => 'sac',
                        'purchase_price' => 400,
                        'sale_price' => 600,
                        'alert_threshold' => 25,
                        'initial_stock' => 80,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Sucreries & Sodas',
                    'slug' => 'sucreries-sodas',
                    'description' => 'Boissons gazeuses consignées, PET et boissons maltées sans alcool.',
                ],
                'products' => [
                    [
                        'name' => 'Coca-Cola 30cl Consignée (Casier 24)',
                        'sku' => 'SUC-COCA-24',
                        'barcode' => '618100300101',
                        'base_unit' => 'casier',
                        'purchase_price' => 5500,
                        'sale_price' => 6500,
                        'alert_threshold' => 10,
                        'initial_stock' => 30,
                    ],
                    [
                        'name' => 'Youki Cocktail / Pomme 50cl (Pack de 12)',
                        'sku' => 'SUC-YOUK-12',
                        'barcode' => '618100300102',
                        'base_unit' => 'pack',
                        'purchase_price' => 3600,
                        'sale_price' => 4500,
                        'alert_threshold' => 10,
                        'initial_stock' => 35,
                    ],
                    [
                        'name' => 'Malta Guinness 33cl (Pack de 24)',
                        'sku' => 'SUC-MALT-24',
                        'barcode' => '618100300103',
                        'base_unit' => 'pack',
                        'purchase_price' => 9600,
                        'sale_price' => 11200,
                        'alert_threshold' => 8,
                        'initial_stock' => 25,
                    ],
                    [
                        'name' => 'World Cola / Fanta PET 35cl (Pack de 12)',
                        'sku' => 'SUC-WCOL-12',
                        'barcode' => '618100300104',
                        'base_unit' => 'pack',
                        'purchase_price' => 3300,
                        'sale_price' => 4000,
                        'alert_threshold' => 12,
                        'initial_stock' => 40,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Jus & Boissons Énergisantes',
                    'slug' => 'jus-energisants',
                    'description' => 'Jus de fruits en brique ou bouteille et boissons énergisantes.',
                ],
                'products' => [
                    [
                        'name' => 'Jus Pressea Mangue / Ananas 1L (Carton de 12)',
                        'sku' => 'JUS-PRES-12',
                        'barcode' => '618100400101',
                        'base_unit' => 'carton',
                        'purchase_price' => 7800,
                        'sale_price' => 9600,
                        'alert_threshold' => 6,
                        'initial_stock' => 20,
                    ],
                    [
                        'name' => 'XXL Energy 33cl (Pack de 12)',
                        'sku' => 'NRJ-XXL-12',
                        'barcode' => '618100400102',
                        'base_unit' => 'pack',
                        'purchase_price' => 4800,
                        'sale_price' => 6000,
                        'alert_threshold' => 10,
                        'initial_stock' => 30,
                    ],
                    [
                        'name' => 'Rox / Cody Energy 25cl (Carton de 24)',
                        'sku' => 'NRJ-ROX-24',
                        'barcode' => '618100400103',
                        'base_unit' => 'carton',
                        'purchase_price' => 8400,
                        'sale_price' => 10200,
                        'alert_threshold' => 6,
                        'initial_stock' => 18,
                    ],
                    [
                        'name' => 'Jus Tampico Agrumes 50cl (Pack de 12)',
                        'sku' => 'JUS-TAMP-12',
                        'barcode' => '618100400104',
                        'base_unit' => 'pack',
                        'purchase_price' => 3800,
                        'sale_price' => 4800,
                        'alert_threshold' => 8,
                        'initial_stock' => 24,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Vins & Spiritueux',
                    'slug' => 'vins-spiritueux',
                    'description' => 'Vins de table, apéritifs, whiskys et liqueurs.',
                ],
                'products' => [
                    [
                        'name' => 'Vin Rouge Baron de Lestac 75cl (Bouteille)',
                        'sku' => 'VIN-BARO-75',
                        'barcode' => '618100500101',
                        'base_unit' => 'bouteille',
                        'purchase_price' => 3800,
                        'sale_price' => 5000,
                        'alert_threshold' => 6,
                        'initial_stock' => 18,
                    ],
                    [
                        'name' => 'Vin J.P. Chenet Rosé / Blanc 75cl (Bouteille)',
                        'sku' => 'VIN-CHEN-75',
                        'barcode' => '618100500102',
                        'base_unit' => 'bouteille',
                        'purchase_price' => 3500,
                        'sale_price' => 4500,
                        'alert_threshold' => 6,
                        'initial_stock' => 15,
                    ],
                    [
                        'name' => 'Whisky William Lawson 70cl (Bouteille)',
                        'sku' => 'SPI-WLAW-70',
                        'barcode' => '618100500103',
                        'base_unit' => 'bouteille',
                        'purchase_price' => 7200,
                        'sale_price' => 9000,
                        'alert_threshold' => 4,
                        'initial_stock' => 12,
                    ],
                    [
                        'name' => 'Liqueur Martini Rouge / Blanc 75cl (Bouteille)',
                        'sku' => 'SPI-MART-75',
                        'barcode' => '618100500104',
                        'base_unit' => 'bouteille',
                        'purchase_price' => 6500,
                        'sale_price' => 8200,
                        'alert_threshold' => 4,
                        'initial_stock' => 10,
                    ],
                ],
            ],
        ];

        $categoriesCreated = 0;
        $productsCreated = 0;
        $stocksInitialized = 0;

        foreach ($catalog as $group) {
            $catData = $group['category'];
            $category = Category::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'slug' => $catData['slug'],
                ],
                [
                    'name' => $catData['name'],
                    'description' => $catData['description'],
                ]
            );

            if ($category->wasRecentlyCreated) {
                $categoriesCreated++;
            }

            foreach ($group['products'] as $pData) {
                $product = Product::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'sku' => $pData['sku'],
                    ],
                    [
                        'category_id' => $category->id,
                        'name' => $pData['name'],
                        'barcode' => $pData['barcode'],
                        'base_unit' => $pData['base_unit'],
                        'purchase_price' => $pData['purchase_price'],
                        'sale_price' => $pData['sale_price'],
                        'alert_threshold' => $pData['alert_threshold'],
                        'status' => 'active',
                    ]
                );

                if ($product->wasRecentlyCreated) {
                    $productsCreated++;
                }

                StoreProduct::firstOrCreate(
                    [
                        'store_id' => $store->id,
                        'product_id' => $product->id,
                    ],
                    [
                        'sale_price' => $pData['sale_price'],
                        'alert_threshold' => $pData['alert_threshold'],
                        'is_active' => true,
                    ]
                );

                $currentStock = $stockService->getCurrentStock($store, $product);
                if ($currentStock === 0 && $pData['initial_stock'] > 0) {
                    $stockService->recordMovement(
                        store: $store,
                        product: $product,
                        quantity: $pData['initial_stock'],
                        type: 'purchase',
                        unitCost: $pData['purchase_price'],
                        referenceType: 'seeder',
                        referenceNumber: 'INIT-'.Str::upper($store->code ?: 'ST02'),
                        notes: 'Stock initial du marché — Dépôt St Marc',
                        user: $owner
                    );
                    $stocksInitialized++;
                }
            }
        }

        $this->command?->info("Boutique : {$store->name} (Tenant #{$tenant->id})");
        $this->command?->info("Catégories ajoutées : {$categoriesCreated} | Produits ajoutés : {$productsCreated} | Stocks initialisés : {$stocksInitialized}");
    }
}
