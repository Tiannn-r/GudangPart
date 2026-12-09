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
            $table->foreignId('part_unit_id')->constrained('part_units')->cascadeOnDelete();
            $table->string('tahap', 30);
            $table->string('penanda', 20)->nullable();
            $table->string('set_code', 100)->nullable();
            $table->string('wo_number', 100)->nullable();
            $table->timestamp('occurred_at');
            $table->string('source', 20)->default('admin');
            $table->json('source_state')->nullable();
            $table->char('event_uuid', 36)->nullable()->unique();
            $table->timestamps();

            $table->index(['part_unit_id', 'occurred_at'], 'idx_status_logs_unit_occurred');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_status_logs');
    }
};
