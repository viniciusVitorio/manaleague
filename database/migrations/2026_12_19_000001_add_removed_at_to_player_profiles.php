<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Conta excluída: o perfil fica sem nenhum dado pessoal (só para as partidas e o ELO dos adversários) e não abre mais.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_profiles', fn (Blueprint $table) => $table->timestamp('removed_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('player_profiles', fn (Blueprint $table) => $table->dropColumn('removed_at'));
    }
};
