<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubPost;
use App\Models\CommunityNotification;
use App\Models\ContentReport;
use App\Models\User;
use App\Services\ChallengeService;
use App\Services\Community\ClubService;
use App\Services\FriendshipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Bloquear corta o contato sem mexer em eventos; denunciar leva o conteúdo a uma fila que só admin vê. */
class BlockAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocking_ends_the_friendship_and_pending_challenges_but_keeps_the_match_in_progress(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->befriend($ana, $bia);
        $challenges = app(ChallengeService::class);
        $playing = $challenges->create($bia, $ana->playerProfile, 'Pauper', 3, now()->addDay());
        $challenges->transition($playing, $ana, 'accept');
        $sent = $challenges->create($ana, $bia->playerProfile, 'Pauper', 3, now()->addDay());
        $received = $challenges->create($bia, $ana->playerProfile, 'Pauper', 3, now()->addDay());

        $this->actingAs($ana)->post(route('blocks.store', $bia->playerProfile))->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertDatabaseCount('player_profile_user', 0);
        $this->assertSame('accepted', $playing->fresh()->status);
        $this->assertSame('cancelled', $sent->fresh()->status);
        $this->assertSame('declined', $received->fresh()->status);
        // Bloquear de novo não duplica nem dá erro.
        $this->post(route('blocks.store', $bia->playerProfile))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('user_blocks', 1);
    }

    public function test_block_stops_search_requests_and_suggestions_both_ways(): void
    {
        [$ana, $bia, $caio] = [$this->user('Ana'), $this->user('Bia'), $this->user('Caio')];
        $this->befriend($ana, $caio);
        $this->befriend($bia, $caio);
        $service = app(FriendshipService::class);
        $this->assertCount(1, $service->suggestions($ana));

        $this->actingAs($ana)->post(route('blocks.store', $bia->playerProfile));

        foreach ([[$ana, $bia], [$bia, $ana]] as [$viewer, $other]) {
            $this->assertCount(0, $service->search($viewer, $other->playerProfile->nickname));
            $this->assertCount(0, $service->search($viewer, $other->playerProfile->friend_code));
            $this->assertCount(0, $service->suggestions($viewer));
            $this->assertFalse($service->friendsOf($viewer, $caio->playerProfile)->contains('id', $other->playerProfile->id));
            $this->actingAs($viewer)->post(route('friends.store', $other->playerProfile->friend_code))->assertSessionHasErrors('friend');
            $this->patch(route('profiles.friend', $other->playerProfile))->assertForbidden();
        }
        $this->assertDatabaseMissing('player_profile_user', ['user_id' => $bia->id, 'player_profile_id' => $ana->playerProfile->id]);
    }

    public function test_blocked_player_cannot_open_the_profile_and_the_blocker_can_undo(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->actingAs($ana)->get(route('profiles.show', $bia->playerProfile))->assertOk()->assertSee('Bloquear')->assertSee('Denunciar');
        $this->post(route('blocks.store', $bia->playerProfile));

        $this->actingAs($bia)->get(route('profiles.show', $ana->playerProfile))->assertForbidden();
        $this->delete(route('blocks.destroy', $ana->playerProfile))->assertNotFound();

        $this->actingAs($ana)->get(route('profiles.show', $bia->playerProfile))->assertOk()->assertSee('Desbloquear')->assertDontSee('Solicitar amizade');
        $this->get(route('friends.index'))->assertOk()->assertSee('Jogadores bloqueados');
        $this->delete(route('blocks.destroy', $bia->playerProfile))->assertSessionHas('status');
        $this->assertDatabaseCount('user_blocks', 0);
        $this->actingAs($bia)->get(route('profiles.show', $ana->playerProfile))->assertOk();
    }

    public function test_nobody_blocks_or_reports_themselves(): void
    {
        $ana = $this->user('Ana');

        $this->actingAs($ana)->post(route('blocks.store', $ana->playerProfile))->assertStatus(422);
        $this->get(route('reports.profile', $ana->playerProfile))->assertNotFound();
        $this->post(route('reports.profile.store', $ana->playerProfile), ['type' => 'profile', 'reason' => 'spam'])->assertNotFound();
        $this->get(route('profiles.show', $ana->playerProfile))->assertOk()->assertDontSee('Denunciar');
    }

    public function test_report_reaches_admins_once_and_stays_out_of_reach_of_players(): void
    {
        [$ana, $bia, $admin] = [$this->user('Ana'), $this->user('Bia'), $this->admin()];
        $form = ['type' => 'profile', 'reason' => 'offensive', 'details' => 'Apelido ofensivo'];

        $this->actingAs($ana)->get(route('reports.profile', $bia->playerProfile))->assertOk()->assertSee('Denunciar Bia');
        $this->post(route('reports.profile.store', $bia->playerProfile), ['type' => 'photo'] + $form)->assertSessionHasErrors('type');
        $this->post(route('reports.profile.store', $bia->playerProfile), ['reason' => 'x'] + $form)->assertSessionHasErrors('reason');
        $this->post(route('reports.profile.store', $bia->playerProfile), $form)->assertRedirect(route('profiles.show', $bia->playerProfile));
        $this->post(route('reports.profile.store', $bia->playerProfile), $form)->assertSessionHasNoErrors();

        $report = ContentReport::query()->sole();
        $this->assertSame(1, CommunityNotification::query()->where('type', 'moderation.report')->count());
        $this->assertSame(0, CommunityNotification::query()->where('user_id', $bia->id)->count());
        $this->get(route('reports.index'))->assertForbidden();
        $this->patch(route('reports.review', $report), ['status' => 'dismissed'])->assertForbidden();

        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('Apelido ofensivo')->assertSee('Ofensa ou discurso de ódio');
        $this->patch(route('reports.review', $report), ['status' => 'dismissed'])->assertSessionHas('status');
        $this->assertSame(['dismissed', $admin->id], [$report->fresh()->status, $report->fresh()->reviewed_by]);
        $this->patch(route('reports.review', $report), ['status' => 'actioned'])->assertStatus(409);
    }

    public function test_removing_a_photo_only_removes_the_one_that_was_reported(): void
    {
        $disk = Storage::fake(config('avatars.disk'));
        [$ana, $bia, $admin] = [$this->user('Ana'), $this->user('Bia'), $this->admin()];
        $photo = fn () => tap('avatars/'.Str::uuid().'.webp', function (string $path) use ($disk, $bia): void {
            $disk->put($path, 'x');
            $bia->playerProfile->forceFill(['avatar_path' => $path])->save();
        });
        $remove = ['status' => 'actioned', 'remove' => '1'];

        $first = $photo();
        $this->actingAs($ana)->post(route('reports.profile.store', $bia->playerProfile), ['type' => 'photo', 'reason' => 'sexual'])->assertSessionHasNoErrors();
        $second = $photo();
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('não está mais no perfil');
        $this->patch(route('reports.review', ContentReport::query()->sole()), $remove);
        $this->assertSame($second, $bia->playerProfile->fresh()->avatar_path);

        $this->actingAs($ana)->post(route('reports.profile.store', $bia->playerProfile), ['type' => 'photo', 'reason' => 'sexual']);
        $this->actingAs($admin)->patch(route('reports.review', ContentReport::query()->latest('id')->first()), $remove);
        $this->assertNull($bia->playerProfile->fresh()->avatar_path);
        $disk->assertMissing($second);
        $this->assertNotSame($first, $second);
    }

    public function test_club_notice_is_reported_and_removed_with_its_notifications(): void
    {
        [$ana, $bia, $caio, $admin] = [$this->user('Ana'), $this->user('Bia'), $this->user('Caio'), $this->admin()];
        $clubs = app(ClubService::class);
        $club = $clubs->create($bia, ['name' => 'Clube', 'privacy' => 'private']);
        $clubs->join($club, $ana);
        $post = $clubs->post($club, $bia, 'Aviso ofensivo', false);

        $this->actingAs($caio)->get(route('reports.post', $post))->assertForbidden();
        $this->actingAs($bia)->get(route('reports.post', $post))->assertNotFound();
        $this->actingAs($ana)->get(route('clubs.show', $club))->assertOk()->assertSee(route('reports.post', $post));
        $this->get(route('reports.post', $post))->assertOk()->assertSee('Aviso ofensivo');
        $this->post(route('reports.post.store', $post), ['reason' => 'harassment'])->assertRedirect(route('clubs.show', $club));

        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('Apagar aviso');
        $this->patch(route('reports.review', ContentReport::query()->sole()), ['status' => 'actioned', 'remove' => '1'])->assertSessionHas('status');
        $this->assertSame(0, ClubPost::query()->count());
        $this->assertSame(0, CommunityNotification::query()->where('type', 'club.post')->count());
        $this->assertSame('Aviso ofensivo', ContentReport::query()->sole()->snapshot);
        $this->assertSame(1, Club::query()->count());
    }

    private function user(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->ensurePlayerProfile()->update(['nickname' => $name]);

        return $user->fresh();
    }

    private function admin(): User
    {
        $admin = $this->user('Moderadora');
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    private function befriend(User $a, User $b): void
    {
        $a->friendProfiles()->attach($b->playerProfile, ['status' => 'accepted']);
        $b->friendProfiles()->attach($a->playerProfile, ['status' => 'accepted']);
    }
}
