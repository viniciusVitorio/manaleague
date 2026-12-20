<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Página do deck: a visão "Cartas" (pilhas por custo) ao lado de "Lista e edição", que é a que abre. */
class DeckCardPilesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Deck} */
    private function deck(array $cards): array
    {
        $user = User::factory()->create();
        $deck = $user->ensurePlayerProfile()->decks()->create(['name' => 'Azul', 'format' => 'Modern']);
        foreach ($cards as [$name, $quantity, $cmc, $type, $board, $image]) {
            $deck->cards()->create(['scryfall_id' => fake()->uuid(), 'name' => $name, 'quantity' => $quantity, 'cmc' => $cmc, 'type_line' => $type, 'board' => $board,
                'image_url' => $image ? 'https://cards.scryfall.io/normal/front/'.md5($name).'.jpg' : null]);
        }

        return [$user, $deck];
    }

    public function test_list_opens_by_default_and_piles_follow_the_cost(): void
    {
        [$user, $deck] = $this->deck([
            ['Island', 20, 0, 'Basic Land — Island', 'main', true],
            ['Mulldrifter', 4, 5, 'Creature — Elemental', 'main', true],
            ['Ponder', 3, 1, 'Sorcery', 'main', false],
            ['Hydroblast', 2, 1, 'Instant', 'side', true],
        ]);

        $html = $this->actingAs($user)->get(route('decks.show', $deck))->assertOk()
            ->assertSeeInOrder(['Lista e edição', 'Cartas</label>'], false)
            ->assertSeeInOrder(['aria-label="Custo 1, 3 cartas"', 'Ponder', 'aria-label="Custo 5, 4 cartas"', 'aria-label="Terrenos, 20 cartas"', 'aria-label="Sideboard, 2 cartas"'], false)
            ->getContent();

        $this->assertMatchesRegularExpression('/id="deck-view-list"[^>]*\schecked/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="deck-view-cards"[^>]*\schecked/', $html);
        $this->assertStringContainsString('aria-label="4 Mulldrifter, ver a carta"', $html);
    }

    public function test_empty_deck_has_no_view_switch(): void
    {
        [$user, $deck] = $this->deck([]);

        $this->actingAs($user)->get(route('decks.show', $deck))->assertOk()
            ->assertSee('Nenhuma carta ainda.')
            ->assertDontSee('deck-view-switch', false)
            ->assertDontSee('deck-piles', false);
    }
}
