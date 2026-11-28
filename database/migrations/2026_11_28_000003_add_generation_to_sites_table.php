<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            // Plain reason shown to the owner when writing the site failed.
            $table->text('generation_error')->nullable()->after('published_at');
            $table->timestamp('generated_at')->nullable()->after('generation_error');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['generation_error', 'generated_at']);
        });
    }
};
