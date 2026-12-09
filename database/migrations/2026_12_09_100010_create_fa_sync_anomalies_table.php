<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fa_sync_anomalies', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sn', 100);
            $table->string('part_type', 50)->nullable();
            $table->string('reason', 255);
            $table->json('source_state')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'resolved_at'], 'idx_fa_anomalies_prod_resolved');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fa_sync_anomalies');
    }
};
