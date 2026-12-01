<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_unit_components', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('part_unit_id')->constrained('part_units')->cascadeOnDelete();
            $table->foreignId('component_part_id')->constrained('parts')->restrictOnDelete();
            $table->foreignId('maker_id')->nullable()->constrained('makers')->nullOnDelete();
            $table->timestamps();

            $table->unique(['part_unit_id', 'component_part_id'], 'uq_part_unit_components_unit_comp');
            $table->index(['maker_id', 'component_part_id'], 'idx_part_unit_components_maker_comp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_unit_components');
    }
};
