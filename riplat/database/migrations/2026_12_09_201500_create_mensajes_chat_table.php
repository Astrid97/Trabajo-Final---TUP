<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensajes_chat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuenta_id')
                ->constrained('cuentas')
                ->cascadeOnDelete();
            $table->enum('rol', ['user', 'bot']);
            $table->text('contenido');
            $table->timestamps();

            $table->index(['cuenta_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes_chat');
    }
};
