<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_units', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('part_id')->constrained('parts')->restrictOnDelete();
            $table->string('serial_number', 100);
            $table->foreignId('incoming_batch_id')->nullable()->constrained('incoming_batches')->nullOnDelete();
            $table->foreignId('maker_id')->nullable()->constrained('makers')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->date('production_date')->nullable();
            $table->foreignId('allocated_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('status', 30)->default('Tersedia');
            $table->boolean('is_replaced_from_assy')->default(false);
            $table->text('last_reason')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();

            $table->unique(['part_id', 'serial_number'], 'uq_part_units_part_sn');
            $table->index('serial_number', 'idx_part_units_sn');
            $table->index(['maker_id', 'shift_id', 'production_date'], 'idx_part_units_maker_shift_date');
            $table->index(['allocated_product_id', 'status', 'part_id'], 'idx_part_units_prod_status_part');
            $table->index(['status', 'part_id'], 'idx_part_units_status_part');
            $table->index(['production_date', 'status'], 'idx_part_units_date_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_units');
    }
};
