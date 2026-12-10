<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * /novedades ordena las noticias por fecha (latest()) y el buscador filtra por fecha:
 * con el índice no hace falta recorrer y ordenar la tabla entera en cada visita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noticia', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('noticia', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
