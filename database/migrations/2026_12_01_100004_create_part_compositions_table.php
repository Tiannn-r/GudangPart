<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_compositions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('parent_part_id')->constrained('parts')->cascadeOnDelete();
            $table->foreignId('component_part_id')->constrained('parts')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['parent_part_id', 'component_part_id'], 'uq_part_compositions_parent_component');
            $table->index('component_part_id', 'idx_part_compositions_component');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_compositions');
    }
};
