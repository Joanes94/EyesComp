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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30); // sale, purchase, adjustment, inventory, transfer_in, transfer_out, return
            $table->integer('quantity'); // Quantité signée (+ entrée, - sortie) (RG-01)
            $table->unsignedBigInteger('unit_cost')->nullable(); // Coût unitaire d'achat au moment du mouvement en XOF (RG-02 / RG-05)
            $table->string('reason', 50)->nullable(); // Obligatoire si type=adjustment: casse, vol, perte, erreur, don, autre (F-STK-03)
            $table->string('reference_type', 50)->nullable(); // sale, inventory, purchase...
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_number', 50)->nullable(); // Ex: AJUST-202611-0001
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'product_id']);
            $table->index(['store_id', 'type']);
            $table->index(['store_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
