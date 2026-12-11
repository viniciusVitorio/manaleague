<?php

namespace App\Services;

use App\Models\CasualPod;
use App\Models\PlayerProfile;
use App\Models\User;
use App\Services\Community\CommunityEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mesa Commander casual: quem cria ganha um link/QR e a mesa fica na sala de espera; qualquer pessoa com conta que abrir
 * o link entra (não precisa ser amiga: o link é o convite). Quem criou começa a mesa com 3 a 6 jogadores; aí a porta
 * fecha. Qualquer jogador lança as posições e o resultado já vale, sem pedir confirmação aos outros (eles só recebem o
 * resultado no sino). Não mexe em ELO nem nas estatísticas de eventos.
 */
class CasualPodService
{
    public function create(User $actor, string $format): CasualPod
    {
        $format = trim($format);
        $this->require($format !== '' && mb_strlen($format) <= 60, 'Informe o formato.');
        $me = $actor->ensurePlayerProfile();

        return DB::transaction(function () use ($me, $format) {
            do {
                $code = Str::random(10);
            } while (CasualPod::where('code', $code)->exists());
            $pod = CasualPod::create(['creator_id' => $me->id, 'code' => $code, 'format' => $format, 'status' => 'lobby']);
            $pod->players()->attach($me->id, ['seat' => 0]);

            return $pod->load('players', 'creator');
        });
    }

    /** Entra pelo link. Quem já está na mesa só volta para a sala. */
    public function join(CasualPod $pod, User $actor): CasualPod
    {
        $me = $actor->ensurePlayerProfile();

        return DB::transaction(function () use ($pod, $me) {
            $pod = CasualPod::query()->lockForUpdate()->with('players')->findOrFail($pod->id);
            if ($pod->players->contains('id', $me->id)) {
                return $pod;
            }
            $this->require($pod->status === 'lobby', 'Esta mesa já começou ou foi encerrada.');
            $this->require($pod->players->count() < CasualPod::MAX_PLAYERS, 'A mesa está cheia ('.CasualPod::MAX_PLAYERS.' jogadores).');
            $pod->players()->attach($me->id, ['seat' => (int) $pod->players->max('pivot.seat') + 1]);
            $pod->touch();

            return $pod->load('players');
        });
    }

    /** Na sala de espera: o jogador sai, ou quem criou tira alguém. Os lugares seguintes andam uma cadeira. */
    public function remove(CasualPod $pod, User $actor, PlayerProfile $profile): CasualPod
    {
        return DB::transaction(function () use ($pod, $actor, $profile) {
            $pod = CasualPod::query()->lockForUpdate()->with(['players', 'creator'])->findOrFail($pod->id);
            $self = (int) $profile->account_user_id === (int) $actor->id;
            abort_unless(($self || $pod->isCreator($actor)) && $pod->players->contains('id', $profile->id), 403);
            abort_if((int) $profile->id === (int) $pod->creator_id, 403);
            $this->require($pod->status === 'lobby', 'Com a mesa em jogo ninguém sai mais.');
            $pod->players()->detach($profile->id);
            foreach ($pod->players->reject(fn ($p) => $p->id === $profile->id)->values() as $seat => $p) {
                $pod->players()->updateExistingPivot($p->id, ['seat' => $seat]);
            }
            $pod->touch();

            return $pod->load('players');
        });
    }

    /** Quem criou fecha a porta e a mesa começa (todo mundo vai para o contador de vida). */
    public function start(CasualPod $pod, User $actor): CasualPod
    {
        return DB::transaction(function () use ($pod, $actor) {
            $pod = CasualPod::query()->lockForUpdate()->with(['players', 'creator'])->findOrFail($pod->id);
            abort_unless($pod->isCreator($actor), 403);
            $this->require($pod->status === 'lobby', 'Esta mesa já começou ou foi encerrada.');
            $this->require($pod->players->count() >= CasualPod::MIN_PLAYERS,
                'Faltam jogadores: a mesa começa com '.CasualPod::MIN_PLAYERS.' a '.CasualPod::MAX_PLAYERS.' (para 1v1, use um desafio).');
            $pod->update(['status' => 'playing']);

            return $pod;
        });
    }

