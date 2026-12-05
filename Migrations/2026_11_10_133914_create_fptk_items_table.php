<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fptk_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fptk_id')->constrained('fptks')->cascadeOnDelete();
            $table->string('item_name')->nullable();
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->integer('quantity')->default(1);
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fptk_items');
    }
};
