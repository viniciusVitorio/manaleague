<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\MatchLifeLog;
use App\Models\User;
use App\Services\CasualPodService;
use App\Services\ChallengeService;
use App\Services\PlayTimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tempo jogado no perfil: soma os games registrados pelo contador de vida nas partidas com resultado do jogador. */
class PlayTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_sums_counter_games_from_challenges_casual_tables_and_tournament_tables(): void
    {
        [$ana, $bia, $caio, $duda] = array_map(fn ($n) => $this->user($n), ['Ana', 'Bia', 'Caio', 'Duda']);

        // Desafio 1v1 com dois games: 10 min e 20 min (o fim do game é o último lance ou a última eliminação).
        $challenge = $this->casual($ana, $bia, 2, 0);
        $this->log('challenge', $challenge->id, [$ana, $bia], [
            ['winner' => 0, 'points' => [[0, 0, 20, 0], [600, 1, 0, 0]], 'out' => []],
            ['winner' => 0, 'points' => [[300, 1, 10, 0]], 'out' => [[1200, 1]]],
            // Game aberto e sem nenhum lance não conta.
            ['winner' => null, 'points' => [], 'out' => []],
        ]);

        // Mesa casual confirmada: 45 min.
        $pods = app(CasualPodService::class);
        $pod = $pods->create($ana, 'Commander');
        $pods->join($pod, $bia);
        $pods->join($pod, $caio);
        $pods->start($pod, $ana);
        $pods->report($pod, $ana, [$ana->playerProfile->id => 2, $bia->playerProfile->id => 1, $caio->playerProfile->id => 3]);
        $this->log('pod', $pod->id, [$ana, $bia, $caio], [['winner' => null, 'points' => [[2700, 2, 0, 0]], 'out' => []]]);

        // Mesa de torneio finalizada: 1h 05min.
        $tournament = $ana->tournaments()->create(['name' => 'Copa', 'format' => 'Commander', 'tournament_date' => now()->toDateString(),
            'status' => 'league', 'public_token' => Str::random(40), 'public_slug' => 'copa-'.Str::lower(Str::random(8)), 'invite_token' => Str::random(40)]);
        $ids = collect([$ana, $bia, $caio, $duda])->map(fn (User $u) => $tournament->players()->create(['name' => $u->name, 'player_profile_id' => $u->playerProfile->id])->id)->all();
        $match = $tournament->matches()->create(['round' => 1, 'stage' => 'league', 'bracket' => 'pod', 'status' => 'finished',
            'player_one_id' => $ids[0], 'pod_player_ids' => $ids, 'pod_scores' => array_combine($ids, [1, 2, 3, 4]), 'played_at' => now()]);
        $this->log('tournament', $match->id, $ids, [['winner' => null, 'points' => [[100, 1, 30, 0]], 'out' => [[3900, 3]]]]);

        // Partida de outras pessoas não entra na conta da Ana.
        $other = $this->casual($bia, $caio, 2, 1);
        $this->log('challenge', $other->id, [$bia, $caio], [['winner' => 0, 'points' => [[5000, 1, 0, 0]], 'out' => []]]);

        $time = app(PlayTimeService::class)->for($ana->playerProfile);

        $this->assertSame(4, $time['games']);
        $this->assertSame(600 + 1200 + 2700 + 3900, $time['seconds']);
        $this->assertSame(3900, $time['longest']);
        $this->assertSame(2100, $time['average']);
        $this->assertSame('2h 20min', PlayTimeService::label($time['seconds']));
        $this->assertSame('35min', PlayTimeService::label($time['average']));
        $this->assertSame('0min', PlayTimeService::label(20));
        $this->assertSame(5000, app(PlayTimeService::class)->for($caio->playerProfile)['longest']);
    }

    public function test_profile_shows_the_time_played_and_hides_it_without_counter_games(): void
    {
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $this->actingAs($ana)->get(route('profiles.show', $ana->playerProfile))->assertOk()->assertDontSee('no contador de vida');

        $challenge = $this->casual($ana, $bia, 2, 0);
        $this->log('challenge', $challenge->id, [$ana, $bia], [
            ['winner' => 0, 'points' => [[3600, 1, 0, 0]], 'out' => []],
            ['winner' => 0, 'points' => [[1500, 1, 0, 0]], 'out' => []],
        ]);

        // Quem visita vê o mesmo número do dono.
        foreach ([$ana, $bia] as $viewer) {
            $this->actingAs($viewer)->get(route('profiles.show', $ana->playerProfile))->assertOk()
                ->assertSee('1h 25min')->assertSee('no contador de vida')->assertSee('2 games')
                ->assertSee('média 42min')->assertSee('mais longo 1h 00min');
        }
        $this->actingAs($ana)->get(route('profiles.index'))->assertOk()->assertSee('1h 25min');
    }

    private function log(string $type, int $id, array $seats, array $games): void
    {
        MatchLifeLog::create(['match_type' => $type, 'match_id' => $id, 'starting_life' => 20,
            'seats' => array_map(fn ($s) => $s instanceof User ? $s->playerProfile->id : $s, $seats), 'games' => $games]);
    }

    private function user(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->ensurePlayerProfile()->update(['nickname' => $name]);

        return $user->fresh();
    }

    private function casual(User $from, User $to, int $one, int $two): Challenge
    {
        $from->friendProfiles()->syncWithoutDetaching([$to->playerProfile->id => ['status' => 'accepted']]);
        $to->friendProfiles()->syncWithoutDetaching([$from->playerProfile->id => ['status' => 'accepted']]);
        $service = app(ChallengeService::class);
        $challenge = $service->create($from, $to->playerProfile, 'Pauper', 3, now()->addDay());
        $service->transition($challenge, $to, 'accept');
        $match = $service->report($challenge, $from, $one, $two);
        $service->review($challenge, $to, 'confirm', $match->revision);

        return $challenge;
    }
}
