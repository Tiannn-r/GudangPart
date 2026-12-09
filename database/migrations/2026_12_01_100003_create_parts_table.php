<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 120);
            $table->string('role', 20)->default('main');
            $table->boolean('is_composite')->default(false);
            $table->timestamps();

            $table->unique(['product_id', 'code'], 'uq_parts_product_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};
