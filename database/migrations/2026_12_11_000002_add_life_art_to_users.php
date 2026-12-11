<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Arte de comandante no contador de vida (Preferências): {scryfall_id, name, url do recorte de arte}. Aparece no fundo
// do lugar da pessoa nos contadores de Commander/Brawl; na mesa dá para trocar só para aquela partida.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('life_art')->nullable()->after('life_color');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('life_art'));
    }
};
