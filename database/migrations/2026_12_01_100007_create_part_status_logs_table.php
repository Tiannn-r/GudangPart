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
            $table->foreignId('part_unit_id')->constrained('part_units')->cascadeOnDelete();
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->string('set_code', 100)->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['part_unit_id', 'changed_at'], 'idx_part_status_logs_unit_changed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_status_logs');
    }
};
