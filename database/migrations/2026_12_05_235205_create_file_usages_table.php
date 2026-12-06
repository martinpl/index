<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_id')->constrained('entries')->cascadeOnDelete();
            $table->string('source');
            $table->foreignId('entry_id')->nullable()->constrained('entries')->cascadeOnDelete();
            $table->string('key')->nullable();

            $table->index(['source', 'entry_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_usages');
    }
};
