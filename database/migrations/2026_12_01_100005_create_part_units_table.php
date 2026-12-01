<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_units', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('part_id')->constrained('parts')->restrictOnDelete();
            $table->string('serial_number', 100);
            $table->foreignId('maker_id')->nullable()->constrained('makers')->nullOnDelete();
            $table->foreignId('allocated_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('status', 30)->default('Tersedia');
            $table->string('set_code', 100)->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();

            $table->unique(['part_id', 'serial_number'], 'uq_part_units_part_sn');
            $table->index('serial_number', 'idx_part_units_sn');
            $table->index('set_code', 'idx_part_units_set_code');
            $table->index(['maker_id', 'status', 'allocated_product_id'], 'idx_part_units_maker_status_prod');
            $table->index(['allocated_product_id', 'part_id', 'status'], 'idx_part_units_prod_part_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_units');
    }
};
