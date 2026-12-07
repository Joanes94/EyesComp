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

class QuincaillerieSteTriniteCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::where('name', 'like', '%Trinit%')->first() ?? Tenant::first();

        if (! $tenant) {
            $this->command?->error('Aucun tenant trouvé dans la base de données.');

            return;
        }

        $store = Store::where('tenant_id', $tenant->id)->first();
        if (! $store) {
            $this->command?->error("Aucune boutique trouvée pour {$tenant->name}.");

            return;
        }

        $owner = User::where('tenant_id', $tenant->id)->first();
        /** @var StockService $stockService */
        $stockService = app(StockService::class);

        $catalog = [
            [
                'category' => [
                    'name' => 'Plomberie & Sanitaire',
                    'slug' => 'plomberie-sanitaire',
                    'description' => 'Tuyauterie PVC, raccords, robinetterie et colles sanitaires.',
                ],
                'products' => [
                    [
                        'name' => 'Tuyau PVC Évacuation Ø100 (4m)',
                        'sku' => 'PLM-PVC-100',
                        'barcode' => '618000100101',
                        'base_unit' => 'barre',
                        'purchase_price' => 3500,
                        'sale_price' => 4500,
                        'alert_threshold' => 10,
                        'initial_stock' => 45,
                    ],
                    [
                        'name' => 'Tuyau PVC Pression Ø32 (4m)',
                        'sku' => 'PLM-PVC-32',
                        'barcode' => '618000100102',
                        'base_unit' => 'barre',
                        'purchase_price' => 2200,
                        'sale_price' => 3000,
                        'alert_threshold' => 10,
                        'initial_stock' => 60,
                    ],
                    [
                        'name' => 'Robinet de Puisage Laiton 1/2"',
                        'sku' => 'PLM-ROB-1521',
                        'barcode' => '618000100103',
                        'base_unit' => 'pièce',
                        'purchase_price' => 1800,
                        'sale_price' => 2500,
                        'alert_threshold' => 8,
                        'initial_stock' => 35,
                    ],
                    [
                        'name' => 'Colle PVC Tangit 250g',
                        'sku' => 'PLM-COL-250',
                        'barcode' => '618000100104',
                        'base_unit' => 'boîte',
                        'purchase_price' => 1600,
                        'sale_price' => 2200,
                        'alert_threshold' => 6,
                        'initial_stock' => 24,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Électricité & Éclairage',
                    'slug' => 'electricite-eclairage',
                    'description' => 'Câbles électriques, appareillages, disjoncteurs et ampoules LED.',
                ],
                'products' => [
                    [
                        'name' => 'Câble Électrique 2×2.5mm² (100m)',
                        'sku' => 'ELC-CAB-25',
                        'barcode' => '618000200201',
                        'base_unit' => 'rouleau',
                        'purchase_price' => 22000,
                        'sale_price' => 27500,
                        'alert_threshold' => 4,
                        'initial_stock' => 12,
                    ],
                    [
                        'name' => 'Interrupteur Simple Encastré',
                        'sku' => 'ELC-INT-01',
                        'barcode' => '618000200202',
                        'base_unit' => 'pièce',
                        'purchase_price' => 700,
                        'sale_price' => 1200,
                        'alert_threshold' => 15,
                        'initial_stock' => 50,
                    ],
                    [
                        'name' => 'Prise 2P+T Encastrée',
                        'sku' => 'ELC-PRS-2PT',
                        'barcode' => '618000200203',
                        'base_unit' => 'pièce',
                        'purchase_price' => 850,
                        'sale_price' => 1500,
                        'alert_threshold' => 15,
                        'initial_stock' => 45,
                    ],
                    [
                        'name' => 'Ampoule LED 15W E27 Blanche',
                        'sku' => 'ELC-LED-15W',
                        'barcode' => '618000200204',
                        'base_unit' => 'pièce',
                        'purchase_price' => 650,
                        'sale_price' => 1000,
                        'alert_threshold' => 20,
                        'initial_stock' => 80,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Peinture & Finitions',
                    'slug' => 'peinture-finitions',
                    'description' => 'Peintures à eau, peintures glycéro, diluants et accessoires d’application.',
                ],
                'products' => [
                    [
                        'name' => 'Peinture Vinylique Blanche (25kg)',
                        'sku' => 'PNT-VIN-25',
                        'barcode' => '618000300301',
                        'base_unit' => 'seau',
                        'purchase_price' => 16500,
                        'sale_price' => 21000,
                        'alert_threshold' => 5,
                        'initial_stock' => 18,
                    ],
                    [
                        'name' => 'Peinture À Huile Glycéro 4kg (Blanc)',
                        'sku' => 'PNT-GLY-4K',
                        'barcode' => '618000300302',
                        'base_unit' => 'pot',
                        'purchase_price' => 7500,
                        'sale_price' => 9500,
                        'alert_threshold' => 6,
                        'initial_stock' => 20,
                    ],
                    [
                        'name' => 'Rouleau Anti-Goutte 180mm',
                        'sku' => 'PNT-RLX-180',
                        'barcode' => '618000300303',
                        'base_unit' => 'pièce',
                        'purchase_price' => 1200,
                        'sale_price' => 2000,
                        'alert_threshold' => 10,
                        'initial_stock' => 30,
                    ],
                    [
                        'name' => 'Diluant Cellulosique (Bidon 1L)',
                        'sku' => 'PNT-DIL-1L',
                        'barcode' => '618000300304',
                        'base_unit' => 'bidon',
                        'purchase_price' => 1500,
                        'sale_price' => 2200,
                        'alert_threshold' => 8,
                        'initial_stock' => 25,
                    ],
                ],
            ],
            [
                'category' => [
                    'name' => 'Outillage & Quincaillerie',
                    'slug' => 'outillage-quincaillerie',
                    'description' => 'Outils à main, clouterie, serrures et matériel de chantier.',
                ],
                'products' => [
                    [
                        'name' => 'Marteau Arrache-Clous Manche Fibre',
                        'sku' => 'OUT-MRT-01',
                        'barcode' => '618000400401',
                        'base_unit' => 'pièce',
                        'purchase_price' => 2500,
                        'sale_price' => 3500,
                        'alert_threshold' => 5,
                        'initial_stock' => 18,
                    ],
                    [
                        'name' => 'Pointes / Clous 80mm (Paquet 1kg)',
                        'sku' => 'OUT-CLU-80',
                        'barcode' => '618000400402',
                        'base_unit' => 'paquet',
                        'purchase_price' => 900,
                        'sale_price' => 1300,
                        'alert_threshold' => 15,
                        'initial_stock' => 65,
                    ],
                    [
                        'name' => 'Serrure à Larder Complète Porte Bois',
                        'sku' => 'OUT-SER-01',
                        'barcode' => '618000400403',
                        'base_unit' => 'pièce',
                        'purchase_price' => 4500,
                        'sale_price' => 6500,
                        'alert_threshold' => 6,
                        'initial_stock' => 22,
                    ],
                    [
                        'name' => 'Brouette Renforcée Roue Pleine',
                        'sku' => 'OUT-BRU-01',
                        'barcode' => '618000400404',
                        'base_unit' => 'pièce',
                        'purchase_price' => 24000,
                        'sale_price' => 30000,
                        'alert_threshold' => 3,
                        'initial_stock' => 8,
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
                        referenceNumber: 'INIT-'.Str::upper($store->code ?: 'ST01'),
                        notes: 'Stock initial du marché — Quincaillerie Sainte Trinité',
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
