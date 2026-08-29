<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sync_logs', function (Blueprint $table) {
            $table->id();

            $table->string('tipo', 30);

            $table->dateTime('fecha_inicio')->nullable();
            $table->dateTime('fecha_fin')->nullable();

            $table->integer('creados')->default(0);
            $table->integer('actualizados')->default(0);
            $table->integer('omitidos')->default(0);

            $table->integer('errores')->default(0);

            $table->text('mensaje')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sync_logs');
    }
};