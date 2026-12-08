<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** O limite de pedidos (throttle) conta cada rota à parte: buscar cartas não gasta o limite de adicionar. */
class RateLimitPerRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_searching_cards_does_not_use_up_the_limit_for_adding_to_the_collection(): void
    {
        $id = (string) Str::uuid();
        Http::fake([
            'api.scryfall.com/cards/search*' => Http::response(['object' => 'list', 'data' => []]),
            "api.scryfall.com/cards/{$id}" => Http::response([
                'object' => 'card', 'id' => $id, 'name' => 'Lightning Bolt', 'type_line' => 'Instant', 'set' => 'tst', 'cmc' => 1,
            ]),
        ]);
        $user = User::factory()->create();

        // Como quem adiciona carta por carta: algumas buscas antes de cada carta.
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($user)->getJson(route('cards.search', ['q' => 'bolt '.$i]))->assertOk();
        }

        $this->actingAs($user)->post(route('collection.store'), ['scryfall_id' => $id, 'quantity' => 1, 'condition' => 'NM'])
            ->assertSessionHas('status');
    }

    public function test_each_route_still_has_its_own_limit(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($user)->post(route('collection.import'), ['list' => '', 'condition' => 'NM']);
        }

        $this->actingAs($user)->post(route('collection.import'), ['list' => '', 'condition' => 'NM'])->assertStatus(429);
    }
}
