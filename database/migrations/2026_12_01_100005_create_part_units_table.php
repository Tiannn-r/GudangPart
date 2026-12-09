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
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('part_id')->constrained('parts')->restrictOnDelete();
            $table->string('sn', 100);
            $table->foreignId('maker_id')->nullable()->constrained('makers')->nullOnDelete();
            $table->string('set_code', 100)->nullable();
            $table->string('wo_number', 100)->nullable();
            $table->string('tahap', 30)->default('Tersedia');
            $table->string('penanda', 20)->nullable();
            $table->unsignedBigInteger('fa_master_id')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'part_id', 'sn'], 'uq_part_units_prod_part_sn');
            $table->index(['product_id', 'tahap'], 'idx_part_units_prod_tahap');
            $table->index(['product_id', 'penanda'], 'idx_part_units_prod_penanda');
            $table->index(['product_id', 'part_id', 'tahap'], 'idx_part_units_prod_part_tahap');
            $table->index(['product_id', 'set_code'], 'idx_part_units_prod_set_code');
            $table->index('wo_number', 'idx_part_units_wo');
            $table->index('maker_id', 'idx_part_units_maker');
            $table->index('fa_master_id', 'idx_part_units_fa_master');
            $table->index('sn', 'idx_part_units_sn');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_units');
    }
};
