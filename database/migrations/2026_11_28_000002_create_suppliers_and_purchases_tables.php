<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Répertoire des Fournisseurs (F-PUR-01)
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('tax_number', 50)->nullable(); // IFU
            $table->unsignedBigInteger('current_debt')->default(0); // Dette envers le fournisseur
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'name']);
        });

        // 2. Bons de commande & Réceptions d'achats (F-PUR-02, F-PUR-03)
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purchase_number', 50); // Ex: ACH-202611-0001
            $table->string('status', 20)->default('received'); // ordered, received, cancelled
            $table->unsignedBigInteger('total_amount')->default(0); // Montant total en FCFA (RG-05)
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('payment_status', 20)->default('paid'); // paid, partial, unpaid
            $table->string('payment_method', 30)->default('cash'); // cash, bank_transfer, momo, credit
            $table->date('delivery_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'purchase_number']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'created_at']);
        });

        // 3. Lignes d'articles achetés & Coût unitaire d'achat (F-PUR-03, RG-02)
        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('quantity'); // Quantité reçue
            $table->unsignedBigInteger('unit_cost'); // Coût d'achat unitaire en FCFA
            $table->unsignedBigInteger('total_cost'); // quantity * unit_cost
            $table->timestamps();

            $table->index(['purchase_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
    }
};
