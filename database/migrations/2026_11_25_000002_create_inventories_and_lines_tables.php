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
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 50); // Ex: INV-202611-0001
            $table->string('status', 20)->default('in_progress'); // in_progress, completed, cancelled
            $table->text('notes')->nullable();
            $table->unsignedInteger('total_items_counted')->default(0);
            $table->bigInteger('total_gap_value')->default(0); // Valeur monétaire totale des écarts en XOF
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
            $table->unique(['store_id', 'reference']);
        });

        Schema::create('inventory_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('theoretical_quantity'); // Quantité théorique dans EyesComp au comptage
            $table->integer('counted_quantity'); // Quantité réelle comptée en rayon
            $table->integer('gap'); // Écart = counted_quantity - theoretical_quantity (signé)
            $table->unsignedBigInteger('unit_cost')->default(0); // Coût unitaire d'achat
            $table->bigInteger('gap_value')->default(0); // gap * unit_cost en XOF
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['inventory_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_lines');
        Schema::dropIfExists('inventories');
    }
};
