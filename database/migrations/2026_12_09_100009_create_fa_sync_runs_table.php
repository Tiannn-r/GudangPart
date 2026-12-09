<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fa_sync_runs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('mode', 20);
            $table->string('trigger_type', 20);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_created')->default(0);
            $table->unsignedInteger('rows_updated')->default(0);
            $table->unsignedInteger('anomalies_count')->default(0);
            $table->string('status', 30);
            $table->text('message')->nullable();
            $table->timestamp('watermark_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'started_at'], 'idx_fa_sync_runs_prod_started');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fa_sync_runs');
    }
};
