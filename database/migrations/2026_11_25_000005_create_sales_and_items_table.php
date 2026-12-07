<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // Caissier
            $table->foreignId('cash_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('receipt_number', 50); // Ex: VTE-202611-0001
            $table->unsignedBigInteger('subtotal')->default(0); // Montant brut
            $table->unsignedBigInteger('tax_amount')->default(0); // TVA si activée
            $table->unsignedBigInteger('discount_amount')->default(0); // Remise commerciale globale
            $table->unsignedBigInteger('total_amount')->default(0); // Net à payer en FCFA (RG-05)
            $table->unsignedBigInteger('paid_amount')->default(0); // Somme remise par le client
            $table->unsignedBigInteger('change_amount')->default(0); // Monnaie rendue
            $table->string('payment_method', 30)->default('cash'); // cash, momo, card, credit, mixed
            $table->json('payment_details')->nullable(); // Détails (momo provider, split)
            $table->string('status', 20)->default('completed'); // completed, cancelled
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'receipt_number']);
            $table->index(['store_id', 'created_at']);
            $table->index(['cash_session_id']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('quantity'); // Nombre d'unités vendues
            $table->unsignedBigInteger('unit_price'); // Prix de vente unitaire appliqué en FCFA
            $table->unsignedBigInteger('unit_cost')->default(0); // Coût d'achat pour calcul de marge
            $table->unsignedBigInteger('subtotal'); // quantity * unit_price
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total_price'); // subtotal - discount_amount
            $table->timestamps();

            $table->index(['sale_id', 'product_id']);
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_method', 30); // cash, momo_mtn, momo_moov, momo_wave, momo_celtiis, card, credit
            $table->unsignedBigInteger('amount'); // Montant perçu via ce canal
            $table->string('reference', 100)->nullable(); // Ex: ID transaction MoMo
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['sale_id', 'payment_method']);
            $table->index(['cash_session_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
