<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\PlayerProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bloqueio entre jogadores. Desfaz a amizade, cancela convites de desafio e impede pedidos, desafios e buscas nos dois
 * sentidos. Eventos, partidas em andamento e clubes não mudam: bloquear alguém não pode quebrar o torneio dos outros.
 * A pessoa bloqueada não é avisada.
 */
class BlockService
{
    public function __construct(private readonly FriendshipService $friendships, private readonly ChallengeService $challenges) {}

    public function block(User $user, PlayerProfile $profile): void
    {
        abort_if($profile->account_user_id === null || $profile->account_user_id === $user->id, 422, 'Não é possível bloquear este perfil.');
        $mine = $user->ensurePlayerProfile();

        DB::transaction(function () use ($user, $profile, $mine): void {
            DB::table('user_blocks')->insertOrIgnore(['blocker_id' => $user->id, 'blocked_id' => $profile->account_user_id, 'created_at' => now(), 'updated_at' => now()]);
            $this->friendships->remove($user, $profile);

            $this->challenges->expire();
            $pending = Challenge::query()->where('status', 'pending')->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('challenger_id', $mine->id)->where('opponent_id', $profile->id))
                ->orWhere(fn ($q) => $q->where('challenger_id', $profile->id)->where('opponent_id', $mine->id)));
            foreach ($pending->get() as $challenge) {
                $this->challenges->transition($challenge, $user, $challenge->challenger_id === $mine->id ? 'cancel' : 'decline');
            }
        });
    }

    public function unblock(User $user, PlayerProfile $profile): void
    {
        DB::table('user_blocks')->where('blocker_id', $user->id)->where('blocked_id', $profile->account_user_id)->delete();
    }

    public function hasBlocked(User $user, PlayerProfile $profile): bool
    {
        return $profile->account_user_id !== null
            && DB::table('user_blocks')->where('blocker_id', $user->id)->where('blocked_id', $profile->account_user_id)->exists();
    }

    /** Perfis que $user bloqueou. */
    public function blocked(User $user): Collection
    {
        return PlayerProfile::query()->whereIn('account_user_id', DB::table('user_blocks')->where('blocker_id', $user->id)->select('blocked_id'))->orderBy('nickname')->get();
    }
}
