<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_status_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->char('event_uuid', 36)->unique();
            $table->string('event_type', 50);
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('part_unit_id')->nullable()->constrained('part_units')->nullOnDelete();
            $table->foreignId('assembled_set_id')->nullable()->constrained('assembled_sets')->nullOnDelete();
            $table->string('old_status', 50)->nullable();
            $table->string('new_status', 50)->nullable();
            $table->timestamp('changed_at');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['part_unit_id', 'changed_at'], 'idx_psl_unit_changed');
            $table->index(['assembled_set_id', 'changed_at'], 'idx_psl_set_changed');
            $table->index(['product_id', 'event_type', 'changed_at'], 'idx_psl_prod_type_changed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_status_logs');
    }
};
