<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piece_id')->constrained()->cascadeOnDelete();
            $table->foreignId('orchestra_id')->nullable()->constrained()->nullOnDelete();
            $table->date('recorded_on')->nullable();
            $table->string('occasion')->nullable();
            $table->unsignedSmallInteger('track_number')->nullable();
            $table->string('title');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('source_url', 500)->nullable()->unique();
            $table->timestamps();

            $table->index(['piece_id', 'recorded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recordings');
    }
};
