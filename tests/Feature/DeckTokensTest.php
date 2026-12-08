<?php

namespace Tests\Feature;

use App\Models\CollectionItem;
use App\Models\Deck;
use App\Models\DeckCard;
use App\Models\User;
use App\Services\DeckBuilderService;
use App\Services\ScryfallClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Seção Tokens do deck e busca de tokens (deck e coleção). */
class DeckTokensTest extends TestCase
{
    use RefreshDatabase;

    /** Mini base de cartas usada pelo fake do Scryfall. */
    private array $catalog = [];

    /** Buscas que chegaram ao Scryfall (o "q" enviado). */
    private array $searches = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Dois tokens Goblin iguais de edições diferentes: viram uma linha só, com as duas cartas que os criam.
        $goblin = $this->token('Goblin', 'Token Creature — Goblin', '1/1', ['R']);
        $goblinOther = $this->token('Goblin', 'Token Creature — Goblin', '1/1', ['R']);
        $treasure = $this->token('Treasure', 'Token Artifact — Treasure', null, []);

        $this->catalog = [
            'Goblin' => $goblin,
            'Goblin #2' => $goblinOther,
            'Treasure' => $treasure,
            'Krenko, Mob Boss' => $this->card('Krenko, Mob Boss', '{2}{R}{R}', 4, 'Legendary Creature — Goblin Warrior', ['R'], [$goblin]),
            'Goblin Instigator' => $this->card('Goblin Instigator', '{1}{R}', 2, 'Creature — Goblin Rogue', ['R'], [$goblinOther]),
            'Dockside Extortionist' => $this->card('Dockside Extortionist', '{1}{R}', 2, 'Creature — Goblin Pirate', ['R'], [$treasure]),
            'Lightning Bolt' => $this->card('Lightning Bolt', '{R}', 1, 'Instant', ['R']),
            'Emblem of the Warmind' => $this->card('Emblem of the Warmind', '{1}{R}', 2, 'Enchantment — Aura', ['R']),
        ];

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, '/cards/search')) {
                $q = explode(' game:', $request->data()['q'] ?? '')[0];
                $this->searches[] = $q;
                $tokensOnly = str_contains($q, 't:token');
                $emblemsOnly = str_contains($q, 't:emblem');
                $needle = mb_strtolower(trim(str_replace(['t:token', 't:emblem'], '', $q)));
                $hits = array_values(array_filter($this->catalog, fn ($card, $key) => ! str_ends_with($key, '#2')
                    && str_contains(mb_strtolower($card['name']), $needle)
                    && (! $tokensOnly || $card['layout'] === 'token')
                    && (! $emblemsOnly || $card['layout'] === 'emblem')
                    && ($tokensOnly || $emblemsOnly || $card['layout'] !== 'token'), ARRAY_FILTER_USE_BOTH));

                return $hits ? Http::response(['object' => 'list', 'data' => $hits]) : Http::response(['object' => 'error', 'status' => 404], 404);
            }

            if (str_contains($url, '/cards/collection')) {
                $found = [];
                $missing = [];
                foreach ($request->data()['identifiers'] as $identifier) {
                    $card = isset($identifier['id'])
                        ? collect($this->catalog)->firstWhere('id', $identifier['id'])
                        : collect($this->catalog)->first(fn ($c) => mb_strtolower($c['name']) === mb_strtolower($identifier['name']));
                    $card ? $found[] = $card : $missing[] = $identifier;
                }

                return Http::response(['object' => 'list', 'data' => $found, 'not_found' => $missing]);
            }

            if (preg_match('#/cards/([0-9a-f-]{36})$#', $url, $match)) {
                $card = collect($this->catalog)->firstWhere('id', $match[1]);

                return $card ? Http::response($card) : Http::response(['object' => 'error'], 404);
            }

            return Http::response([], 500);
        });
    }

    public function test_tokens_created_by_deck_cards_appear_between_the_list_and_the_sideboard(): void
    {
        [$user, $deck] = $this->deck('Goblins', 'Modern');
        $this->add($user, $deck, 'Krenko, Mob Boss', 4);
        $this->add($user, $deck, 'Goblin Instigator', 4);
        $this->add($user, $deck, 'Dockside Extortionist', 1, 'side');

        // A carta guarda o token com os dados dele (imagem, P/T, cor), não só o nome.
        $krenko = $deck->cards()->where('name', 'Krenko, Mob Boss')->sole();
        $this->assertSame('Goblin', $krenko->tokens[0]['name']);
        $this->assertSame('1/1', $krenko->tokens[0]['power_toughness']);
        $this->assertSame('https://cards.scryfall.io/normal/front/goblin.jpg', $krenko->tokens[0]['image_url']);

        // O mesmo Goblin de duas edições é uma linha só; o Tesouro do sideboard vem depois, marcado.
        $rows = app(DeckBuilderService::class)->summary($deck)['tokens'];
        $this->assertSame(['Goblin', 'Treasure'], $rows->pluck('name')->all());
        $this->assertSame(['Goblin Instigator', 'Krenko'], collect($rows[0]['sources'])->map(fn ($name) => Str::before($name, ','))->sort()->values()->all());
        $this->assertTrue($rows[1]['side_only']);

        $this->actingAs($user)->get(route('decks.show', $deck))->assertOk()
            ->assertSeeInOrder(['Krenko, Mob Boss', 'Tokens', 'Goblin', '1/1', 'Criado por', 'Treasure', 'Criado por Dockside Extortionist (sideboard)', 'Sideboard'])
            // Tokens não contam nas cartas do deck.
            ->assertSee('8 no deck');
    }

    public function test_owner_sees_how_many_tokens_they_have_in_the_collection(): void
    {
        [$user, $deck] = $this->deck('Goblins');
        $this->add($user, $deck, 'Krenko, Mob Boss', 1);
        CollectionItem::create(['user_id' => $user->id, 'scryfall_id' => $this->catalog['Goblin']['id'], 'name' => 'Goblin', 'type_line' => 'Token Creature — Goblin', 'quantity' => 3, 'condition' => 'NM']);

        $this->actingAs($user)->get(route('decks.show', $deck))->assertSee('title="Na sua coleção: 3"', false);

        // Marcou quantos levar: mostra pedido/tem, como nas cartas.
        $this->add($user, $deck, 'Goblin', 5, 'token');
        $this->actingAs($user)->get(route('decks.show', $deck))->assertSee('title="Para levar: 5 · Na sua coleção: 3"', false)->assertSee('5/3');
    }

    public function test_token_added_from_search_goes_to_tokens_and_stays_out_of_the_deck(): void
    {
        [$user, $deck] = $this->deck('Burn', 'Pauper');
        $this->add($user, $deck, 'Lightning Bolt', 4);

        // Mesmo pedindo o deck principal, token vai para a seção Tokens.
        $this->add($user, $deck, 'Treasure', 2, 'main')->assertSessionHas('status', 'Treasure adicionado aos tokens.');
        $this->add($user, $deck, 'Treasure', 1, 'token');

        $token = $deck->tokenCards()->sole();
        $this->assertSame(3, $token->quantity);
        $this->assertNull($token->pauper_legality);
        $this->assertSame(1, $deck->cards()->count());

        $summary = app(DeckBuilderService::class)->summary($deck);
        $this->assertSame(4, $summary['main']);
        $this->assertSame('R', $deck->fresh()->colors);
        $this->assertStringNotContainsString('Treasure', app(DeckBuilderService::class)->exportText($deck));

        // + e − mudam a quantidade; mover para o side não se aplica a token.
        $this->actingAs($user)->patch(route('decks.cards.update', [$deck, $token]), ['delta' => 1]);
        $this->actingAs($user)->patch(route('decks.cards.update', [$deck, $token]), ['move' => 1, 'board' => 'side']);
        $this->assertSame(DeckCard::BOARD_TOKEN, $token->fresh()->board);
        $this->assertSame(4, $token->fresh()->quantity);

        $this->actingAs($user)->get(route('decks.show', $deck))->assertOk()->assertDontSee('Inválida');
    }

    public function test_only_tokens_go_to_the_tokens_section(): void
    {
        [$user, $deck] = $this->deck('Burn');

        $this->add($user, $deck, 'Lightning Bolt', 1, 'token')->assertSessionHasErrors('card');
        $this->assertSame(0, DeckCard::count());
    }

    public function test_import_reads_a_tokens_section_and_replacing_the_list_keeps_tokens(): void
    {
        [$user, $deck] = $this->deck('Goblins');

        $this->actingAs($user)->post(route('decks.cards.import', $deck), ['list' => "4 Krenko, Mob Boss\n\nTokens\n6 Goblin"])->assertSessionHasNoErrors();
        $this->assertSame(6, $deck->tokenCards()->sole()->quantity);
        $this->assertSame('Goblin', $deck->cards()->sole()->tokens[0]['name']);

        $this->actingAs($user)->post(route('decks.cards.import', $deck), ['list' => '4 Lightning Bolt', 'replace' => 1]);
        $this->assertSame(['Lightning Bolt'], $deck->cards()->pluck('name')->all());
        $this->assertSame(6, $deck->tokenCards()->sole()->quantity);
    }

    public function test_search_understands_token_words_and_the_tokens_switch(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson(route('cards.search', ['q' => 'ficha de goblin']))->assertOk()
            ->assertJsonPath('data.0.name', 'Goblin')->assertJsonPath('data.0.is_token', true)->assertJsonCount(1, 'data');
        $this->actingAs($user)->getJson(route('cards.search', ['q' => 'treasure', 'tokens' => 1]))->assertJsonPath('data.0.name', 'Treasure');
        $this->actingAs($user)->getJson(route('cards.search', ['q' => 'krenko']))->assertJsonPath('data.0.is_token', false);
        // Nome de carta com a palavra: sem resultado como emblema, busca o texto como veio.
        $this->actingAs($user)->getJson(route('cards.search', ['q' => 'emblem of the warmind']))->assertJsonPath('data.0.name', 'Emblem of the Warmind');

        // (O cliente repete uma vez a busca que volta 404; aqui importa o que foi pedido.)
        $this->assertSame(['goblin t:token', 'treasure t:token', 'krenko', 'of the warmind t:emblem', 'emblem of the warmind'], array_values(array_unique($this->searches)));

        $this->assertSame(['goblin', 't:token', true], ScryfallClient::extrasQuery('Token goblin'));
        $this->assertSame(['t:token goblin', null, false], ScryfallClient::extrasQuery('t:token goblin'));
        $this->assertSame(['soldier', 't:token', false], ScryfallClient::extrasQuery('soldier', tokens: true));
        $this->assertSame(['elspeth', 't:emblem', true], ScryfallClient::extrasQuery('emblema da elspeth'));
    }

    public function test_collection_search_finds_tokens_with_the_switch_or_the_word(): void
    {
        $user = User::factory()->create();
        CollectionItem::create(['user_id' => $user->id, 'scryfall_id' => (string) Str::uuid(), 'name' => 'Goblin', 'type_line' => 'Token Creature — Goblin', 'quantity' => 4, 'condition' => 'NM']);
        CollectionItem::create(['user_id' => $user->id, 'scryfall_id' => (string) Str::uuid(), 'name' => 'Goblin Guide', 'type_line' => 'Creature — Goblin Scout', 'quantity' => 2, 'condition' => 'NM']);

        $this->actingAs($user)->getJson(route('collection.search', ['q' => 'goblin']))->assertJsonCount(2, 'data');
        $this->actingAs($user)->getJson(route('collection.search', ['q' => 'goblin', 'tokens' => 1]))
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Goblin')->assertJsonPath('data.0.is_token', true);
        $this->actingAs($user)->getJson(route('collection.search', ['q' => 'ficha goblin']))->assertJsonCount(1, 'data');

        // Filtro de tipo da coleção também tem Token.
        $this->actingAs($user)->get(route('collection.index', ['type' => 'Token']))->assertOk()->assertSee('Goblin')->assertDontSee('Goblin Guide');
    }

    public function test_sync_command_fills_tokens_of_older_cards(): void
    {
        [, $deck] = $this->deck('Goblins');
        $krenko = $this->catalog['Krenko, Mob Boss'];
        $old = $deck->cards()->create(['scryfall_id' => $krenko['id'], 'name' => $krenko['name'], 'type_line' => $krenko['type_line'], 'quantity' => 1, 'board' => 'main']);
        $bolt = $deck->cards()->create(['scryfall_id' => $this->catalog['Lightning Bolt']['id'], 'name' => 'Lightning Bolt', 'quantity' => 1, 'board' => 'main']);
        $this->assertNull($old->tokens);

        $this->artisan('cards:sync-tokens')->expectsOutputToContain('2 linha(s) de deck preenchida(s)')->assertSuccessful();

        $this->assertSame('Goblin', $old->fresh()->tokens[0]['name']);
        $this->assertSame([], $bolt->fresh()->tokens);
    }

    public function test_older_deck_fills_its_tokens_when_opened(): void
    {
        config(['services.scryfall.fill_tokens_on_view' => true]);
        [$user, $deck] = $this->deck('Goblins');
        $other = $deck->profile->decks()->create(['name' => 'Outro']);
        $krenko = $this->catalog['Krenko, Mob Boss'];
        $old = $deck->cards()->create(['scryfall_id' => $krenko['id'], 'name' => $krenko['name'], 'type_line' => $krenko['type_line'], 'quantity' => 1, 'board' => 'main']);
        $untouched = $other->cards()->create(['scryfall_id' => $krenko['id'], 'name' => $krenko['name'], 'type_line' => $krenko['type_line'], 'quantity' => 1, 'board' => 'main']);

        // Deck de antes da seção Tokens: abrir a página já mostra o token e grava o dado (só deste deck).
        $this->actingAs($user)->get(route('decks.show', $deck))->assertOk()->assertSeeInOrder(['id="tokens"', 'Goblin', 'Krenko, Mob Boss'], false);
        $this->assertSame('Goblin', $old->fresh()->tokens[0]['name']);
        $this->assertNull($untouched->fresh()->tokens);

        // Scryfall fora do ar: a página abre sem os tokens e só tenta de novo depois de 10 minutos.
        $calls = 0;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () use (&$calls) {
            $calls++;

            return Http::response([], 503);
        });
        $this->actingAs($user)->get(route('decks.show', $other))->assertOk();
        $this->actingAs($user)->get(route('decks.show', $other))->assertOk();
        $this->assertNull($untouched->fresh()->tokens);
        $this->assertSame(2, $calls); // uma consulta (2 tentativas do cliente) na primeira visita, nenhuma na segunda
    }

    public function test_tokens_are_read_only_for_who_opens_the_shared_link(): void
    {
        [$user, $deck] = $this->deck('Goblins');
        $this->add($user, $deck, 'Krenko, Mob Boss', 1);
        $token = $deck->enableShareLink();
        auth()->logout();

        $this->get(route('decks.public', $token))->assertOk()
            ->assertSee('Criado por Krenko, Mob Boss')
            ->assertDontSee('Marcar quantos levar')->assertDontSee('Não contam nas cartas do deck');
    }

    private function add(User $user, Deck $deck, string $name, int $quantity, string $board = 'main')
    {
        return $this->actingAs($user)->post(route('decks.cards.store', $deck), ['scryfall_id' => $this->catalog[$name]['id'], 'quantity' => $quantity, 'board' => $board]);
    }

    /** @return array{0: User, 1: Deck} */
    private function deck(string $name, ?string $format = null): array
    {
        $user = User::factory()->create();

        return [$user, $user->ensurePlayerProfile()->decks()->create(['name' => $name, 'format' => $format])];
    }

    private function card(string $name, string $cost, float $cmc, string $type, array $identity, array $tokens = []): array
    {
        $slug = Str::slug($name);
        $id = (string) Str::uuid();
        $parts = array_map(fn (array $token) => ['object' => 'related_card', 'id' => $token['id'], 'component' => 'token', 'name' => $token['name'], 'type_line' => $token['type_line']], $tokens);

        return [
            'object' => 'card', 'id' => $id, 'name' => $name, 'layout' => 'normal', 'mana_cost' => $cost, 'cmc' => $cmc,
            'type_line' => $type, 'color_identity' => $identity, 'rarity' => 'common', 'set' => 'tst',
            'legalities' => ['commander' => 'legal', 'pauper' => 'legal'],
            'image_uris' => ['normal' => "https://cards.scryfall.io/normal/front/{$slug}.jpg", 'art_crop' => "https://cards.scryfall.io/art_crop/front/{$slug}.jpg"],
            // A própria carta também aparece em all_parts (combo_piece): não é token dela.
            'all_parts' => $tokens ? [['object' => 'related_card', 'id' => $id, 'component' => 'combo_piece', 'name' => $name, 'type_line' => $type], ...$parts] : null,
        ];
    }

    private function token(string $name, string $type, ?string $pt, array $colors): array
    {
        $slug = Str::slug($name);
        [$power, $toughness] = $pt ? explode('/', $pt) : [null, null];

        return array_filter([
            'object' => 'card', 'id' => (string) Str::uuid(), 'name' => $name, 'layout' => 'token', 'mana_cost' => '', 'cmc' => 0,
            'type_line' => $type, 'color_identity' => $colors, 'colors' => $colors, 'power' => $power, 'toughness' => $toughness, 'set' => 'ttst',
            'legalities' => ['commander' => 'not_legal', 'pauper' => 'not_legal'],
            'image_uris' => ['normal' => "https://cards.scryfall.io/normal/front/{$slug}.jpg", 'art_crop' => "https://cards.scryfall.io/art_crop/front/{$slug}.jpg"],
        ], fn ($value) => $value !== null);
    }
}
