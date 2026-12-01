<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incoming_batches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('batch_code', 60)->unique();
            $table->foreignId('part_id')->constrained('parts')->restrictOnDelete();
            $table->date('production_date');
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->foreignId('default_maker_id')->nullable()->constrained('makers')->nullOnDelete();
            $table->string('created_by', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['production_date', 'shift_id'], 'idx_batches_date_shift');
            $table->index(['part_id', 'production_date'], 'idx_batches_part_date');
            $table->index('default_maker_id', 'idx_batches_maker');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_batches');
    }
};
