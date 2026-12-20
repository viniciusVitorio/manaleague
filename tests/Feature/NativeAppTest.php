<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NativeApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dentro do app (Capacitor) a página ganha os recursos nativos; no navegador nada muda. */
class NativeAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_app_gets_the_native_script_safe_area_and_qr_button(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk()
            ->assertDontSee('native-app.js')->assertDontSee('viewport-fit=cover')->assertDontSee('data-native-scan')->assertDontSee('is-app');
        $this->inApp()->get(route('dashboard'))->assertOk()
            ->assertSee('native-app.js')->assertSee('viewport-fit=cover')->assertSee('data-native-scan')->assertSee('class="is-app"', false);
    }

    public function test_app_does_not_open_the_keyboard_or_zoom_the_login_by_itself(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('autofocus', false)->assertDontSee('maximum-scale');
        // No iPhone, focar um campo com letra menor que 16px dá zoom e corta a tela.
        $this->inApp()->get(route('login'))->assertOk()->assertDontSee('autofocus', false)->assertSee('maximum-scale=1');
    }

    public function test_login_in_the_app_keeps_the_player_signed_in_by_default(): void
    {
        $checked = 'name="remember" value="1" checked';

        $this->get(route('login'))->assertOk()->assertDontSee($checked, false);
        $this->inApp()->get(route('login'))->assertOk()->assertSee($checked, false);

        // Quem desmarcou e errou a senha não recebe a caixa marcada de volta.
        $this->inApp()->from(route('login'))->post(route('login'), ['email' => 'ana@example.com', 'password' => 'errada']);
        $this->inApp()->get(route('login'))->assertOk()->assertDontSee($checked, false);
    }

    public function test_app_config_matches_what_the_site_expects(): void
    {
        $config = json_decode((string) file_get_contents(base_path('mobile/capacitor.config.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertStringStartsWith(NativeApp::USER_AGENT, $config['ios']['appendUserAgent']);
        $this->assertStringStartsWith('https://', $config['server']['url']);
        $this->assertFileExists(base_path('mobile/www/'.$config['server']['errorPath']));
        // O Capacitor não abre se a página inicial não existir também como arquivo local.
        $this->assertFileExists(base_path('mobile/www/'.$config['server']['appStartPath']));
    }

    private function inApp(): static
    {
        return $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) AppleWebKit/605.1.15 '.NativeApp::USER_AGENT.'1');
    }
}
