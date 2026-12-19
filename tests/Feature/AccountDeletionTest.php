<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Club;
use App\Models\CommunityActivity;
use App\Models\CommunityNotification;
use App\Models\ContentReport;
use App\Models\Player;
use App\Models\PlayerRating;
use App\Models\RankedMatch;
use App\Models\RankedSeason;
use App\Models\Tournament;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Services\AccountDeletionService;
use App\Services\CasualPodService;
use App\Services\ChallengeService;
use App\Services\Community\ClubService;
use App\Services\PlayerStatsService;
use App\Services\Ranked\RankedMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Excluir a conta apaga os dados pessoais sem estragar o histórico, o ELO e os clubes dos outros. */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_lead_to_the_deletion_page_and_the_password_is_required(): void
    {
        $ana = $this->user('Ana');

        $this->get(route('account.delete'))->assertRedirect(route('login'));
        $this->actingAs($ana)->get(route('profiles.edit'))->assertOk()->assertSee(route('account.delete'));
        $this->get(route('account.delete'))->assertOk()->assertSee('Excluir minha conta')->assertSee('não pode ser desfeita');
        $this->delete(route('account.destroy'), ['current_password' => 'errada'])->assertSessionHasErrors('current_password');
        $this->delete(route('account.destroy'))->assertSessionHasErrors('current_password');
        $this->assertNull($ana->playerProfile->fresh()->removed_at);
        $this->assertAuthenticatedAs($ana);
    }

    public function test_deleting_erases_personal_data_logs_out_and_confirms_by_email(): void
    {
        Notification::fake();
        Storage::fake(config('avatars.disk'));
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $this->befriend($ana, $bia);
        $profile = $ana->playerProfile;
        $oldHandle = $profile->handle;
        $path = 'avatars/'.Str::uuid().'.webp';
        Storage::disk(config('avatars.disk'))->put($path, 'x');
        $profile->forceFill(['avatar_path' => $path, 'avatar' => '🦊'])->save();
        $profile->decks()->create(['name' => 'Elfos', 'is_primary' => true]);
        $profile->handleHolds()->create(['handle' => 'ana-antiga', 'expires_at' => now()->addMonth()]);
        $ana->forceFill(['is_admin' => true, 'life_color' => '#ff0000'])->save();
        DB::table('sessions')->insert(['id' => 'outro-celular', 'user_id' => $ana->id, 'ip_address' => '10.0.0.1', 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $ana->email, 'token' => 'x']);
        DB::table('collection_items')->insert(['user_id' => $ana->id] + $this->collectionRow());
        DB::table('user_blocks')->insert(['blocker_id' => $ana->id, 'blocked_id' => $bia->id]);
        $about = ContentReport::create(['reporter_id' => $bia->id, 'player_profile_id' => $profile->id, 'type' => 'profile', 'reason' => 'spam', 'snapshot' => 'Ana']);
        $made = ContentReport::create(['reporter_id' => $ana->id, 'player_profile_id' => $bia->playerProfile->id, 'type' => 'profile', 'reason' => 'spam', 'snapshot' => 'Bia']);

        $this->actingAs($ana)->delete(route('account.destroy'), ['current_password' => 'Password123'])->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertGuest();
        $this->assertDatabaseCount('user_blocks', 0);
        $this->assertModelMissing($about);
        $this->assertNull($made->fresh()->reporter_id);
        $removed = User::findOrFail($ana->id);
        $this->assertSame(AccountDeletionService::REMOVED_NAME, $removed->name);
        $this->assertStringEndsWith('@manaleague.invalid', $removed->email);
        $this->assertFalse($removed->is_admin);
        $this->assertNull($removed->life_color);
        $profile = $profile->fresh();
        $this->assertSame([AccountDeletionService::REMOVED_NAME, null, null, null], [$profile->nickname, $profile->avatar, $profile->avatar_path, $profile->account_user_id]);
        $this->assertNotSame($oldHandle, $profile->handle);
        Storage::disk(config('avatars.disk'))->assertMissing($path);
        $this->assertDatabaseMissing('users', ['email' => $ana->email]);
        foreach (['decks', 'sessions', 'password_reset_tokens', 'collection_items', 'player_profile_user', 'profile_handle_holds'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Notification::assertSentOnDemand(AccountDeletedNotification::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === $ana->email);

        // Não entra mais, e o perfil não abre nem pelo endereço novo.
        $this->post(route('login'), ['email' => $ana->email, 'password' => 'Password123'])->assertSessionHasErrors('email');
        $this->actingAs($bia)->get('/p/'.$oldHandle)->assertNotFound();
        $this->get(route('profiles.show', $profile))->assertForbidden();
        // O e-mail fica livre para uma conta nova.
        User::factory()->create(['email' => $ana->email]);
    }

    public function test_opponents_keep_their_results_and_the_name_leaves_feed_and_notifications(): void
    {
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $mariana = $this->user('Mariana');
        $this->befriend($ana, $bia);
        $this->befriend($mariana, $bia);
        $this->casual($ana, $bia, 1, 2);
        $this->casual($mariana, $bia, 2, 0);
        // Outra pessoa com o mesmo nome, num evento em que a Ana não jogou.
        $other = CommunityNotification::create(['user_id' => $bia->id, 'type' => 'tournament.finished', 'title' => 'Ana venceu Copa', 'url' => '/me/matches', 'event_key' => 'x', 'data' => ['tournament_id' => 999]]);

        app(AccountDeletionService::class)->delete($ana);

        $this->assertSame(2, app(PlayerStatsService::class)->for($bia->playerProfile)['played']);
        $titles = CommunityActivity::pluck('title')->merge(CommunityNotification::whereKeyNot($other->id)->pluck('title'));
        $this->assertTrue($titles->contains('Jogador removido 1×2 Bia'));
        $this->assertTrue($titles->contains('Mariana 2×0 Bia'));
        $this->assertTrue($titles->contains(fn ($title) => str_starts_with($title, 'Jogador removido te desafiou')));
        $this->assertFalse($titles->contains(fn ($title) => preg_match('/\bAna\b/u', $title) === 1));
        $this->assertSame('Ana venceu Copa', $other->fresh()->title);
        foreach (['dashboard', 'feed.index', 'notifications.index', 'challenges.index', 'matches.mine', 'friends.index'] as $route) {
            $this->actingAs($bia)->get(route($route))->assertOk();
        }
    }

    public function test_open_games_are_cancelled_but_a_submitted_score_still_counts(): void
    {
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $this->befriend($ana, $bia);
        $service = app(ChallengeService::class);
        $new = fn (User $from, User $to) => $service->create($from, $to->playerProfile, 'Pauper', 3, now()->addDay());
        [$sent, $received] = [$new($ana, $bia), $new($bia, $ana)];
        $unplayed = $new($ana, $bia);
        $service->transition($unplayed, $bia, 'accept');
        $reported = $new($ana, $bia);
        $service->transition($reported, $bia, 'accept');
        $service->report($reported, $bia, 0, 2);
        $pods = app(CasualPodService::class);
        $hers = $pods->create($ana, 'Commander');
        $joined = $pods->create($bia, 'Commander');
        $pods->join($joined, $ana);

        app(AccountDeletionService::class)->delete($ana);

        $this->assertSame(['cancelled', 'declined', 'cancelled', 'accepted'], array_map(fn (Challenge $c) => $c->fresh()->status, [$sent, $received, $unplayed, $reported]));
        $this->assertSame('cancelled', $hers->fresh()->status);
        $this->assertSame([$bia->playerProfile->id], $joined->fresh('players')->seatProfileIds());
        $this->travel(Challenge::CONFIRM_DAYS + 1)->days();
        $this->assertSame(1, $service->autoConfirmOverdue()['casual']);
        $this->assertSame('completed', $reported->fresh()->status);
    }

    public function test_ranked_history_and_elo_stay_and_pending_ranked_is_cancelled(): void
    {
        $season = RankedSeason::create(['name' => 'T1', 'slug' => 't1', 'status' => 'active', 'scope' => 'global', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addMonth(), 'rules_version' => 'elo-v2']);
        $season->formats()->create(['format' => 'Pauper', 'k_factor' => 32, 'starting_rating' => 600, 'allow_draws' => true]);
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $this->befriend($ana, $bia);
        $challenges = app(ChallengeService::class);
        $ranked = app(RankedMatchService::class);
        foreach ([0, 1] as $i) {
            $challenge = $challenges->create($ana, $bia->playerProfile, 'Pauper', 3, now()->addDay(), true);
            $challenges->transition($challenge, $bia, 'accept');
        }
        [$played, $pending] = RankedMatch::orderBy('id')->get()->all();
        $ranked->submit($played, $ana, 0, 2, (string) Str::uuid(), '10.0.0.1');
        $ranked->confirm($played, $bia);
        $rating = PlayerRating::where('player_profile_id', $bia->playerProfile->id)->value('rating');

        app(AccountDeletionService::class)->delete($ana);

        $this->assertSame($rating, PlayerRating::where('player_profile_id', $bia->playerProfile->id)->value('rating'));
        $this->assertSame(['confirmed', 'cancelled'], [$played->fresh()->status, $pending->fresh()->status]);
        $this->assertSame('cancelled', $challenge->fresh()->status);
        $this->assertDatabaseMissing('ranked_result_submissions', ['ip_address' => '10.0.0.1']);
        $this->actingAs($bia)->get('/ranked/matches/'.$played->id)->assertOk()->assertSee('Jogador removido')->assertDontSee('>Ana<', false);
    }

    public function test_running_event_without_another_organizer_blocks_and_unstarted_ones_are_removed(): void
    {
        $ana = $this->user('Ana');
        $running = $this->tournament($ana, 'Liga da Loja', Tournament::STATUS_LEAGUE);
        $setup = $this->tournament($ana, 'Copa Futura', Tournament::STATUS_SETUP);
        $finished = $this->tournament($ana, 'Copa Passada', Tournament::STATUS_FINISHED);

        $this->actingAs($ana)->get(route('account.delete'))->assertOk()->assertSee('Liga da Loja')->assertDontSee('Copa Futura')->assertDontSee('Excluir minha conta');
        $this->delete(route('account.destroy'), ['current_password' => 'Password123'])->assertSessionHasErrors('account');
        $this->assertSame('Ana', $ana->fresh()->name);

        $running->update(['status' => Tournament::STATUS_FINISHED]);
        $this->delete(route('account.destroy'), ['current_password' => 'Password123'])->assertRedirect(route('login'));
        $this->assertModelMissing($setup);
        $this->assertModelExists($finished);
        $this->assertModelExists($running);
    }

    public function test_entries_lose_the_name_in_started_events_and_leave_the_unstarted_ones(): void
    {
        $bia = $this->user('Bia');
        [$ana, $leo] = [$this->user('Ana'), $this->user('Leo')];
        $league = $this->tournament($bia, 'Liga', Tournament::STATUS_LEAGUE);
        $setup = $this->tournament($bia, 'Copa', Tournament::STATUS_SETUP);
        foreach ([$ana, $leo] as $user) {
            $league->players()->create(['player_profile_id' => $user->playerProfile->id, 'name' => $user->name]);
        }
        $setup->players()->create(['player_profile_id' => $ana->playerProfile->id, 'name' => 'Ana']);

        app(AccountDeletionService::class)->delete($ana);
        app(AccountDeletionService::class)->delete($leo);

        $this->assertSame(['Jogador removido', 'Jogador removido 2'], Player::where('tournament_id', $league->id)->orderBy('id')->pluck('name')->all());
        $this->assertSame(0, $setup->players()->count());
        $this->actingAs($bia)->get(route('tournaments.show', $league))->assertOk()->assertSee('Jogador removido 2');
    }

    public function test_clubs_go_to_the_oldest_organizer_and_empty_clubs_are_deleted(): void
    {
        $ana = $this->user('Ana');
        [$member, $organizer] = [$this->user('Bia'), $this->user('Leo')];
        $clubs = app(ClubService::class);
        $shared = $clubs->create($ana, ['name' => 'Loja', 'privacy' => 'private']);
        $shared->members()->attach($member, ['role' => 'member']);
        $shared->members()->attach($organizer, ['role' => 'organizer']);
        $clubs->post($shared, $ana, 'Segredo do mural', false);
        $running = $this->tournament($ana, 'Liga do clube', Tournament::STATUS_LEAGUE, $shared);
        $solo = $clubs->create($ana, ['name' => 'Só meu', 'privacy' => 'private']);
        $old = $this->tournament($ana, 'Antigo', Tournament::STATUS_FINISHED, $solo);

        app(AccountDeletionService::class)->delete($ana);

        $this->assertSame(['owner', 'member', null], [$shared->roleFor($organizer), $shared->roleFor($member), $shared->roleFor($ana)]);
        $this->assertSame(0, $shared->posts()->count());
        $this->assertFalse(CommunityNotification::where('title', 'like', '%Segredo%')->exists());
        $this->assertTrue($organizer->can('update', $running->fresh()));
        $this->assertModelMissing($solo);
        $this->assertNull($old->fresh()->club_id);
        $this->actingAs($organizer)->get(route('clubs.show', $shared))->assertOk();
    }

    public function test_account_waiting_for_email_confirmation_can_be_deleted(): void
    {
        $ana = User::factory()->create(['email_verified_at' => null]);
        $ana->forceFill(['email_verification_required' => true])->save();

        $this->actingAs($ana)->get(route('verification.notice'))->assertOk()->assertSee(route('account.delete'));
        $this->get(route('account.delete'))->assertOk();
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->delete(route('account.destroy'), ['current_password' => 'Password123'])->assertRedirect(route('login'));
        $this->assertDatabaseMissing('users', ['email' => $ana->email]);
    }

    public function test_failed_login_log_never_has_the_email(): void
    {
        Log::spy();
        $this->post(route('login'), ['email' => 'ana@example.com', 'password' => 'errada']);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($event, $context) => $event === 'auth.login_failed'
            && ! str_contains(json_encode($context), 'ana@example.com') && strlen($context['account']) === 16);
    }

    private function user(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->ensurePlayerProfile()->update(['nickname' => $name]);

        return $user->fresh();
    }

    private function befriend(User $a, User $b): void
    {
        $a->friendProfiles()->attach($b->playerProfile, ['status' => 'accepted']);
        $b->friendProfiles()->attach($a->playerProfile, ['status' => 'accepted']);
    }

    /** Desafio casual confirmado: $from reporta, $to confirma. */
    private function casual(User $from, User $to, int $one, int $two): void
    {
        $service = app(ChallengeService::class);
        $challenge = $service->create($from, $to->playerProfile, 'Pauper', 3, now()->addDay());
        $service->transition($challenge, $to, 'accept');
        $match = $service->report($challenge, $from, $one, $two);
        $service->review($challenge, $to, 'confirm', $match->revision);
    }

    private function tournament(User $owner, string $name, string $status, ?Club $club = null): Tournament
    {
        $tournament = $owner->tournaments()->make(['name' => $name, 'format' => 'Pauper', 'tournament_date' => today(), 'status' => $status,
            'public_slug' => Str::random(12), 'public_token' => Str::random(40), 'invite_token' => Str::random(40)]);
        $tournament->forceFill(['club_id' => $club?->id])->save();

        return $tournament;
    }

    private function collectionRow(): array
    {
        return ['scryfall_id' => (string) Str::uuid(), 'name' => 'Llanowar Elves', 'quantity' => 1, 'foil' => false, 'condition' => 'NM', 'created_at' => now(), 'updated_at' => now()];
    }
}
