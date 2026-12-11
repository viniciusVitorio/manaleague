<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mesa Commander casual: partida multiplayer sem torneio. Quem cria ganha um link/QR (code); os jogadores entram por ele
// na sala de espera (lobby), quem criou começa a mesa (playing) e, quando alguém lança as posições (placements:
// perfil => posição), o resultado já vale (confirmed), sem pedir confirmação aos outros.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('casual_pods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('creator_id')->constrained('player_profiles')->cascadeOnDelete();
            $table->string('code', 16)->unique();
            $table->string('format', 60)->default('Commander');
            $table->string('status', 16)->default('lobby');
            $table->json('placements')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('casual_pod_players', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('casual_pod_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('seat');
            $table->unique(['casual_pod_id', 'player_profile_id']);
            $table->unique(['casual_pod_id', 'seat']);
            $table->index('player_profile_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('casual_pod_players');
        Schema::dropIfExists('casual_pods');
    }
};
