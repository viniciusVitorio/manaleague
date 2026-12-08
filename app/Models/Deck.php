<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deck extends Model
{
    public const FORMATS = ['Pauper', 'Commander', 'Standard', 'Modern', 'Pioneer', 'Legacy', 'Draft', 'Outro'];

    /** Descrição curta do deck: com este limite o texto cabe em 2 linhas mesmo num celular de 360px. */
    public const DESCRIPTION_MAX = 80;

    protected $fillable = ['name', 'colors', 'format', 'description', 'is_primary', 'is_visible_to_friends'];

    // Link público: só muda por enableShareLink/disableShareLink e nunca vai para JSON.
    protected $hidden = ['share_token', 'share_token_hash'];


    // cover_card_id fica fora do $fillable de proposito: so muda pela rota propria (DeckController::cover),
    // que valida se a carta pertence a este deck.
    protected function casts(): array { return ['is_primary' => 'boolean', 'is_visible_to_friends' => 'boolean', 'cover_card_id' => 'integer', 'showcase_position' => 'integer', 'cards_updated_at' => 'datetime', 'share_token' => 'encrypted', 'shared_at' => 'datetime']; }

    /**
     * Cria (ou troca) o link público do deck: qualquer pessoa com ele vê a lista, sem conta. Um link novo revoga o anterior.
     * O token fica cifrado (para o dono copiar de novo) e a busca usa só o hash dele.
     */
    public function enableShareLink(): string
    {
        $token = bin2hex(random_bytes(20));
        $this->forceFill(['share_token' => $token, 'share_token_hash' => hash('sha256', $token), 'shared_at' => now()])->save();

        return $token;
    }

    public function disableShareLink(): void
    {
        $this->forceFill(['share_token' => null, 'share_token_hash' => null, 'shared_at' => null])->save();
    }

    public function shareUrl(): ?string
    {
        return $this->share_token ? route('decks.public', $this->share_token) : null;
    }

    public static function findShared(string $token): ?self
    {
        return static::query()->where('share_token_hash', hash('sha256', $token))->first();
    }

    /** Marca que a lista de cartas mudou agora (só cartas; capa, nome e principal não contam). */
    public static function touchList(int $deckId): void
    {
        static::query()->whereKey($deckId)->toBase()->update(['cards_updated_at' => now()]);
    }

    /** Quantos decks cabem na vitrine do perfil. showcase_position (1..N) só muda por ShowcaseController. */
    public const SHOWCASE_SLOTS = 3;

    public function profile(): BelongsTo { return $this->belongsTo(PlayerProfile::class, 'player_profile_id'); }
    /**
     * Cartas jogáveis do deck (comandante, deck e sideboard). Os tokens que o dono marca ficam de fora: não contam
     * nas cartas, na cor, nos avisos, nas banidas, na coleção nem na exportação. Eles vêm por tokenCards().
     */
    public function cards(): HasMany { return $this->hasMany(DeckCard::class)->where('board', '!=', DeckCard::BOARD_TOKEN)->orderBy('cmc')->orderBy('name'); }

    /** Tokens que o dono adicionou à seção Tokens, com a quantidade que quer levar. */
    public function tokenCards(): HasMany { return $this->hasMany(DeckCard::class)->where('board', DeckCard::BOARD_TOKEN)->orderBy('name'); }

    public function isCommander(): bool { return $this->format === 'Commander'; }

    /** Mínimo de cartas para um deck contar como "coleção única" (deixa de fora decks de Limited de 40). */
    public const SINGLE_SET_MIN_CARDS = 60;

    /**
     * Coleção única: devolve o código do set (ex.: "LTR") quando todas as cartas que não são terreno
     * do deck principal (incluindo o comandante; o sideboard não conta) são da mesma coleção.
     * O deck precisa ter pelo menos 60 cartas no total, com os terrenos contando para esse mínimo.
     * Aceita modelos DeckCard ou arrays (cartas salvas na foto do deck de um torneio).
     */
    public static function singleSetOf(iterable $cards): ?string
    {
        $sets = [];
        $total = 0;
        foreach ($cards as $card) {
            if (! in_array(data_get($card, 'board'), [DeckCard::BOARD_MAIN, DeckCard::BOARD_COMMANDER], true)) continue;
            $total += (int) data_get($card, 'quantity');
            // Terrenos (básicos ou não) ficam de fora. Em cartas de duas faces vale a face da frente.
            if (str_contains(explode(' // ', (string) data_get($card, 'type_line'))[0], 'Land')) continue;
            $sets[strtoupper((string) data_get($card, 'set_code'))] = true;
        }

        $set = count($sets) === 1 ? (string) array_key_first($sets) : '';

        return $total >= self::SINGLE_SET_MIN_CARDS && $set !== '' ? $set : null;
    }

    public function singleSet(): ?string
    {
        return self::singleSetOf($this->relationLoaded('cards') ? $this->cards : $this->cards()->get(['board', 'set_code', 'quantity', 'type_line']));
    }

    /** Cor do deck derivada da identidade de cor das cartas, na ordem WUBRG. */
    public function computedColors(): ?string
    {
        $identity = $this->cards()->pluck('color_identity')->filter()->implode('');
        $colors = collect(str_split('WUBRG'))->filter(fn (string $color) => str_contains($identity, $color))->implode('');

        if ($colors !== '') return $colors;

        return $this->cards()->exists() ? 'C' : null;
    }
}
