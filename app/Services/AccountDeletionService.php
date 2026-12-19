<?php

namespace App\Services;

use App\Models\CasualPod;
use App\Models\Challenge;
use App\Models\ClubPost;
use App\Models\CollectionItem;
use App\Models\CommunityActivity;
use App\Models\CommunityNotification;
use App\Models\ContentReport;
use App\Models\GameMatch;
use App\Models\MatchmakingEntry;
use App\Models\NotificationPreference;
use App\Models\Player;
use App\Models\PlayerProfile;
use App\Models\ProfileHandleHold;
use App\Models\RankedMatch;
use App\Models\RankedResultSubmission;
use App\Models\Tournament;
use App\Models\TournamentPodiumEmail;
use App\Models\TournamentPrize;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Services\Community\ClubService;
use App\Services\Ranked\RankedMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Exclusão de conta pedida pelo próprio jogador. Os dados pessoais são apagados; a linha do usuário e a do perfil ficam
 * sem identificação ("Jogador removido"), porque partidas, tabelas e ELO dos adversários dependem delas.
 * O histórico de decks (deck_versions/deck_uses) é imutável no banco e continua ligado só ao perfil anônimo.
 */
class AccountDeletionService
{
    public const REMOVED_NAME = 'Jogador removido';

    public function __construct(
        private readonly AvatarService $avatars,
        private readonly PrizeService $prizes,
        private readonly ChallengeService $challenges,
        private readonly RankedMatchService $ranked,
        private readonly CasualPodService $pods,
        private readonly ClubService $clubs,
    ) {}

    /**
     * Eventos em andamento que ficariam sem organizador: precisam ser encerrados ou excluídos antes.
     * Evento de clube com outros membros não entra: o clube continua cuidando dele.
     *
     * @return Collection<int, Tournament>
     */
    public function blockingTournaments(User $user): Collection
    {
        return $this->unattended($user)->whereIn('status', [Tournament::STATUS_LEAGUE, Tournament::STATUS_FINALS])->orderBy('name')->get();
    }

    public function delete(User $user): void
    {
        [$name, $email] = [$user->name, $user->email];

        $files = DB::transaction(function () use ($user): array {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = $user->ensurePlayerProfile();
            if ($this->blockingTournaments($user)->isNotEmpty()) {
                throw ValidationException::withMessages(['account' => 'Encerre ou exclua os eventos em andamento que você organiza antes de excluir a conta.']);
            }

            $this->leaveOpenGames($user, $profile);
            $images = $this->dropUnstartedTournaments($user);
            $this->leaveClubs($user);
            $this->scrubTexts($user, $profile);
            $this->anonymizeEntries($profile);
            $this->erasePersonalData($user, $profile);
            $avatar = $profile->avatar_path;
            $this->anonymize($user, $profile);

            return ['avatar' => $avatar, 'images' => $images];
        });

        // Arquivos e e-mail só depois do commit: se a exclusão falhar, nada se perde.
        $this->avatars->delete($files['avatar']);
        $this->prizes->forgetImages($files['images']);
        Log::info('auth.account_deleted', ['user_id' => $user->id]);
        $this->notify($name, $email);
    }

    /** Eventos do usuário que ninguém mais pode administrar (sem clube, ou em clube só dele). */
    private function unattended(User $user): Builder
    {
        $soloClubs = $user->clubs()->withCount('members')->get()->where('members_count', 1)->modelKeys();

        return Tournament::query()->where('user_id', $user->id)
            ->where(fn ($query) => $query->whereNull('club_id')->orWhereIn('club_id', $soloClubs));
    }

