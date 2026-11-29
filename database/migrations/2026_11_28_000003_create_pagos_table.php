<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->string('numero_transaccion', 32)->unique();
            $table->unsignedBigInteger('pedido_id');
            $table->unsignedBigInteger('user_id');
            $table->string('pasarela', 50);
            $table->string('metodo_pago', 30);
            $table->decimal('monto', 10, 2);
            $table->string('estado', 30)->default('Pendiente');
            $table->text('mensaje_pasarela')->nullable();
            $table->string('referencia_externa', 120)->nullable();
            $table->timestamp('pagado_en')->nullable();
            $table->timestamps();

            $table->foreign('pedido_id')->references('id_pedido')->on('pedidos')->restrictOnDelete();
            $table->foreign('user_id')->references('id_usuario')->on('usuarios')->restrictOnDelete();
            $table->index(['user_id', 'created_at']);
            $table->index(['pedido_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
