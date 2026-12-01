<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assembled_set_parts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('assembled_set_id')->constrained('assembled_sets')->cascadeOnDelete();
            $table->foreignId('part_unit_id')->constrained('part_units')->restrictOnDelete();
            $table->string('link_status', 20)->default('ACTIVE'); // ACTIVE, REPLACED
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('replaced_at')->nullable();
            $table->text('replace_reason')->nullable();
            $table->timestamps();

            $table->index(['assembled_set_id', 'link_status'], 'idx_asp_set_link_status');
            $table->index(['part_unit_id', 'link_status'], 'idx_asp_unit_link_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assembled_set_parts');
    }
};
