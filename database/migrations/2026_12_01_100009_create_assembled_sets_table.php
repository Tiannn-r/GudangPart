<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assembled_sets', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedBigInteger('external_assembly_id');
            $table->string('tray_code', 50)->nullable();
            $table->unsignedInteger('set_number')->nullable();
            $table->string('primary_sn', 100)->nullable();
            $table->string('assy_status', 50)->nullable();
            $table->string('tf1_status', 50)->nullable();
            $table->string('qc_status', 50)->nullable();
            $table->string('wh_status', 50)->nullable();
            $table->string('do_number', 80)->nullable();
            $table->timestamp('assembled_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'external_assembly_id'], 'uq_assembled_sets_prod_ext');
            $table->index('primary_sn', 'idx_assembled_sets_primary_sn');
            $table->index('tray_code', 'idx_assembled_sets_tray_code');
            $table->index('do_number', 'idx_assembled_sets_do_number');
            $table->index(['product_id', 'qc_status', 'wh_status'], 'idx_assembled_sets_prod_qc_wh');
            $table->index('assembled_at', 'idx_assembled_sets_assembled_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assembled_sets');
    }
};
