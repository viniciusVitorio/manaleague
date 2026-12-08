<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // tokens: os tokens que a carta cria (all_parts do Scryfall), com nome, tipo, P/T, cor e imagem, para a seção
        // Tokens do deck. Nula = ainda não consultada (cartas antigas); o comando cards:sync-tokens preenche.
        // power_toughness: "1/1" do token (ou criatura), para diferenciar um Goblin 1/1 de um Goblin 2/2.
        Schema::table('deck_cards', function (Blueprint $table): void {
            $table->json('tokens')->nullable()->after('pauper_legality');
            $table->string('power_toughness', 20)->nullable()->after('type_line');
        });
    }

    public function down(): void
    {
        Schema::table('deck_cards', function (Blueprint $table): void {
            $table->dropColumn(['tokens', 'power_toughness']);
        });
    }
};
