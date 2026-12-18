<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identificador generado por el cliente (PWA) para que un movimiento
     * cargado sin conexion no se registre dos veces al sincronizar.
     */
    public function up(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('estado');
            $table->unique(['cuenta_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->dropUnique(['cuenta_id', 'client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
