<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restock_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restock_list_id')->constrained('restock_lists')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('name', 150)->nullable();
            $table->string('unit', 30)->nullable();
            $table->integer('qty')->default(1);
            $table->string('note', 255)->nullable();
            $table->enum('state', ['pending', 'bought', 'unavailable'])->default('pending');
            $table->timestamp('state_changed_at')->nullable();
            $table->foreignId('state_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['restock_list_id', 'state']);
            $table->unique(['restock_list_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restock_list_items');
    }
};