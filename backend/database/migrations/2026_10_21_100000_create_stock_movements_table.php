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
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            // Movement type: in (stock in), sale, waste
            $table->string('type', 10);
            $table->decimal('quantity', 10, 2);
            $table->date('moved_on');
            $table->string('note')->nullable();
            $table->timestamps();

            // The ML model reads by product + date, so keep that query fast.
            $table->index(['product_id', 'moved_on']);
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
