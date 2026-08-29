<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {

            $table->id();

            // ID correspondiente al cliente en DB_VARGAS
            $table->unsignedBigInteger('pos_id')
                ->nullable()
                ->unique();

            $table->string('nombre', 255);

            $table->string('documento', 50)
                ->nullable();

            $table->string('email', 255)
                ->nullable();

            $table->string('telefono', 50)
                ->nullable();

            $table->text('direccion')
                ->nullable();

            $table->date('fecha_nacimiento')
                ->nullable();

            // Información proveniente de DB_VARGAS
            $table->decimal('compras', 15, 2)
                ->default(0);

            $table->dateTime('ultima_compra')
                ->nullable();

            $table->decimal('deuda', 15, 2)
                ->default(0);

            $table->dateTime('ultimo_pago')
                ->nullable();

            $table->decimal('limite_deuda', 15, 2)
                ->default(0);

            $table->boolean('estado')
                ->default(true);

            $table->timestamps();

            $table->index('documento');
            $table->index('nombre');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};