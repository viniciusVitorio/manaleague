<?php

namespace App\Services;

use App\Models\Deck;
use App\Models\MatchLifeLog;
use App\Models\PlayerProfile;
use App\Models\ProfileAchievement;
use App\Models\RatingTransaction;
use App\Models\Tournament;
use App\Services\Ranked\RankTierResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Retrospectiva do ano de um jogador. Usa as mesmas partidas das estatísticas do perfil
 * (PlayerStatsService::resultsFor), recortadas pelo ano no fuso do app. BYE não é partida jogada.
 */
class YearInReviewService
{
    /** O ManaLeague começou em 2026: antes disso não há retrospectiva. */
    public const FIRST_YEAR = 2026;

    /** Com menos partidas que isso a retrospectiva vira a versão curta, com convite para jogar. */
    public const MIN_MATCHES = 3;

    /** Rival do ano precisa de pelo menos esse número de partidas contra a mesma pessoa. */
    public const MIN_RIVAL_MATCHES = 2;

    public const MONTHS = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function __construct(
        private readonly PlayerStatsService $stats,
        private readonly DeckBuilderService $decks,
        private readonly TournamentChampionService $champions,
    ) {}

    /** Ano que o painel anuncia: em dezembro, o ano que termina; em janeiro, ainda o anterior. Fora disso, nenhum. */
    public function seasonYear(?CarbonImmutable $now = null): ?int
    {
        $now ??= CarbonImmutable::now(config('app.timezone'));
        $year = match ($now->month) {
            12 => $now->year,
            1 => $now->year - 1,
            default => null,
        };

        return $year !== null && $year >= self::FIRST_YEAR ? $year : null;
    }

    /** Anos que podem ser abertos: do primeiro ano do ManaLeague até o atual. */
    public function available(int $year): bool
    {
        return $year >= self::FIRST_YEAR && $year <= CarbonImmutable::now(config('app.timezone'))->year;
    }

    /**
     * @return array{year: int, short: bool, played: int, wins: int, losses: int, draws: int, winrate: int, best_streak: int,
     *     by_kind: array<string, int>, months: array<int, int>, top_month: ?int, deck: ?array, rival: ?array,
     *     events: array{played: int, titles: int}, ranked: ?array, achievements: array{count: int, items: list<array>}, life: ?array}
     */
    public function for(PlayerProfile $profile, int $year): array
    {
        $from = CarbonImmutable::create($year, 1, 1, 0, 0, 0, config('app.timezone'));
        $until = $from->addYear();
        $inYear = fn ($date) => $date !== null && $date->greaterThanOrEqualTo($from) && $date->lessThan($until);

        $results = $this->stats->resultsFor($profile)->filter(fn (array $r) => $inYear($r['date']));
        $played = $results->reject(fn (array $r) => $r['bye'])->values();
        $record = $this->stats->aggregate($played);

        return [
            'year' => $year,
            'short' => $record['played'] < self::MIN_MATCHES,
            'played' => $record['played'],
            'wins' => $record['wins'],
            'losses' => $record['losses'],
            'draws' => $record['draws'],
            'winrate' => $record['winrate'],
            'best_streak' => $record['best_streak'],
            'by_kind' => collect(PlayerStatsService::KINDS)->map(fn (string $label, string $kind) => $played->where('kind', $kind)->count())->all(),
            ...$this->months($played),
            'deck' => $this->deckOfTheYear($profile, $played),
            'rival' => $this->rival($played),
            'events' => $this->events($profile, $year),
            'ranked' => $this->rankedPeak($profile, $from, $until),
            'achievements' => $this->achievements($profile, $from, $until),
            'life' => $this->life($played),
        ];
    }

    /** @return array{months: array<int, int>, top_month: ?int} partidas por mês e o mês com mais partidas (o primeiro, no empate) */
    private function months(Collection $played): array
    {
        $months = array_fill(1, 12, 0);
        foreach ($played as $result) {
            $months[$result['date']->timezone(config('app.timezone'))->month]++;
        }
        $top = max($months) > 0 ? array_search(max($months), $months, true) : null;

        return ['months' => $months, 'top_month' => $top];
    }

