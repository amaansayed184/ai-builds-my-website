<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel's default pivot name for Fact + Source, alphabetical and singular.
        Schema::create('fact_source', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['fact_id', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fact_source');
    }
};
