<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('section_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->json('content')->nullable();
            $table->timestamps();

            $table->unique(['section_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('section_versions');
    }
};
