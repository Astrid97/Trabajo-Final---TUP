<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Version de cada movimiento: aumenta con cada modificacion. La PWA
     * envia la version que conocia al editar o eliminar sin conexion, y asi
     * el servidor detecta si el movimiento cambio mientras tanto.
     *
     * El indice (cuenta_id, updated_at) acelera la sincronizacion, que pide
     * los movimientos modificados desde la ultima vez.
     */
    public function up(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1)->after('estado');
            $table->index(['cuenta_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->dropIndex(['cuenta_id', 'updated_at']);
            $table->dropColumn('version');
        });
    }
};
