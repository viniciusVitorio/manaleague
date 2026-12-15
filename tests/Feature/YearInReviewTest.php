<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\MatchLifeLog;
use App\Models\ProfileAchievement;
use App\Models\RankedSeason;
use App\Models\RatingTransaction;
use App\Models\User;
use App\Services\ChallengeService;
use App\Services\YearInReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Retrospectiva do ano: só partidas confirmadas do ano, rival, deck, Ranked, conquistas, contador de vida e o aviso no painel. */
class YearInReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_counts_only_the_matches_of_the_year_and_finds_the_rival(): void
    {
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $caio = $this->user('Caio');

        // Novembro: três séries contra a Bia (2 vitórias) e uma contra o Caio.
        $this->travelTo('2026-11-10 15:00:00');
        $this->casual($ana, $bia, 2, 1);
        $this->casual($ana, $bia, 0, 2);
        $this->casual($ana, $bia, 2, 0);
        $this->casual($ana, $caio, 2, 0);
        // Janeiro do ano seguinte não entra em 2026.
        $this->travelTo('2027-01-05 15:00:00');
        $this->casual($ana, $caio, 0, 2);

        $review = app(YearInReviewService::class)->for($ana->playerProfile, 2026);

        $this->assertSame([4, 3, 1, 75], [$review['played'], $review['wins'], $review['losses'], $review['winrate']]);
        $this->assertFalse($review['short']);
        $this->assertSame(11, $review['top_month']);
        $this->assertSame(4, $review['months'][11]);
        $this->assertSame($bia->playerProfile->id, $review['rival']['profile']->id);
        $this->assertSame([3, 2, 1], [$review['rival']['played'], $review['rival']['wins'], $review['rival']['losses']]);
        $this->assertSame(4, $review['by_kind']['casual']);

        $this->actingAs($ana)->get(route('year-review.show', 2026))->assertOk()
            ->assertSeeInOrder(['Seu 2026 no ManaLeague', 'Em 2026 você jogou', 'partidas confirmadas', 'Seu mês mais intenso', 'Novembro',
                'Rival do ano', 'Bia', 'Vocês se enfrentaram 3 vezes', 'Retrospectiva 2026', 'Compartilhar imagem', 'Baixar imagem'])
            ->assertSee('id="yir-data"', false);
    }

    public function test_deck_of_the_year_counts_only_decks_still_saved_on_the_profile(): void
    {
        $this->travelTo('2026-10-20 20:00:00');
        $owner = $this->user('Org');
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $elves = $ana->playerProfile->decks()->create(['name' => 'Elfos Verdes', 'format' => 'Pauper']);
        $gone = $ana->playerProfile->decks()->create(['name' => 'Burn', 'format' => 'Pauper']);

        // Copa 1: três partidas com um deck só digitado na inscrição e uma com um deck apagado depois. Nenhum dos dois conta.
        $this->event($owner, 'Copa 1', $ana, $bia, ['deck_name' => 'Faeries', 'deck_colors' => 'UB'], [[2, 0], [2, 1], [0, 2]]);
        $this->event($owner, 'Copa 1b', $ana, $bia, ['deck_name' => 'Burn', 'deck_colors' => 'R', 'deck_id' => $gone->id], [[2, 0]]);
        $gone->delete();
        // Copa 2: duas partidas com o deck cadastrado.
        $this->event($owner, 'Copa 2', $ana, $bia, ['deck_name' => 'Elfos', 'deck_colors' => 'G', 'deck_id' => $elves->id], [[2, 1], [1, 2]]);

        $review = app(YearInReviewService::class)->for($ana->playerProfile, 2026);

        $this->assertSame(['Elfos Verdes', 'G', 2, 1, 1, 1], [$review['deck']['name'], $review['deck']['colors'], $review['deck']['played'],
            $review['deck']['wins'], $review['deck']['losses'], $review['deck']['events']]);
        $this->assertSame(['played' => 3, 'titles' => 0], $review['events']);
        $this->assertSame($bia->playerProfile->id, $review['rival']['profile']->id);

        $this->actingAs($ana)->get(route('year-review.show', 2026))->assertOk()
            ->assertSeeInOrder(['Deck do ano', 'Elfos Verdes', 'Recorde', '1–1', 'Eventos', 'eventos disputados'])
            ->assertDontSee('Faeries');
    }

    public function test_without_a_saved_deck_the_review_skips_the_deck_of_the_year(): void
    {
        $this->travelTo('2026-10-20 20:00:00');
        $ana = $this->user('Ana');
        $this->event($this->user('Org'), 'Copa', $ana, $this->user('Bia'), ['deck_name' => 'Faeries', 'deck_colors' => 'UB'], [[2, 0], [2, 1], [0, 2]]);

        $this->assertNull(app(YearInReviewService::class)->for($ana->playerProfile, 2026)['deck']);
        $this->actingAs($ana)->get(route('year-review.show', 2026))->assertOk()->assertDontSee('Deck do ano');
    }

    public function test_ranked_peak_achievements_and_life_counter_time_stay_inside_the_year(): void
    {
        config(['ranked.enabled' => true]);
        $this->travelTo('2026-12-01 21:00:00');
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $challenge = $this->casual($ana, $bia, 2, 0);
        MatchLifeLog::create(['match_type' => 'challenge', 'match_id' => $challenge->id, 'recorded_by' => $ana->id, 'starting_life' => 20,
            'seats' => [$ana->playerProfile->id, $bia->playerProfile->id],
            'games' => [['winner' => 0, 'points' => [[0, 0, 20, 0], [300, 1, 12, 0], [610, 1, 0, 0]], 'out' => []]]]);

        // ELO: o pico de 2026 é 652; o de 2025 não conta.
        $season = RankedSeason::create(['name' => 'T1', 'slug' => 't1-'.Str::random(4), 'status' => 'active', 'scope' => 'global',
            'starts_at' => now()->subYear(), 'ends_at' => now()->addMonth(), 'rules_version' => 'elo-v2']);
        foreach ([['2025-12-20 12:00:00', 700], ['2026-11-02 12:00:00', 652], ['2026-11-09 12:00:00', 631]] as [$date, $rating]) {
            RatingTransaction::create(['season_id' => $season->id, 'format' => 'Pauper', 'player_profile_id' => $ana->playerProfile->id,
                'rating_before' => 600, 'rating_after' => $rating, 'delta' => $rating - 600, 'k_factor' => 32, 'event_type' => 'correction',
                'correction_seq' => $rating, 'rules_version' => 'elo-v2', 'effective_at' => $date]);
        }
        // Conquista de 2025 fica de fora.
        ProfileAchievement::query()->where('player_profile_id', $ana->playerProfile->id)->delete();
        $ana->playerProfile->achievements()->create(['achievement' => 'secret_tribal', 'unlocked_at' => '2025-06-01 12:00:00']);
        $ana->playerProfile->achievements()->create(['achievement' => 'first_win', 'unlocked_at' => '2026-11-20 12:00:00']);

        $review = app(YearInReviewService::class)->for($ana->playerProfile, 2026);

        $this->assertSame(652, $review['ranked']['rating']);
        $this->assertSame('Pauper', $review['ranked']['format']);
        $this->assertSame(1, $review['achievements']['count']);
        $this->assertSame('First Blood', $review['achievements']['items'][0]['name']);
        $this->assertSame(['games' => 1, 'minutes' => 10], $review['life']);
    }

    public function test_few_matches_show_the_short_review_with_an_invite_to_play(): void
    {
        $this->travelTo('2026-12-02 19:00:00');
        $ana = $this->user('Ana');
        $this->casual($ana, $this->user('Bia'), 2, 0);

        $this->actingAs($ana)->get(route('year-review.show', 2026))->assertOk()
            ->assertSee('Sua temporada ainda está começando')
            ->assertSee(route('challenges.create'), false)
            ->assertDontSee('Rival do ano')
            ->assertDontSee('Compartilhar imagem')
            ->assertDontSee('id="yir-data"', false);
    }

    public function test_only_signed_in_players_open_their_own_review_for_available_years(): void
    {
        $this->travelTo('2026-12-02 19:00:00');
        $ana = $this->user('Ana');

        $this->get(route('year-review.show', 2026))->assertRedirect(route('login'));
        $this->actingAs($ana)->get(route('year-review.show', 2025))->assertNotFound();
        $this->actingAs($ana)->get(route('year-review.show', 2027))->assertNotFound();
        $this->actingAs($ana)->get(route('year-review.latest'))->assertRedirect(route('year-review.show', 2026));
    }

    public function test_dashboard_announces_the_review_only_in_december_and_january(): void
    {
        $ana = $this->user('Ana');

        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs($ana)->get(route('dashboard'))->assertOk()
            ->assertSee('Sua retrospectiva 2026 chegou')->assertSee(route('year-review.show', 2026), false);

        $this->travelTo('2027-01-20 10:00:00');
        $this->actingAs($ana)->get(route('dashboard'))->assertOk()->assertSee('Sua retrospectiva 2026 chegou');
        $this->actingAs($ana)->get(route('year-review.latest'))->assertRedirect(route('year-review.show', 2026));

        $this->travelTo('2027-03-01 10:00:00');
        $this->actingAs($ana)->get(route('dashboard'))->assertOk()->assertDontSee('Sua retrospectiva');
    }

    private function user(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->ensurePlayerProfile()->update(['nickname' => $name]);

        return $user->fresh();
    }

    /** Desafio casual confirmado entre amigos: $from reporta, $to confirma. */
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

    /** Evento com Ana e Bia; $anaEntry vai na inscrição da Ana e $games traz o placar de cada partida (Ana x Bia). */
    private function event(User $owner, string $name, User $ana, User $bia, array $anaEntry, array $games): void
    {
        $tournament = $owner->tournaments()->create(['name' => $name, 'format' => 'Pauper', 'tournament_date' => now()->toDateString(), 'status' => 'league',
            'public_token' => Str::random(40), 'public_slug' => Str::slug($name).'-'.Str::lower(Str::random(8)), 'invite_token' => Str::random(40)]);
        $pAna = $tournament->players()->create(['name' => 'Ana', 'player_profile_id' => $ana->playerProfile->id] + $anaEntry);
        $pBia = $tournament->players()->create(['name' => 'Bia', 'player_profile_id' => $bia->playerProfile->id, 'deck_name' => 'Elfos', 'deck_colors' => 'G']);
        foreach ($games as $round => [$one, $two]) {
            $tournament->matches()->create(['round' => $round + 1, 'stage' => 'league', 'status' => 'finished', 'player_one_id' => $pAna->id,
                'player_two_id' => $pBia->id, 'player_one_games' => $one, 'player_two_games' => $two, 'played_at' => now()]);
        }
    }
}