    /**
     * Convites e partidas sem placar são cancelados. Placar já enviado fica: o adversário não perde o resultado, que
     * segue para a confirmação automática (Challenge::CONFIRM_DAYS) ou para a moderação, se contestado.
     */
    private function leaveOpenGames(User $user, PlayerProfile $profile): void
    {
        $mine = fn ($query) => $query->where('challenger_id', $profile->id)->orWhere('opponent_id', $profile->id);

        $this->challenges->expire();
        foreach (Challenge::query()->where($mine)->where('status', 'pending')->get() as $challenge) {
            $this->challenges->transition($challenge, $user, $challenge->challenger_id === $profile->id ? 'cancel' : 'decline');
        }
        foreach ($this->rankedOf($profile)->where('status', 'pending')->where('source_type', 'challenge')->get() as $match) {
            $this->ranked->cancel($match, $user);
            Challenge::query()->find($match->source_id)?->update(['status' => 'cancelled']);
        }
        $unplayed = Challenge::query()->where($mine)->where('status', 'accepted')->whereHas('casualMatch', fn ($query) => $query->where('status', 'pending'));
        foreach ($unplayed->get() as $challenge) {
            $challenge->update(['status' => 'cancelled']);
        }

        // Mesa em jogo continua: qualquer jogador lança as posições.
        $lobbies = CasualPod::query()->where('status', 'lobby')->whereHas('players', fn ($query) => $query->whereKey($profile->id))->with('creator')->get();
        foreach ($lobbies as $pod) {
            $pod->isCreator($user) ? $this->pods->cancel($pod, $user) : $this->pods->remove($pod, $user, $profile);
        }
        MatchmakingEntry::query()->where('player_profile_id', $profile->id)->delete();
    }

    /** @return list<string> artes de prêmio que podem ter ficado sem uso */
    private function dropUnstartedTournaments(User $user): array
    {
        $tournaments = $this->unattended($user)->where('status', Tournament::STATUS_SETUP)->get();
        $images = TournamentPrize::query()->whereIn('tournament_id', $tournaments->modelKeys())->whereNotNull('image_path')->pluck('image_path')->all();
        $tournaments->each->delete();

        return $images;
    }

    /** O clube passa para o organizador mais antigo (ou o membro mais antigo). Sem mais ninguém, é excluído. */
    private function leaveClubs(User $user): void
    {
        foreach ($user->clubs()->get() as $club) {
            $others = $club->members()->whereKeyNot($user->id)->orderBy('club_user.id')->get();
            if ($others->isEmpty()) {
                Tournament::query()->where('club_id', $club->id)->update(['club_id' => null]);
                $club->delete();

                continue;
            }
            if ($club->pivot->role === 'owner' && ! $others->contains('pivot.role', 'owner')) {
                $heir = $others->firstWhere('pivot.role', 'organizer') ?? $others->first();
                $club->members()->updateExistingPivot($heir->id, ['role' => 'owner']);
            }
            $club->members()->detach($user->id);
        }
    }

    /**
     * Troca o nome da pessoa nos textos já gravados no feed e no sino dos outros. Só mexe em eventos dela (torneios em
     * que jogou, desafios, Ranked e mesas): outro jogador com o mesmo nome não é afetado.
     */
    private function scrubTexts(User $user, PlayerProfile $profile): void
    {
        $entries = Player::query()->where('player_profile_id', $profile->id)->get(['tournament_id', 'name']);
        $tournaments = $entries->pluck('tournament_id');
        $scope = [
            'tournament' => $tournaments->flip(),
            'match' => GameMatch::query()->whereIn('tournament_id', $tournaments)->pluck('id')->flip(),
            'challenge' => Challenge::query()->where('challenger_id', $profile->id)->orWhere('opponent_id', $profile->id)->pluck('id')->flip(),
            'ranked_match' => $this->rankedOf($profile)->pluck('id')->flip(),
            'pod' => CasualPod::query()->whereHas('players', fn ($query) => $query->whereKey($profile->id))->pluck('id')->flip(),
        ];
        // Os nomes maiores primeiro: "Ana Lúcia" não pode virar "Jogador removido Lúcia".
        $names = $entries->pluck('name')->push($profile->nickname, $user->name)->filter()->unique()->sortByDesc(fn ($name) => mb_strlen($name))->values();
        $mentions = fn ($query) => $names->each(fn ($name) => $query->orWhere('title', 'like', '%'.$name.'%'));

        // Entradas em clube são só sobre a pessoa.
        CommunityActivity::query()->where('actor_id', $user->id)->where('type', 'club.joined')->delete();
        foreach (CommunityActivity::query()->where($mentions)->lazyById() as $activity) {
            if (! isset($scope[$activity->subject_type][$activity->subject_id])) {
                continue;
            }
            $data = $activity->data ?? [];
            if (isset($data['champion'])) {
                $data['champion'] = $this->scrub($data['champion'], $names);
            }
            $activity->update(['title' => $this->scrub($activity->title, $names), 'data' => $data]);
        }

        foreach (CommunityNotification::query()->where('user_id', '!=', $user->id)->where($mentions)->lazyById() as $notification) {
            $involved = collect($scope)->contains(fn ($ids, $type) => isset($ids[$notification->data[$type.'_id'] ?? 0]));
            if ($involved) {
                $notification->update(['title' => $this->scrub($notification->title, $names)]);
            }
        }

        // O aviso do mural também foi copiado para o sino dos membros.
        foreach (ClubPost::query()->where('user_id', $user->id)->get() as $post) {
            $this->clubs->deletePost($post);
        }
    }

