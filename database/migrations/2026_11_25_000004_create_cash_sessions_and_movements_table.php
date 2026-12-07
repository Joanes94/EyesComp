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
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // Caissier responsable
            $table->unsignedBigInteger('opening_amount')->default(0); // Fond de caisse initial en FCFA
            $table->unsignedBigInteger('closing_amount_cash')->nullable(); // Espèces réelles comptées à la clôture
            $table->unsignedBigInteger('theoretical_amount_cash')->default(0); // Espèces théoriques attendues
            $table->bigInteger('cash_gap')->nullable(); // Écart = réel - théorique (signé)
            $table->unsignedBigInteger('total_sales_amount')->default(0); // Chiffre d'affaires total
            $table->unsignedBigInteger('total_cash_sales')->default(0);
            $table->unsignedBigInteger('total_momo_sales')->default(0);
            $table->unsignedBigInteger('total_card_sales')->default(0);
            $table->unsignedBigInteger('total_credit_sales')->default(0);
            $table->unsignedBigInteger('total_cash_in')->default(0); // Entrées exceptionnelles
            $table->unsignedBigInteger('total_cash_out')->default(0); // Sorties exceptionnelles
            $table->string('status', 20)->default('open'); // open, closed
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'user_id', 'status']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // 'in' (entrée / apport), 'out' (dépense / retrait)
            $table->unsignedBigInteger('amount'); // Montant en FCFA
            $table->string('reason', 100); // Motif (ex: approvisionnement monnaie, achat fournitures, prélèvement)
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['cash_session_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
