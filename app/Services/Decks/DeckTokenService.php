<?php

namespace App\Services\Decks;

use App\Models\Deck;
use App\Models\DeckCard;
use App\Services\ScryfallClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tokens do deck.
 *
 * Cada carta guarda em deck_cards.tokens os tokens que cria (all_parts do Scryfall), gravados quando ela entra no deck.
 * A seção Tokens junta esses tokens com os que o dono adicionou à mão (board "token", com a quantidade que quer levar).
 * Tokens iguais (mesmo nome, tipo, P/T e cor) viram uma linha só, com todas as cartas que os criam.
 */
class DeckTokenService
{
    /** Campos guardados de cada token (deck_cards.tokens). */
    private const FIELDS = ['scryfall_id', 'name', 'type_line', 'power_toughness', 'color_identity', 'image_url'];

    public function __construct(private readonly ScryfallClient $scryfall) {}

    /**
     * Preenche "tokens" em cartas normalizadas pelo ScryfallClient (as chaves do array são mantidas).
     * Uma consulta ao Scryfall para os tokens de todas as cartas; sem resposta, o token fica sem imagem.
     *
     * @param  array<array-key, array<string, mixed>>  $cards
     * @return array<array-key, array<string, mixed>>
     */
    public function attach(array $cards): array
    {
        $ids = collect($cards)->flatMap(fn (array $card) => array_column($card['token_parts'] ?? [], 'scryfall_id'))->unique()->values()->all();
        $details = $this->details($ids);

        foreach ($cards as $key => $card) {
            $cards[$key]['tokens'] = ($card['is_token'] ?? false) ? [] : collect($card['token_parts'] ?? [])
                ->map(fn (array $part) => $details[$part['scryfall_id']] ?? Arr::only($part, self::FIELDS) + array_fill_keys(self::FIELDS, null))
                ->unique(fn (array $token) => self::key($token))->values()->all();
        }

        return $cards;
    }

    /**
     * Linhas da seção Tokens: primeiro os tokens das cartas do deck (comandante e deck antes do sideboard), em ordem
     * alfabética; os que o dono adicionou entram na mesma linha quando são o mesmo token.
     *
     * @param  Collection<int, DeckCard>  $cards  cartas jogáveis (Deck::cards())
     * @param  Collection<int, DeckCard>  $tokenCards  tokens adicionados pelo dono (Deck::tokenCards())
     * @return Collection<int, array{name: string, type_line: ?string, power_toughness: ?string, color_identity: ?string, image_url: ?string, scryfall_id: ?string, sources: list<string>, side_only: bool, card: ?DeckCard}>
     */
    public function rows(Collection $cards, Collection $tokenCards): Collection
    {
        $rows = [];
        foreach ($cards->sortBy(fn (DeckCard $card) => $card->board === DeckCard::BOARD_SIDE ? 1 : 0) as $card) {
            foreach ($card->tokens ?? [] as $token) {
                if (! is_array($token) || ! filled($token['name'] ?? null)) {
                    continue;
                }
                $key = self::key($token);
                $rows[$key] ??= Arr::only($token, self::FIELDS) + array_fill_keys(self::FIELDS, null) + ['sources' => [], 'side_only' => true, 'card' => null];
                $source = $card->faceNames()[0] ?? $card->name;
                if (! in_array($source, $rows[$key]['sources'], true)) {
                    $rows[$key]['sources'][] = $source;
                }
                if ($card->board !== DeckCard::BOARD_SIDE) {
                    $rows[$key]['side_only'] = false;
                }
            }
        }

        foreach ($tokenCards as $card) {
            $token = $card->only(self::FIELDS);
            $key = self::key($token);
            // Duas edições do mesmo token adicionadas à mão continuam em linhas separadas (cada uma com a sua quantidade).
            if (isset($rows[$key]['card'])) {
                $key .= '|'.$card->id;
            }
            $rows[$key] = array_merge($rows[$key] ?? ['sources' => [], 'side_only' => false], $token, ['card' => $card]);
        }

        return collect($rows)->sortBy([['side_only', 'asc'], ['name', 'asc'], ['power_toughness', 'asc']])->values();
    }

    /**
     * Deck aberto com cartas ainda sem os tokens (deck de antes da seção Tokens, ou carta que entrou com o Scryfall fora):
     * preenche na hora, sem esperar o cards:sync-tokens do deploy ou da tarefa diária. Uma tentativa a cada 10 minutos
     * por deck, para a página não insistir no Scryfall quando ele está fora do ar.
     *
     * @param  Collection<int, DeckCard>  $cards  cartas jogáveis (Deck::cards())
     * @return Collection<int, DeckCard>
     */
    public function fillMissing(Deck $deck, Collection $cards): Collection
    {
        if (! config('services.scryfall.fill_tokens_on_view') || ! $cards->contains(fn (DeckCard $card) => $card->tokens === null)) {
            return $cards;
        }
        if (! Cache::add('deck-tokens:fill:'.$deck->id, true, now()->addMinutes(10))) {
            return $cards;
        }

        return $this->sync($deck->id)['updated'] > 0 ? $deck->cards()->get() : $cards;
    }

    /**
     * Preenche os tokens das cartas de deck que ainda não têm o dado (cartas antigas ou adicionadas com o Scryfall fora),
     * de todos os decks ou só de um. Consulta as cartas em lotes de 75 e os tokens delas; carta que o Scryfall não
     * devolveu fica para a próxima vez.
     *
     * @return array{checked: int, found: int, updated: int, pending: int}
     */
    public function sync(?int $deckId = null): array
    {
        $pending = fn () => DeckCard::query()->whereNull('tokens')->where('board', '!=', DeckCard::BOARD_TOKEN)
            ->when($deckId, fn ($query) => $query->where('deck_id', $deckId));
        $ids = $pending()->distinct()->pluck('scryfall_id')->map(fn ($id) => strtolower((string) $id))->unique()->values()->all();
        $cards = $ids === [] ? [] : $this->attach($this->scryfall->byIds($ids));
        $updated = 0;

        foreach ($cards as $id => $card) {
            $updated += DB::table('deck_cards')->whereNull('tokens')->where('board', '!=', DeckCard::BOARD_TOKEN)
                ->when($deckId, fn ($query) => $query->where('deck_id', $deckId))
                ->where('scryfall_id', $id)
                ->update(['tokens' => json_encode($card['tokens'], JSON_UNESCAPED_UNICODE)]);
        }

        return ['checked' => count($ids), 'found' => count($cards), 'updated' => $updated, 'pending' => $pending()->count()];
    }

    /**
     * Dados dos tokens pelo ID, guardados por 7 dias: Tesouro, Goblin e Soldado se repetem em muitos decks.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function details(array $ids): array
    {
        $found = [];
        $missing = [];
        foreach ($ids as $id) {
            is_array($cached = Cache::get('scryfall:token:'.$id)) ? $found[$id] = $cached : $missing[] = $id;
        }

        foreach ($missing === [] ? [] : $this->scryfall->byIds($missing) as $id => $card) {
            $found[$id] = Arr::only($card, self::FIELDS);
            Cache::put('scryfall:token:'.$id, $found[$id], now()->addDays(7));
        }

        return $found;
    }

    /** O mesmo token em edições diferentes (o Tesouro de duas coleções) vira uma linha só. */
    private static function key(array $token): string
    {
        return mb_strtolower(implode('|', [$token['name'] ?? '', $token['type_line'] ?? '', $token['power_toughness'] ?? '', $token['color_identity'] ?? '']));
    }
}