    /**
     * Deck com mais partidas em eventos no ano (desafio e Ranked não guardam deck).
     * Só entra deck que continua cadastrado no perfil: nome digitado na inscrição ou deck apagado depois ficam de fora.
     */
    private function deckOfTheYear(PlayerProfile $profile, Collection $played): ?array
    {
        $rows = $played->where('kind', 'tournament')->filter(fn (array $r) => filled($r['deck']['id'] ?? null));
        $decks = Deck::query()->where('player_profile_id', $profile->id)->whereIn('id', $rows->pluck('deck.id')->unique())->get()->keyBy('id');
        $groups = $rows->filter(fn (array $r) => $decks->has($r['deck']['id']))->groupBy(fn (array $r) => $r['deck']['id']);
        if ($groups->isEmpty()) {
            return null;
        }

        $best = $groups->sortByDesc(fn (Collection $rows) => [$rows->count(), $rows->filter(fn ($r) => $r['for'] > $r['against'])->count()])->first();
        $last = $best->last()['deck'];
        $deck = $decks->get($last['id']);

        return [
            'name' => $deck->name,
            'colors' => $last['colors'] ?: $deck->computedColors(),
            'played' => $best->count(),
            'wins' => $best->filter(fn ($r) => $r['for'] > $r['against'])->count(),
            'losses' => $best->filter(fn ($r) => $r['for'] < $r['against'])->count(),
            'events' => $best->pluck('tournament')->unique()->count(),
            'art' => $this->decks->coverOf($deck),
        ];
    }

    /** Quem você mais enfrentou no ano; no empate, o confronto mais recente. */
    private function rival(Collection $played): ?array
    {
        $groups = $played->filter(fn (array $r) => ! empty($r['opponent']))->groupBy('opponent')
            ->filter(fn (Collection $rows) => $rows->count() >= self::MIN_RIVAL_MATCHES);
        if ($groups->isEmpty()) {
            return null;
        }

        $rows = $groups->sortByDesc(fn (Collection $rows) => [$rows->count(), $rows->last()['date']->getTimestamp()])->first();
        $profile = PlayerProfile::query()->find($rows->first()['opponent']);
        if (! $profile) {
            return null;
        }

        return [
            'profile' => $profile,
            'played' => $rows->count(),
            'wins' => $rows->filter(fn ($r) => $r['for'] > $r['against'])->count(),
            'losses' => $rows->filter(fn ($r) => $r['for'] < $r['against'])->count(),
        ];
    }

    /** Eventos com inscrição no ano (pela data do evento) e quantos terminaram com título. */
    private function events(PlayerProfile $profile, int $year): array
    {
        // tournament_date é só a data (sem hora): compara o ano direto, sem passar pelo fuso.
        $tournaments = $profile->entries()->with('tournament')->get()->pluck('tournament')->filter()->unique('id')
            ->filter(fn (Tournament $t) => ($t->tournament_date?->year ?? $t->created_at->timezone(config('app.timezone'))->year) === $year);
        $titles = $tournaments->filter(fn (Tournament $t) => $this->champions->for($t)?->player_profile_id === $profile->id)->count();

        return ['played' => $tournaments->count(), 'titles' => $titles];
    }

    /** Maior ELO alcançado no ano, em qualquer formato. */
    private function rankedPeak(PlayerProfile $profile, CarbonImmutable $from, CarbonImmutable $until): ?array
    {
        if (! config('ranked.enabled')) {
            return null;
        }
        $peak = RatingTransaction::query()->where('player_profile_id', $profile->id)
            ->where('effective_at', '>=', $from->utc())->where('effective_at', '<', $until->utc())
            ->orderByDesc('rating_after')->orderBy('effective_at')->first();
        if (! $peak) {
            return null;
        }

        return ['rating' => $peak->rating_after, 'format' => $peak->format, 'division' => app(RankTierResolver::class)->resolve($peak->rating_after)['division']];
    }

    /** @return array{count: int, items: list<array{icon: string, name: string}>} conquistas desbloqueadas no ano, da mais antiga à mais nova */
    private function achievements(PlayerProfile $profile, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $definitions = AchievementService::definitions();
        $items = ProfileAchievement::query()->where('player_profile_id', $profile->id)
            ->where('unlocked_at', '>=', $from->utc())->where('unlocked_at', '<', $until->utc())
            ->orderBy('unlocked_at')->pluck('achievement')
            ->filter(fn (string $key) => isset($definitions[$key]))
            ->map(fn (string $key) => ['icon' => $definitions[$key][0], 'name' => $definitions[$key][1]])->values();

        return ['count' => $items->count(), 'items' => $items->all()];
    }

    /** Games e minutos registrados pelo contador de vida nas partidas do ano. */
    private function life(Collection $played): ?array
    {
        $games = $seconds = 0;
        $played->pluck('source')->filter()->groupBy(0)->each(function (Collection $sources, string $type) use (&$games, &$seconds) {
            MatchLifeLog::query()->where('match_type', $type)->whereIn('match_id', $sources->pluck(1))->get()
                ->each(function (MatchLifeLog $log) use (&$games, &$seconds) {
                    foreach ($log->games ?? [] as $game) {
                        $times = collect($game['points'] ?? [])->pluck(0)->concat(collect($game['out'] ?? [])->pluck(0));
                        if ($times->isEmpty()) {
                            continue;
                        }
                        $games++;
                        $seconds += (int) $times->max();
                    }
                });
        });

        return $games > 0 ? ['games' => $games, 'minutes' => (int) round($seconds / 60)] : null;
    }
}
