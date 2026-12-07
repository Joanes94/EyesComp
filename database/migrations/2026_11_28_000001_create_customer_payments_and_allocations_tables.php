<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Ajout du suivi de règlement sur les ventes à crédit
        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedBigInteger('credit_settled_amount')->default(0)->after('paid_amount');
        });

        // 2. Table des paiements / remboursements clients (F-CRM-03, RG-08)
        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_number', 50)->unique(); // Ex: REC-202611-0001
            $table->unsignedBigInteger('amount'); // Montant encaissé en FCFA
            $table->string('payment_method', 30)->default('cash'); // cash, momo_*, bank_transfer, etc.
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'created_at']);
        });

        // 3. Imputation FIFO des remboursements sur les ventes à crédit
        Schema::create('customer_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount'); // Montant imputé sur cette vente spécifique
            $table->timestamps();

            $table->index(['customer_payment_id', 'sale_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_allocations');
        Schema::dropIfExists('customer_payments');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('credit_settled_amount');
        });
    }
};
