<?php

namespace App\Services;

use App\Models\MatchLifeLog;
use App\Models\PlayerProfile;
use Illuminate\Support\Collection;

/**
 * Tempo de jogo registrado pelo contador de vida. Só conta partida jogada no contador: quem só lança o placar não tem tempo.
 * A duração de um game vai do início até o último lance ou a última eliminação registrada.
 */
class PlayTimeService
{
    public function __construct(private readonly PlayerStatsService $stats) {}

    /** @return array{games: int, seconds: int, average: int, longest: int} das partidas com resultado do perfil (1v1 e mesas) */
    public function for(PlayerProfile $profile): array
    {
        $sources = $this->stats->resultsFor($profile)->reject(fn (array $r) => $r['bye'])->pluck('source')
            ->concat($this->stats->tableResultsFor($profile)->pluck('source'));

        return $this->fromSources($sources);
    }

    /** @param  Collection<int, array{0: string, 1: int}|null>  $sources  partidas de origem ([tipo, id]) */
    public function fromSources(Collection $sources): array
    {
        $durations = [];
        $sources->filter()->unique(fn (array $s) => $s[0].':'.$s[1])->groupBy(0)
            ->each(function (Collection $group, string $type) use (&$durations) {
                MatchLifeLog::query()->where('match_type', $type)->whereIn('match_id', $group->pluck(1))->get(['games'])
                    ->each(function (MatchLifeLog $log) use (&$durations) {
                        foreach ($log->games ?? [] as $game) {
                            $times = array_merge(array_column($game['points'] ?? [], 0), array_column($game['out'] ?? [], 0));
                            if ($times !== []) {
                                $durations[] = max(0, (int) max($times));
                            }
                        }
                    });
            });

        $games = count($durations);
        $seconds = array_sum($durations);

        return ['games' => $games, 'seconds' => $seconds, 'average' => $games ? intdiv($seconds, $games) : 0, 'longest' => $games ? max($durations) : 0];
    }

    /** "2h 05min" ou "42min" (minutos inteiros, arredondados para baixo). */
    public static function label(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);

        return $minutes >= 60 ? sprintf('%dh %02dmin', intdiv($minutes, 60), $minutes % 60) : $minutes.'min';
    }
}
