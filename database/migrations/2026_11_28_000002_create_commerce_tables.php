<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id('id_pedido');
            $table->unsignedBigInteger('user_id');
            $table->dateTime('fecha');
            $table->string('estado', 30)->default('pendiente');
            $table->decimal('total', 10, 2);
            $table->text('observaciones')->nullable();
            $table->string('payment_method', 50)->nullable();
            $table->string('payment_status', 30)->default('pendiente_pago');
            $table->dateTime('paid_at')->nullable();
            $table->string('bank_reference', 120)->nullable();
            $table->string('transaction_confirmation', 120)->nullable();

            $table->foreign('user_id')->references('id_usuario')->on('usuarios')->onDelete('cascade');
        });

        Schema::create('pedido_detalles', function (Blueprint $table) {
            $table->id('id_detalle');
            $table->unsignedBigInteger('pedido_id');
            $table->unsignedBigInteger('catalogo_id');
            $table->string('nombre_producto', 120);
            $table->unsignedInteger('cantidad');
            $table->decimal('precio', 10, 2);
            $table->decimal('importe', 10, 2);

            $table->foreign('pedido_id')->references('id_pedido')->on('pedidos')->onDelete('cascade');
            $table->foreign('catalogo_id')->references('id_servicio')->on('servicios')->onDelete('restrict');
            $table->unique(['pedido_id', 'catalogo_id']);
        });

        Schema::create('apartados', function (Blueprint $table) {
            $table->id('id_apartado');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('catalogo_id');
            $table->unsignedInteger('cantidad');
            $table->dateTime('fecha_apartado');
            $table->dateTime('fecha_limite')->nullable();
            $table->text('observaciones')->nullable();
            $table->string('estado', 30)->default('pendiente');
            $table->string('payment_method', 50)->nullable();
            $table->string('payment_status', 30)->default('pendiente_pago');
            $table->dateTime('paid_at')->nullable();
            $table->string('bank_reference', 120)->nullable();
            $table->string('transaction_confirmation', 120)->nullable();

            $table->foreign('user_id')->references('id_usuario')->on('usuarios')->onDelete('cascade');
            $table->foreign('catalogo_id')->references('id_servicio')->on('servicios')->onDelete('restrict');
        });

        Schema::create('reservaciones', function (Blueprint $table) {
            $table->id('id_reservacion');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('catalogo_id');
            $table->date('fecha');
            $table->time('hora');
            $table->string('estado', 30)->default('pendiente');
            $table->text('observaciones')->nullable();
            $table->string('payment_method', 50)->nullable();
            $table->string('payment_status', 30)->default('pendiente_pago');
            $table->dateTime('paid_at')->nullable();
            $table->string('bank_reference', 120)->nullable();
            $table->string('transaction_confirmation', 120)->nullable();

            $table->foreign('user_id')->references('id_usuario')->on('usuarios')->onDelete('cascade');
            $table->foreign('catalogo_id')->references('id_servicio')->on('servicios')->onDelete('restrict');
            $table->index(['catalogo_id', 'fecha', 'hora', 'estado']);
        });

        Schema::create('favoritos', function (Blueprint $table) {
            $table->id('id_favorito');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('catalogo_id');

            $table->foreign('user_id')->references('id_usuario')->on('usuarios')->onDelete('cascade');
            $table->foreign('catalogo_id')->references('id_servicio')->on('servicios')->onDelete('cascade');
            $table->unique(['user_id', 'catalogo_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favoritos');
        Schema::dropIfExists('reservaciones');
        Schema::dropIfExists('apartados');
        Schema::dropIfExists('pedido_detalles');
        Schema::dropIfExists('pedidos');
    }
};
