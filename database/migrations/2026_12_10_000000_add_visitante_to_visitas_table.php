<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - visitante: huella (HMAC) de la IP, para contar una visita por IP por día
 *   sin guardar la IP legible.
 * - índices: el panel cuenta por fecha y el middleware busca por visitante + fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitas', function (Blueprint $table) {
            $table->string('visitante', 64)->nullable()->after('fecha');
            $table->index('fecha');
            $table->index(['visitante', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::table('visitas', function (Blueprint $table) {
            $table->dropIndex(['visitante', 'fecha']);
            $table->dropIndex(['fecha']);
            $table->dropColumn('visitante');
        });
    }
};
