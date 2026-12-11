<?php

namespace Tests\Feature;

use App\Models\CasualPod;
use App\Models\LifeTable;
use App\Models\User;
use App\Services\CasualPodService;
use App\Services\PendingResultsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Mesa Commander casual: quem cria ganha um link/QR, os jogadores entram por ele (sala de espera), quem criou começa a
 * mesa e todo mundo joga no contador de vida compartilhado; o resultado lançado vale na hora.
 */
class CasualPodTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_opens_a_waiting_table_with_a_secret_link(): void
    {
        [$ana] = $this->table();
        $pod = app(CasualPodService::class)->create($ana, 'Commander');

        $this->assertSame('lobby', $pod->status);
        $this->assertSame('Commander', $pod->format);
        $this->assertSame([$ana->playerProfile->id], $pod->seatProfileIds());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $pod->code);
        $this->assertNotSame($pod->code, app(CasualPodService::class)->create($ana, 'Brawl')->code);
        $this->assertSame(route('pods.join', $pod->code), $pod->inviteUrl());
    }

    public function test_anyone_with_the_link_joins_until_the_table_is_full(): void
    {
        [$ana, $bia, $caio, $duda] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $service->create($ana, 'Commander');

        // Não precisa ser amigo: o link é o convite.
        $service->join($pod, $bia);
        $service->join($pod, $caio);
        $service->join($pod->fresh(), $bia); // entrar de novo não duplica
        $this->assertSame([$ana->playerProfile->id, $bia->playerProfile->id, $caio->playerProfile->id], $pod->fresh()->seatProfileIds());
        $this->assertTrue($pod->fresh()->involves($caio));

        $service->join($pod, $duda);
        $service->join($pod, $this->user('Edu'));
        $service->join($pod, $this->user('Fê'));
        $this->assertCount(6, $pod->fresh()->seatProfileIds());
        try { $service->join($pod, $this->user('Gil')); $this->fail('Sétimo jogador entrou'); } catch (ValidationException) {}
    }

    public function test_players_leave_or_are_removed_while_waiting_and_seats_close_the_gap(): void
    {
        [$ana, $bia, $caio, $duda] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $service->create($ana, 'Commander');
        foreach ([$bia, $caio, $duda] as $u) $service->join($pod, $u);

        $service->remove($pod, $bia, $bia->playerProfile);          // saiu
        $service->remove($pod, $ana, $duda->playerProfile);         // quem criou tirou
        $this->assertSame([$ana->playerProfile->id, $caio->playerProfile->id], $pod->fresh()->seatProfileIds());
        $this->assertSame([0, 1], $pod->fresh()->players->pluck('pivot.seat')->map(fn ($s) => (int) $s)->all());
        $this->assertHttpStatus(403, fn () => $service->remove($pod, $caio, $ana->playerProfile)); // ninguém tira o criador
        $this->assertHttpStatus(403, fn () => $service->remove($pod, $this->user('Zé'), $caio->playerProfile));
    }

    public function test_only_the_creator_starts_with_three_to_six_players_and_then_the_door_closes(): void
    {
        [$ana, $bia, $caio, $duda] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $service->create($ana, 'Commander');
        $service->join($pod, $bia);
        try { $service->start($pod, $ana); $this->fail('Começou com 2'); } catch (ValidationException) {}
        $service->join($pod, $caio);
        $this->assertHttpStatus(403, fn () => $service->start($pod, $bia));
        $service->start($pod, $ana);
        $this->assertSame('playing', $pod->fresh()->status);

        try { $service->join($pod->fresh(), $duda); $this->fail('Entrou com a mesa em jogo'); } catch (ValidationException) {}
        try { $service->remove($pod->fresh(), $bia, $bia->playerProfile); $this->fail('Saiu com a mesa em jogo'); } catch (ValidationException) {}
        // Sala de espera não lança resultado.
        $waiting = $service->create($ana, 'Commander');
        $service->join($waiting, $bia); $service->join($waiting, $caio);
        try { $service->report($waiting, $ana, $this->places($waiting->fresh(), [$ana, $bia, $caio])); $this->fail('Resultado na sala de espera'); } catch (ValidationException) {}
    }

    public function test_placements_are_confirmed_right_away_without_asking_the_table(): void
    {
        [$ana, $bia, $caio, $duda] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $this->started($ana, $bia, $caio, $duda);

        $this->assertHttpStatus(403, fn () => $service->report($pod, $this->user('Zé'), $this->places($pod, [$caio, $ana, $duda, $bia])));

        $service->report($pod, $bia, $this->places($pod, [$caio, $ana, $duda, $bia]));
        $pod->refresh();
        $this->assertSame('confirmed', $pod->status);
        $this->assertNotNull($pod->confirmed_at);
        $this->assertSame(1, $pod->placeOf($caio->playerProfile->id));

        foreach ([$ana, $caio, $duda] as $u) {
            $this->assertSame(0, app(PendingResultsService::class)->count($u));
            $this->assertDatabaseHas('community_notifications', ['user_id' => $u->id, 'event_key' => "pod:{$pod->id}:result:user:{$u->id}"]);
        }
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $bia->id, 'event_key' => "pod:{$pod->id}:result:user:{$bia->id}"]);

        try { $service->report($pod, $ana, $this->places($pod, [$ana, $bia, $caio, $duda])); $this->fail('Resultado lançado duas vezes'); } catch (ValidationException) {}
        try { $service->cancel($pod, $ana); $this->fail('Mesa encerrada cancelada'); } catch (ValidationException) {}
    }

    public function test_invalid_placements_are_rejected(): void
    {
        [$ana, $bia, $caio] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $this->started($ana, $bia, $caio);
        [$a, $b, $c] = [$ana->playerProfile->id, $bia->playerProfile->id, $caio->playerProfile->id];
        foreach ([[$a => 1, $b => 2], [$a => 1, $b => 1, $c => 2], [$a => 1, $b => 2, $c => 4], [$a => 1, $b => 2, 999999 => 3]] as $places) {
            try {
                $service->report($pod, $ana, $places);
                $this->fail('Posições inválidas aceitas');
            } catch (ValidationException) {
                $this->assertSame('playing', $pod->fresh()->status);
            }
        }
    }

    public function test_creator_cancels_before_the_result_and_nobody_else_can(): void
    {
        [$ana, $bia, $caio] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $this->started($ana, $bia, $caio);
        $this->assertHttpStatus(403, fn () => $service->cancel($pod, $bia));
        $service->cancel($pod, $ana);
        $this->assertSame('cancelled', $pod->fresh()->status);
        $lobby = $service->create($ana, 'Commander');
        $service->cancel($lobby, $ana);
        $this->assertSame('cancelled', $lobby->fresh()->status);
    }

    public function test_link_qr_lobby_and_result_through_http(): void
    {
        [$ana, $bia, $caio] = $this->table();
        $this->actingAs($ana)->get(route('pods.create'))->assertOk()->assertDontSee('players[]', false);
        $this->post(route('pods.store'), ['format' => 'Commander'])->assertRedirect(route('pods.show', CasualPod::sole()));
        $pod = CasualPod::sole();

        // Sala de espera de quem criou: link, QR e o botão de começar (ainda travado).
        $this->get(route('pods.show', $pod))->assertOk()->assertSee($pod->inviteUrl())->assertSee(route('pods.qr', $pod), false)
            ->assertSee('Começar mesa')->assertSee('Aguardando jogadores');
        $png = $this->get(route('pods.qr', $pod))->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertStringStartsWith("\x89PNG", $png);

        // Sem conta: o link manda entrar e volta para a mesa depois.
        auth()->logout();
        $this->get($pod->inviteUrl())->assertRedirect(route('login'));

        // Com o link: vê quem está na mesa e entra.
        $this->actingAs($bia)->get($pod->inviteUrl())->assertOk()->assertSee('Ana')->assertSee('Entrar na mesa');
        $this->post(route('pods.join.store', $pod->code))->assertRedirect(route('pods.show', $pod));
        $this->actingAs($caio)->post(route('pods.join.store', $pod->code));
        // Quem não está na mesa não vê a sala nem o QR; código errado é 404.
        $this->actingAs($this->user('Zé'))->get(route('pods.show', $pod))->assertForbidden();
        $this->get(route('pods.qr', $pod))->assertForbidden();
        $this->get(route('pods.join', 'XXXXXXXXXX'))->assertNotFound();
        // Quem já está na mesa e abre o link vai direto para a sala.
        $this->actingAs($bia)->get($pod->inviteUrl())->assertRedirect(route('pods.show', $pod));

        // Quem criou começa; a sala de todo mundo vira o atalho para o contador.
        $this->actingAs($bia)->post(route('pods.start', $pod))->assertForbidden();
        $this->actingAs($ana)->post(route('pods.start', $pod))->assertRedirect(route('life.pod', $pod));
        $this->actingAs($caio)->get(route('pods.show', $pod))->assertOk()->assertSee(route('life.pod', $pod), false)->assertSee('data-pod-started', false);

        // Em Desafios aparece a mesa em andamento.
        $this->actingAs($bia)->get(route('challenges.index'))->assertOk()->assertSee('mesa-'.$pod->id, false)->assertSee(route('life.pod', $pod), false);

        $places = $this->places($pod, [$bia, $caio, $ana]);
        $this->actingAs($bia)->postJson(route('pods.report', $pod), ['placements' => $places])->assertSuccessful();
        $this->assertSame('confirmed', $pod->fresh()->status);
        // Link de mesa encerrada não deixa entrar.
        $this->actingAs($this->user('Zé2'))->get($pod->inviteUrl())->assertOk()->assertDontSee('Entrar na mesa');

        $detail = route('matches.detail', ['pod', $pod->id]);
        $this->actingAs($ana)->get(route('matches.mine'))->assertOk()->assertSee('href="'.$detail.'"', false)->assertSee('3º lugar');
        $this->get($detail)->assertOk()->assertSeeInOrder(['Mesa Commander', 'Commander', '1º', 'Bia', '2º', 'Caio', '3º', 'Ana', 'Bia venceu a mesa']);
        $this->actingAs($this->user('Zé3'))->get($detail)->assertNotFound();
    }

    public function test_new_account_from_the_link_comes_back_to_the_table_after_confirming_the_email(): void
    {
        [$ana] = $this->table();
        $pod = app(CasualPodService::class)->create($ana, 'Commander');
        $novo = User::factory()->create(['email_verified_at' => null]);

        // Abriu o link sem conta, criou a conta e caiu na tela de confirmar o e-mail: o link da mesa fica guardado.
        $this->get($pod->inviteUrl())->assertRedirect(route('login'));
        $this->actingAs($novo)->get($pod->inviteUrl())->assertRedirect(route('verification.notice'));
        $url = (new \App\Notifications\VerifyEmailNotification)->toMail($novo)->actionUrl;
        $this->get($url)->assertRedirect($pod->inviteUrl());
    }

    public function test_the_lobby_page_refreshes_itself_when_someone_joins_or_it_starts(): void
    {
        [$ana, $bia, $caio] = $this->table();
        $service = app(CasualPodService::class);
        $pod = $service->create($ana, 'Commander');
        $version = fn () => $this->actingAs($ana)->getJson(route('live.version', ['scope' => 'pod:'.$pod->id]))->assertOk()->json('v');
        $v1 = $version();
        $service->join($pod, $bia);
        $v2 = $version();
        $this->assertNotSame($v1, $v2);
        $service->join($pod, $caio);
        $service->start($pod, $ana);
        $this->assertNotSame($v2, $version());
        $this->actingAs($this->user('Zé'))->getJson(route('live.version', ['scope' => 'pod:'.$pod->id]))->assertForbidden();
    }

    public function test_life_counter_opens_one_shared_table_for_every_seat(): void
    {
        [$ana, $bia, $caio, $duda] = $this->table();
        $pod = $this->started($ana, $bia, $caio, $duda);

        $cfg = $this->config($this->actingAs($caio)->get(route('life.pod', $pod)));
        $this->assertSame('pod', $cfg['mode']);
        $this->assertSame('pod', $cfg['type']);
        $this->assertSame(40, $cfg['startingLife']);
        $this->assertSame(['Ana', 'Bia', 'Caio', 'Duda'], array_column($cfg['players'], 'name'));
        $this->assertSame(2, $cfg['meIndex']);
        $this->assertSame(['kind' => 'pod', 'method' => 'POST', 'url' => route('pods.report', $pod)], $cfg['submit']);
        $this->assertSame(route('matches.mine', ['tipo' => 'desafios']), $cfg['resultUrl']);
        $this->assertTrue($cfg['commanderDamage']);

        $table = LifeTable::findOrFail($cfg['sync']['table']);
        $this->assertSame(4, $table->seats);
        $this->assertSame($cfg['sync']['table'], $this->config($this->actingAs($ana)->get(route('life.pod', $pod)))['sync']['table']);
        $this->actingAs($duda)->postJson(route('life.tables.ops', $table), ['after' => 0, 'ops' => [['id' => 'op-duda-0001', 'type' => 'cmd', 'seat' => 3, 'from' => 0, 'd' => 5]]])->assertOk();
        $this->actingAs($this->user('Zé'))->getJson(route('life.tables.sync', $table))->assertNotFound();
        $this->actingAs($this->user('Zé2'))->get(route('life.pod', $pod))->assertForbidden();

        // Histórico de vida da mesa vira o gráfico do resumo depois do resultado.
        $this->actingAs($ana)->postJson(route('life.log.store', ['pod', $pod->id]), ['games' => [
            ['winner' => null, 'points' => [[5, 0, 30, 0], [9, 2, 0, 0], [12, 1, 0, 0], [15, 3, 0, 0]], 'out' => [[9, 2], [12, 1], [15, 3]]],
        ]])->assertCreated();

        // Antes do resultado o gráfico não aparece; lançado, o resumo mostra a mesa com quem venceu (o contador não marca
        // vencedor na mesa Commander: vem das posições).
        $this->actingAs($ana)->get(route('life.log.show', ['pod', $pod->id]))->assertNotFound();
        app(CasualPodService::class)->report($pod, $ana, $this->places($pod, [$ana, $duda, $bia, $caio]));
        $this->actingAs($bia)->get(route('matches.detail', ['pod', $pod->id]))->assertOk()
            ->assertSee('Gráfico de vida')->assertSee('vitória de Ana')->assertDontSee('sem vencedor')->assertDontSee('Game 1');
    }

    // ---------- helpers ----------

    /** @param  list<User>  $order  do 1º ao último */
    private function places(CasualPod $pod, array $order): array
    {
        $places = [];
        foreach ($order as $i => $user) {
            $places[$user->playerProfile->id] = $i + 1;
        }

        return $places;
    }

    private function assertHttpStatus(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Esperava HTTP '.$status);
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    private function config(TestResponse $response): array
    {
        $response->assertOk();
        $this->assertSame(1, preg_match('/data-config="([^"]+)"/', $response->getContent(), $m));

        return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true, 512, JSON_THROW_ON_ERROR);
    }

    private function user(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->ensurePlayerProfile()->update(['nickname' => $name]);

        return $user->fresh();
    }

    /** Ana, Bia, Caio e Duda, todos com conta (não precisam ser amigos: entram pelo link). */
    private function table(): array
    {
        return array_map(fn ($n) => $this->user($n), ['Ana', 'Bia', 'Caio', 'Duda']);
    }

    /** Mesa criada pelo primeiro, com os outros entrando pelo link na ordem, já começada. */
    private function started(User $creator, User ...$others): CasualPod
    {
        $service = app(CasualPodService::class);
        $pod = $service->create($creator, 'Commander');
        foreach ($others as $u) {
            $service->join($pod, $u);
        }
        $service->start($pod, $creator);

        return $pod->fresh();
    }
}
