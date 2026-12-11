<?php

namespace App\Http\Controllers;

use App\Services\Life\LifeTableService;
use App\Services\ScryfallClient;
use App\Support\LifeColor;
use App\Support\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Preferências da conta: tema da interface, contador da coleção nos decks, cor e arte de comandante no contador de vida. */
class PreferencesController extends Controller
{
    public function update(Request $request, ScryfallClient $scryfall): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(Theme::ALL)],
            'show_deck_ownership' => ['nullable', 'boolean'],
            'life_color' => ['nullable', Rule::in(array_keys(LifeColor::ALL))],
            // Arte de comandante: id de carta do Scryfall, ou "none" para tirar. Sem o campo, fica como está.
            'life_art_id' => ['nullable', 'string', 'regex:/^(none|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i'],
        ], ['life_art_id.regex' => 'Escolha uma carta da busca.']);
        $values = ['theme' => $data['theme'], 'show_deck_ownership' => $request->boolean('show_deck_ownership'), 'life_color' => $data['life_color'] ?? null];
        if (! empty($data['life_art_id'])) {
            $values['life_art'] = $data['life_art_id'] === 'none' ? null : $this->art($data['life_art_id'], $scryfall);
        }
        $request->user()->forceFill($values)->save();

        return back()->with('status', 'Preferências salvas.')->withCookie(Theme::cookie($data['theme']));
    }

    /** A arte vem do Scryfall pelo id (o navegador só manda o id; a URL da imagem não vem dele). */
    private function art(string $id, ScryfallClient $scryfall): array
    {
        $card = $scryfall->card(strtolower($id));
        $url = $card['art_url'] ?? null;
        if (! $card || ! $url || ! preg_match(LifeTableService::ART_URL, $url)) {
            throw ValidationException::withMessages(['life_art_id' => 'Não foi possível buscar a arte desta carta no Scryfall. Tente de novo.']);
        }

        return ['scryfall_id' => $card['scryfall_id'], 'name' => $card['name'], 'url' => $url];
    }

    /** Atalho do menu: alterna entre escuro e claro. */
    public function toggleTheme(Request $request): RedirectResponse
    {
        $theme = Theme::current($request) === Theme::LIGHT ? Theme::DARK : Theme::LIGHT;
        $request->user()->forceFill(['theme' => $theme])->save();

        return back()->withCookie(Theme::cookie($theme));
    }
}
