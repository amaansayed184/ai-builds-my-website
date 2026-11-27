<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('field', 50);
            $table->text('value');
            $table->string('status')->default('unverified');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['site_id', 'field', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facts');
    }
};
