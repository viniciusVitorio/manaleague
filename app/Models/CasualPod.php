<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Mesa Commander casual (3 a 6 jogadores, sem torneio). Ver CasualPodService.
 * Status: lobby (sala de espera, entra-se pelo link) → playing (em jogo) → confirmed (posições lançadas por qualquer
 * jogador; valem na hora) ou cancelled.
 */
class CasualPod extends Model
{
    public const MIN_PLAYERS = 3;

    public const MAX_PLAYERS = 6;

    public const OPEN = ['lobby', 'playing'];

    protected $guarded = ['id'];

    protected $attributes = ['format' => 'Commander', 'status' => 'lobby'];

    protected function casts(): array
    {
        return ['placements' => 'array', 'confirmed_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(PlayerProfile::class, 'creator_id');
    }

    /** Jogadores na ordem dos lugares da mesa (o criador é o lugar 0). */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(PlayerProfile::class, 'casual_pod_players')->withPivot('seat')->orderBy('casual_pod_players.seat');
    }

    /** @return list<int> */
    public function seatProfileIds(): array
    {
        return $this->players->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function involves(User $user): bool
    {
        return $this->players->contains(fn (PlayerProfile $p) => (int) $p->account_user_id === (int) $user->id);
    }

    public function profileOf(User $user): ?PlayerProfile
    {
        return $this->players->first(fn (PlayerProfile $p) => (int) $p->account_user_id === (int) $user->id);
    }

    public function placeOf(int $profileId): ?int
    {
        $place = ($this->placements ?? [])[$profileId] ?? null;

        return $place === null ? null : (int) $place;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'lobby' => 'Aguardando jogadores', 'playing' => 'Em jogo', 'confirmed' => 'Encerrada', 'cancelled' => 'Cancelada', default => 'Indisponível',
        };
    }

    /** Sala de espera: a página da mesa (link e QR). Em jogo: o cartão em Desafios. Encerrada: o resumo em Minhas partidas. */
    public function url(): string
    {
        return match ($this->status) {
            'lobby' => route('pods.show', $this),
            'playing' => route('challenges.index').'#mesa-'.$this->id,
            default => route('matches.detail', ['pod', $this->id]),
        };
    }

    /** Link de convite (vira o QR): quem abre entra na sala de espera. O código é o segredo. */
    public function inviteUrl(): string
    {
        return route('pods.join', $this->code);
    }

    public function isCreator(User $user): bool
    {
        return (int) $this->creator?->account_user_id === (int) $user->id;
    }
}