    /**
     * Lança as posições (pelo contador ou pelo cartão) e encerra a mesa na hora. Só uma vez: o segundo celular que
     * mandar o mesmo fim de mesa recebe erro e a classificação não muda.
     *
     * @param  array<int|string, int|string>  $placements  perfil => posição (1 = venceu)
     */
    public function report(CasualPod $pod, User $actor, array $placements): CasualPod
    {
        $pod = DB::transaction(function () use ($pod, $actor, $placements) {
            $pod = CasualPod::query()->lockForUpdate()->with('players')->findOrFail($pod->id);
            abort_unless($pod->involves($actor), 403);
            $this->require($pod->status === 'playing', match ($pod->status) {
                'confirmed' => 'O resultado desta mesa já foi lançado.',
                'lobby' => 'A mesa ainda não começou.',
                default => 'Esta mesa não está mais em jogo.',
            });
            $seats = $pod->seatProfileIds();
            $clean = [];
            foreach ($placements as $profileId => $place) {
                $this->require(is_numeric($profileId) && is_numeric($place), 'Posições inválidas.');
                $clean[(int) $profileId] = (int) $place;
            }
            $given = array_keys($clean);
            sort($given);
            $expected = $seats;
            sort($expected);
            $ranks = array_values($clean);
            sort($ranks);
            $this->require($given === $expected && $ranks === range(1, count($seats)), 'Informe uma posição diferente para cada jogador da mesa.');
            ksort($clean);
            $pod->update(['status' => 'confirmed', 'placements' => $clean, 'reported_by' => $actor->id, 'confirmed_at' => now()]);

            return $pod;
        });
        app(CommunityEvents::class)->podFinished($pod, $actor);

        return $pod;
    }

    public function cancel(CasualPod $pod, User $actor): CasualPod
    {
        return DB::transaction(function () use ($pod, $actor) {
            $pod = CasualPod::query()->lockForUpdate()->with(['players', 'creator'])->findOrFail($pod->id);
            abort_unless($pod->isCreator($actor), 403);
            $this->require(in_array($pod->status, ['lobby', 'playing'], true), 'Com o resultado lançado a mesa não pode mais ser cancelada.');
            $pod->update(['status' => 'cancelled']);

            return $pod;
        });
    }

    /** Mesas em que a conta sentou (com os jogadores), mais recente primeiro. */
    public function query(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $id = $user->ensurePlayerProfile()->id;

        return CasualPod::query()->whereHas('players', fn ($q) => $q->whereKey($id))->with(['players', 'creator'])->latest()->latest('id');
    }

    /**
     * Linhas do ponto de vista de quem vê (Desafios e Minhas partidas): o estado em palavras, se falta uma ação sua,
     * sua posição e o resto da mesa.
     *
     * @return \Illuminate\Support\Collection<int, array>
     */
    public function rows(User $user, $pods): \Illuminate\Support\Collection
    {
        return collect($pods)->map(function (CasualPod $pod) use ($user) {
            $me = $pod->profileOf($user);
            $place = $me && $pod->status === 'confirmed' ? $pod->placeOf($me->id) : null;
            [$label, $tone, $needsMe] = match ($pod->status) {
                'lobby' => ['Aguardando jogadores', 'neutral', $me && $pod->creator_id === $me->id],
                'playing' => ['Em jogo', 'info', true],
                'confirmed' => [$place ? $place.'º lugar' : 'Encerrada', $place === 1 ? 'success' : 'neutral', false],
                default => [$pod->statusLabel(), 'neutral', false],
            };

            return ['kind' => 'pod', 'pod' => $pod, 'me' => $me, 'others' => $pod->players->reject(fn ($p) => $me && $p->id === $me->id)->values(),
                'open' => $pod->isOpen(), 'label' => $label, 'tone' => $tone, 'needs_me' => $needsMe, 'myPlace' => $place,
                'is_creator' => $me && $pod->creator_id === $me->id,
                'href' => $pod->url(), 'detailUrl' => $pod->isOpen() ? null : route('matches.detail', ['pod', $pod->id]),
                'date' => $pod->confirmed_at ?? $pod->updated_at, 'result' => null];
        })->values();
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['pod' => $message]);
        }
    }
}
