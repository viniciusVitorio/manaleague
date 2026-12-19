<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A política de privacidade abre sem conta e é fácil de achar (exigência da LGPD e da App Store). */
class PrivacyPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_opens_without_an_account_and_covers_the_essentials(): void
    {
        $this->get('/privacidade')->assertOk()
            ->assertSee('<title>Política de privacidade · ManaLeague</title>', false)
            ->assertSee('mailto:contato@manaleague.com.br', false)
            ->assertSee(route('account.delete'), false)
            ->assertSee('apagamos depois de 90 dias')
            ->assertSeeInOrder(['Quem cuida dos seus dados', 'O que guardamos', 'O que outras pessoas veem', 'Serviços que usamos', 'Cookies', 'como excluir', 'Seus direitos']);
    }

    public function test_footer_and_sign_up_link_to_the_policy(): void
    {
        $link = 'href="'.route('privacy').'"';
        $this->get(route('home'))->assertOk()->assertSee($link, false);
        $this->assertSame(2, substr_count($this->get(route('register'))->assertOk()->getContent(), $link));
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee($link, false);
    }
}