    /** @param Collection<int, string> $names */
    private function scrub(string $text, Collection $names): string
    {
        $pattern = $names->map(fn ($name) => preg_quote($name, '/'))->implode('|');

        // Só o nome inteiro ("Ana" não muda "Mariana"). O título cabe em 255 caracteres.
        return Str::limit(preg_replace('/(?<![\p{L}\p{N}])(?:'.$pattern.')(?![\p{L}\p{N}])/u', self::REMOVED_NAME, $text) ?? self::REMOVED_NAME, 250);
    }

    /** Evento que ainda não começou perde a inscrição; nos outros a vaga continua, sem o nome. */
    private function anonymizeEntries(PlayerProfile $profile): void
    {
        foreach (Player::query()->where('player_profile_id', $profile->id)->with('tournament')->get() as $entry) {
            if ($entry->tournament->status === Tournament::STATUS_SETUP) {
                $entry->delete();

                continue;
            }
            // O nome é único dentro do torneio.
            $taken = Player::query()->where('tournament_id', $entry->tournament_id)->whereKeyNot($entry->id)->pluck('name');
            $name = self::REMOVED_NAME;
            for ($n = 2; $taken->contains($name); $n++) {
                $name = self::REMOVED_NAME.' '.$n;
            }
            $entry->update(['name' => $name]);
        }
    }

    private function erasePersonalData(User $user, PlayerProfile $profile): void
    {
        $profile->decks()->delete();
        $profile->achievements()->delete();
        ProfileHandleHold::query()->where('player_profile_id', $profile->id)->delete();
        DB::table('player_profile_user')->where('user_id', $user->id)->orWhere('player_profile_id', $profile->id)->delete();
        DB::table('user_blocks')->where('blocker_id', $user->id)->orWhere('blocked_id', $user->id)->delete();
        // Denúncias sobre a pessoa somem com os dados dela; as que ela fez continuam, sem dizer quem fez.
        ContentReport::query()->where('player_profile_id', $profile->id)->delete();
        ContentReport::query()->where('reporter_id', $user->id)->update(['reporter_id' => null]);
        CollectionItem::query()->where('user_id', $user->id)->delete();
        CommunityNotification::query()->where('user_id', $user->id)->delete();
        NotificationPreference::query()->where('user_id', $user->id)->delete();
        TournamentPodiumEmail::query()->where('user_id', $user->id)->delete();
        RankedResultSubmission::query()->where('submitted_by', $user->id)->update(['ip_address' => null]);
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
    }

    private function anonymize(User $user, PlayerProfile $profile): void
    {
        $profile->forceFill([
            'account_user_id' => null, 'nickname' => self::REMOVED_NAME, 'avatar' => null, 'avatar_path' => null,
            'preferred_deck_name' => null, 'preferred_deck_colors' => null, 'discoverable' => false, 'ranked_public' => false,
            'handle' => 'removido-'.Str::lower(Str::random(12)), 'friend_code' => PlayerProfile::generateFriendCode(), 'removed_at' => now(),
        ])->save();

        // Domínio .invalid nunca recebe e-mail, e a senha aleatória não é guardada: a conta não abre mais.
        $user->forceFill([
            'name' => self::REMOVED_NAME, 'email' => 'removido-'.$user->id.'-'.Str::lower(Str::random(12)).'@manaleague.invalid', 'email_verified_at' => null,
            'email_verification_required' => true, 'password' => Str::random(64), 'remember_token' => null, 'is_admin' => false, 'life_color' => null, 'life_art' => null,
        ])->save();
    }

    private function rankedOf(PlayerProfile $profile): Builder
    {
        return RankedMatch::query()->where(fn ($query) => $query->where('player_one_profile_id', $profile->id)->orWhere('player_two_profile_id', $profile->id));
    }

    /** A conta já foi excluída: falha no envio só é registrada, sem o endereço. */
    private function notify(string $name, string $email): void
    {
        try {
            Notification::route('mail', $email)->notify(new AccountDeletedNotification($name));
        } catch (Throwable $exception) {
            Log::error('mail.send_failed', ['context' => 'account_deleted', 'exception' => $exception::class]);
        }
    }
}
