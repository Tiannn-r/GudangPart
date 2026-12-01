<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('part_code', 30)->unique(); // 1, 12, 15, 9, 4
            $table->string('name', 150);
            $table->string('role', 20)->default('main'); // main, component
            $table->boolean('is_composite')->default(false);
            $table->timestamps();

            $table->index(['role', 'is_composite'], 'idx_parts_role_composite');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};
