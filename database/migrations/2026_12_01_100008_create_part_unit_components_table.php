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
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->date('production_date')->nullable();
            $table->string('component_sn', 100)->nullable();
            $table->timestamps();

            $table->unique(['part_unit_id', 'component_part_id'], 'uq_puc_unit_component');
            $table->index(['maker_id', 'shift_id', 'production_date'], 'idx_puc_maker_shift_date');
            $table->index('component_part_id', 'idx_puc_component_part');
            $table->index('component_sn', 'idx_puc_component_sn');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_unit_components');
    }
};
