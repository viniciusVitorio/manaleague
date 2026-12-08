<?php

namespace App\Services;

use App\Models\Deck;
use App\Models\DeckCard;
use App\Services\Decks\DeckTokenService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeckBuilderService
{
    public const MAX_COPIES = 99;
    public const MAX_IMPORT_LINES = 250;

    /** Cartas que podem ter qualquer numero de copias alem dos terrenos basicos. */
    private const UNLIMITED = ['Relentless Rats', 'Shadowborn Apostle', 'Rat Colony', 'Persistent Petitioners', 'Dragon\'s Approach', 'Seven Dwarves', 'Slime Against Humanity', 'Hare Apparent', 'Templar Knight', 'Cid, Timeless Artificer', 'Nazgûl'];

    public function __construct(private readonly ScryfallClient $scryfall, private readonly DeckTokenService $tokens) {}

    /**
     * Adiciona (ou soma) uma carta usando dados oficiais do Scryfall. Token e emblema sempre vão para a seção Tokens;
     * as outras cartas guardam os tokens que criam (consulta o Scryfall se $card ainda não trouxer "tokens").
     */
    public function add(Deck $deck, array $card, int $quantity, string $board, bool $foil = false): DeckCard
    {
        $isToken = (bool) ($card['is_token'] ?? DeckCard::typeIsToken($card['type_line'] ?? null));
        $board = $isToken ? DeckCard::BOARD_TOKEN : $board;
        if (! $isToken && ! array_key_exists('tokens', $card)) {
            $card = $this->tokens->attach([$card])[0];
        }

        return DB::transaction(function () use ($deck, $card, $quantity, $board, $foil, $isToken): DeckCard {
            $existing = DeckCard::query()->where('deck_id', $deck->id)->where('scryfall_id', $card['scryfall_id'])->where('board', $board)->where('foil', $foil)->lockForUpdate()->first();
            // Token não tem legalidade no deck (no Scryfall ele é "not_legal" em tudo) nem cria outros tokens aqui.
            $data = $isToken ? ['pauper_legality' => null, 'tokens' => []] : ['tokens' => $card['tokens'] ?? null];

            if ($existing) {
                // Aproveita a consulta ao Scryfall para atualizar a legalidade no Pauper (pode ter mudado) e os tokens.
                $existing->update(['quantity' => min(self::MAX_COPIES, $existing->quantity + $quantity)]
                    + (! $isToken && isset($card['pauper_legality']) ? ['pauper_legality' => $card['pauper_legality']] : [])
                    + array_filter($data, fn ($value) => $value !== null));
                $result = $existing;
            } else {
                $result = $deck->cards()->create([
                    ...collect($card)->only(['scryfall_id', 'name', 'mana_cost', 'cmc', 'type_line', 'power_toughness', 'color_identity', 'rarity', 'pauper_legality', 'set_code', 'image_url', 'art_url'])->all(),
                    ...$data,
                    'board' => $board,
                    'foil' => $foil,
                    'quantity' => min(self::MAX_COPIES, $quantity),
                ]);
            }

            $this->syncColors($deck);

            return $result;
        });
    }

    /**
     * Move cópias de uma carta entre deck e sideboard. Se a carta já existe no destino, soma; se sobrar
     * cópia na origem, ela continua lá. O comandante não se move por aqui.
     *
     * @return int quantas cópias foram movidas
     */
    public function move(Deck $deck, DeckCard $card, string $board, int $copies): int
    {
        if ($card->board === $board || in_array($card->board, [DeckCard::BOARD_COMMANDER, DeckCard::BOARD_TOKEN], true)) return 0;

        return DB::transaction(function () use ($deck, $card, $board, $copies): int {
            $card = DeckCard::query()->lockForUpdate()->findOrFail($card->id);

            return $this->transfer($deck, $card, $board, $copies);
        });
    }

    /**
     * Coloca uma cópia da carta no comando. Com $replaceId, o comandante indicado volta para o deck e o total
     * de cartas não muda; sem ele, a carta entra ao lado do atual (parceiro), até o limite de dois.
     */
    public function makeCommander(Deck $deck, DeckCard $card, ?int $replaceId = null): void
    {
        DB::transaction(function () use ($deck, $card, $replaceId): void {
            $card = $deck->cards()->lockForUpdate()->findOrFail($card->id);
            $commanders = $deck->cards()->where('board', DeckCard::BOARD_COMMANDER)->lockForUpdate()->get();
            $replaced = $replaceId === null ? null : $commanders->firstWhere('id', $replaceId);

            $this->ensure($deck->isCommander(), 'Só decks do formato Commander têm comandante.');
            $this->ensure($card->board !== DeckCard::BOARD_COMMANDER && $commanders->where('name', $card->name)->isEmpty(), "{$card->name} já é comandante.");
            $this->ensure($card->canCommand(), "{$card->name} não pode ser comandante (precisa ser criatura ou planeswalker lendário, ou Background).");
            $this->ensure($replaceId === null || $replaced !== null, 'Esse comandante não está mais no deck. Atualize a página e tente de novo.');
            $this->ensure($replaced !== null || $commanders->count() < DeckCard::MAX_COMMANDERS, 'Este deck já tem '.DeckCard::MAX_COMMANDERS.' comandantes. Escolha qual trocar.');

            if ($replaced) $this->transfer($deck, $replaced, DeckCard::BOARD_MAIN, $replaced->quantity);
            $this->transfer($deck, $card, DeckCard::BOARD_COMMANDER, 1);
            $this->syncColors($deck);
        });
    }

    /** Devolve o comandante para o deck, sem apagar a carta. */
    public function removeCommander(Deck $deck, DeckCard $card): void
    {
        DB::transaction(function () use ($deck, $card): void {
            $card = $deck->cards()->lockForUpdate()->findOrFail($card->id);
            $this->ensure($card->board === DeckCard::BOARD_COMMANDER, "{$card->name} não é comandante deste deck.");

            $this->transfer($deck, $card, DeckCard::BOARD_MAIN, $card->quantity);
            $this->syncColors($deck);
        });
    }

    /** Cartas da lista que podem virar comandante (quem já comanda, mesmo em outra edição, fica de fora). */
    private function commanderCandidates(Deck $deck, Collection $cards): Collection
    {
        if (! $deck->isCommander()) return collect();

        $current = $cards->where('board', DeckCard::BOARD_COMMANDER)->pluck('name');

        return $cards->where('board', '!=', DeckCard::BOARD_COMMANDER)
            ->filter(fn (DeckCard $card) => $card->canCommand() && ! $current->contains($card->name))
            ->sortBy([['name', 'asc'], ['board', 'asc']])->values();
    }

    /** Passa cópias para outro lado, somando se a carta já está lá. Quem chama abre a transação e trava a linha. */
    private function transfer(Deck $deck, DeckCard $card, string $board, int $copies): int
    {
        $copies = min($copies, $card->quantity);
        $target = $deck->cards()->where('scryfall_id', $card->scryfall_id)->where('board', $board)->where('foil', $card->foil)->lockForUpdate()->first();

        if ($target) {
            $target->update(['quantity' => min(self::MAX_COPIES, $target->quantity + $copies)]);
        } elseif ($copies < $card->quantity) {
            $card->replicate()->fill(['board' => $board, 'quantity' => $copies])->save();
        }

        if ($target && $copies >= $card->quantity) {
            $card->delete();
        } elseif (! $target && $copies >= $card->quantity) {
            $card->update(['board' => $board]); // Moveu tudo: a mesma linha só troca de lado.
        } else {
            $card->decrement('quantity', $copies);
        }

        return $copies;
    }

    private function ensure(bool $ok, string $message): void
    {
        if (! $ok) throw ValidationException::withMessages(['card' => $message]);
    }

    /**
     * Importa uma decklist no formato usado por Arena/Moxfield/MTGO:
     *   4 Lightning Bolt
     *   1x Sol Ring (CMM) 395
     *   Sideboard / Commander como cabecalhos de secao
     *
     * @return array{added:int, missing:list<string>}
     */
    public function import(Deck $deck, string $list, bool $replace): array
    {
        $parsed = $this->parse($list, blankLineStartsSideboard: ! $deck->isCommander());
        if ($parsed === []) return ['added' => 0, 'missing' => []];

        $lookup = $this->scryfall->collection($parsed);
        $lookup['found'] = $this->tokens->attach($lookup['found']);
        $missing = [];
        $added = 0;

        DB::transaction(function () use ($deck, $parsed, $lookup, $replace, &$missing, &$added): void {
            if ($replace) {
                // Só as cartas: os tokens marcados pelo dono continuam (a lista colada costuma não trazer tokens).
                $deck->cards()->delete(); // em massa, sem eventos: marca a data da lista aqui
                Deck::touchList($deck->id);
            }

            foreach ($parsed as $line) {
                $card = ScryfallClient::pick($lookup['found'], $line['name'], $line['set'] ?? null);
                if (! $card) {
                    $missing[] = $line['name'];
                    continue;
                }

                $this->add($deck, $card, $line['quantity'], $line['board'], $line['foil'] ?? false);
                $added += $line['quantity'];
            }

            $this->syncColors($deck);
        });

        return ['added' => $added, 'missing' => array_values(array_unique($missing))];
    }

    /** @return list<array{quantity:int, name:string, board:string}> */
    public function parse(string $list, bool $blankLineStartsSideboard = true): array
    {
        $board = DeckCard::BOARD_MAIN;
        $lines = [];
        // Formato MTGO: uma linha em branco separa main e sideboard (so quando a lista nao tem cabecalhos).
        $hasHeaders = (bool) preg_match('/^\s*(sideboard|commander|comandante|deck)\s*:?\s*$/im', $list);
        $blankLineStartsSideboard = $blankLineStartsSideboard && ! $hasHeaders;

        foreach (preg_split('/\R/', $list) as $raw) {
            $line = trim($raw);
            if ($line === '' || str_starts_with($line, '//') || str_starts_with($line, '#')) {
                if ($line === '' && $blankLineStartsSideboard && $lines !== [] && $board === DeckCard::BOARD_MAIN) $board = DeckCard::BOARD_SIDE;
                continue;
            }

            $header = mb_strtolower(rtrim($line, ':'));
            if (in_array($header, ['deck', 'main', 'mainboard', 'maindeck'], true)) { $board = DeckCard::BOARD_MAIN; continue; }
            if (in_array($header, ['sideboard', 'side', 'sb'], true)) { $board = DeckCard::BOARD_SIDE; continue; }
            if (in_array($header, ['commander', 'comandante'], true)) { $board = DeckCard::BOARD_COMMANDER; continue; }
            if (in_array($header, ['tokens', 'token', 'fichas'], true)) { $board = DeckCard::BOARD_TOKEN; continue; }
            if (in_array($header, ['companion', 'maybeboard', 'considering'], true)) { $board = 'skip'; continue; }

            if (! preg_match('/^(?:(SB:)\s*)?(\d{1,3})\s*x?\s+(.+)$/i', $line, $match)) {
                $match = [null, '', '1', $line];
            }

            if ($board === 'skip') continue;

            // Separa "(SET) 123" do nome e remove "*F*" e marcadores de foil. O set indicado é respeitado na importação.
            // "*F*" (foil) e "*E*" (etched) do Moxfield viram carta foil.
            $foil = (bool) preg_match('/\s+\*[FE]\*$/i', $match[3]);
            $set = preg_match('/\s+\(([A-Z0-9]{2,6})\)(\s+[\w-]+)?(\s+\*[A-Z]+\*)?$/i', $match[3], $setMatch) ? strtoupper($setMatch[1]) : null;
            $name = trim(preg_replace('/\s+\([A-Z0-9]{2,6}\)(\s+[\w-]+)?(\s+\*[A-Z]+\*)?$/i', '', $match[3]));
            $name = trim(preg_replace('/\s+\*[A-Z]+\*$/i', '', $name));
            if ($name === '' || mb_strlen($name) > 150) continue;

            $lines[] = [
                'quantity' => max(1, min(self::MAX_COPIES, (int) $match[2])),
                'name' => $name,
                'board' => $match[1] ? DeckCard::BOARD_SIDE : $board,
                ...($set ? ['set' => $set] : []),
                ...($foil ? ['foil' => true] : []),
            ];

            if (count($lines) >= self::MAX_IMPORT_LINES) break;
        }

        return $lines;
    }

    public function syncColors(Deck $deck): void
    {
        $colors = $deck->computedColors();
        if ($colors === null) return;

        $deck->update(['colors' => $colors]);
        if ($deck->is_primary) {
            $deck->profile->update(['preferred_deck_name' => $deck->name, 'preferred_deck_colors' => $colors]);
        }
    }

    /** Estatisticas exibidas na pagina do deck. */
    public function summary(Deck $deck): array
    {
        // Deck antigo (cartas ainda sem os tokens) se completa ao ser aberto.
        $cards = $this->tokens->fillMissing($deck, $deck->cards()->get());
        $tokens = $this->tokens->rows($cards, $deck->tokenCards()->get());
        $playable = $cards->whereIn('board', [DeckCard::BOARD_MAIN, DeckCard::BOARD_COMMANDER]);
        $nonLand = $playable->reject(fn (DeckCard $card) => $card->isLand());

        $curve = collect(range(0, 7))->mapWithKeys(fn (int $cmc) => [$cmc === 7 ? '7+' : (string) $cmc => 0])->all();
        foreach ($nonLand as $card) {
            $bucket = $card->cmc >= 7 ? '7+' : (string) (int) $card->cmc;
            $curve[$bucket] += $card->quantity;
        }

        $groups = $cards->where('board', DeckCard::BOARD_MAIN)->groupBy(fn (DeckCard $card) => $card->typeGroup())
            ->sortBy(fn ($group, $label) => array_search($label, array_values(DeckCard::TYPE_GROUPS), true) === false ? 99 : array_search($label, array_values(DeckCard::TYPE_GROUPS), true));

        $nonLandCount = $nonLand->sum('quantity');

        return [
            'main' => $playable->sum('quantity'),
            'side' => $cards->where('board', DeckCard::BOARD_SIDE)->sum('quantity'),
            'lands' => $playable->filter(fn (DeckCard $card) => $card->isLand())->sum('quantity'),
            'avg_cmc' => $nonLandCount ? round($nonLand->sum(fn (DeckCard $card) => $card->cmc * $card->quantity) / $nonLandCount, 2) : 0,
            'curve' => $curve,
            'curve_max' => max(1, max($curve)),
            'commanders' => $cards->where('board', DeckCard::BOARD_COMMANDER)->values(),
            'commander_candidates' => $this->commanderCandidates($deck, $cards),
            'groups' => $groups,
            'sideboard' => $cards->where('board', DeckCard::BOARD_SIDE)->values(),
            'tokens' => $tokens,
            'cover' => $this->coverFor($deck, $cards),
            'cover_card_id' => $cards->firstWhere('id', $deck->cover_card_id)?->art_url ? $deck->cover_card_id : null,
            'cover_options' => $cards->filter(fn (DeckCard $card) => filled($card->art_url))->unique('scryfall_id')
                ->sortBy([['board', 'asc'], ['cmc', 'desc'], ['name', 'asc']])->values(),
            'warnings' => $this->warnings($deck, $cards),
        ];
    }

    /**
     * Banner do deck: carta escolhida pelo dono; senao o comandante; senao a nao-terreno de maior CMC.
     * Se a carta escolhida saiu do deck, cai para a escolha automatica.
     */
    /** Arte da capa do deck (usa as cartas já carregadas, se houver). */
    public function coverOf(Deck $deck): ?string
    {
        return $this->coverFor($deck, $deck->relationLoaded('cards') ? $deck->cards : $deck->cards()->get());
    }

    private function coverFor(Deck $deck, $cards): ?string
    {
        return ($deck->cover_card_id ? $cards->firstWhere('id', $deck->cover_card_id)?->art_url : null)
            ?? $cards->firstWhere('board', DeckCard::BOARD_COMMANDER)?->art_url
            ?? $cards->where('board', DeckCard::BOARD_MAIN)->reject(fn (DeckCard $card) => $card->isLand())->sortByDesc('cmc')->first()?->art_url;
    }

    /**
     * Lista em texto no formato do Arena (cabeçalhos Commander / Deck / Sideboard), que o Moxfield,
     * a LigaMagic e o próprio importador do ManaLeague também aceitam.
     */
    public function exportText(Deck $deck): string
    {
        $cards = $deck->cards()->get();
        $sections = ['Commander' => DeckCard::BOARD_COMMANDER, 'Deck' => DeckCard::BOARD_MAIN, 'Sideboard' => DeckCard::BOARD_SIDE];
        $blocks = [];
        foreach ($sections as $header => $board) {
            $lines = $cards->where('board', $board)->map(fn (DeckCard $card) => $card->quantity.' '.$card->name);
            if ($lines->isNotEmpty()) $blocks[] = $header."\n".$lines->implode("\n");
        }

        return $blocks === [] ? '' : implode("\n\n", $blocks)."\n";
    }

    /** Colunas do CSV do ManaBox, na mesma ordem, mais "Board" no fim para separar comandante, deck e sideboard. */
    public const CSV_COLUMNS = [
        'Name', 'Set code', 'Set name', 'Collector number', 'Foil', 'Rarity', 'Quantity', 'ManaBox ID', 'Scryfall ID',
        'Purchase price', 'Misprint', 'Altered', 'Condition', 'Language', 'Purchase price currency', 'Board',
    ];

    /**
     * Deck em CSV no padrão do ManaBox. Nome da coleção, número e idioma vêm do Scryfall pela edição salva no deck;
     * se o Scryfall não responder, essas colunas ficam vazias e o resto sai normalmente.
     */
    public function exportCsv(Deck $deck): string
    {
        $cards = $deck->cards()->get();
        $details = $cards->isEmpty() ? [] : $this->scryfall->byIds($cards->pluck('scryfall_id')->all());
        $boards = [DeckCard::BOARD_COMMANDER => 'Commander', DeckCard::BOARD_MAIN => 'Deck', DeckCard::BOARD_SIDE => 'Sideboard'];

        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::CSV_COLUMNS, ',', '"', '');
        foreach ($boards as $board => $label) {
            foreach ($cards->where('board', $board) as $card) {
                $info = $details[strtolower($card->scryfall_id)] ?? [];
                fputcsv($out, [
                    $card->name, strtoupper((string) (($info['set_code'] ?? null) ?: $card->set_code)), $info['set_name'] ?? '',
                    $info['collector_number'] ?? '', $card->foil ? 'foil' : 'normal', $card->rarity ?: ($info['rarity'] ?? ''), $card->quantity, '', $card->scryfall_id,
                    '', 'false', 'false', 'near_mint', $info['lang'] ?? 'en', '', $label,
                ], ',', '"', '');
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /** Avisos de construcao por formato (nao bloqueiam: o deck pode estar em montagem). */
    private function warnings(Deck $deck, $cards): array
    {
        $warnings = [];
        $main = $cards->whereIn('board', [DeckCard::BOARD_MAIN, DeckCard::BOARD_COMMANDER]);
        $total = $main->sum('quantity');

        if ($deck->isCommander()) {
            if ($cards->where('board', DeckCard::BOARD_COMMANDER)->isEmpty()) $warnings[] = 'Defina o comandante do deck.';
            if ($total !== 100) $warnings[] = "Decks Commander têm exatamente 100 cartas (atual: {$total}).";
            $copies = $main->reject(fn (DeckCard $card) => $card->isBasicLand() || in_array($card->name, self::UNLIMITED, true))
                ->groupBy('name')->filter(fn ($group) => $group->sum('quantity') > 1)->keys();
            if ($copies->isNotEmpty()) $warnings[] = 'Commander é singleton; cartas repetidas: '.$copies->take(5)->implode(', ').'.';
        } elseif ($deck->format && $deck->format !== 'Draft' && $deck->format !== 'Outro') {
            if ($total < 60) $warnings[] = "Decks construídos precisam de pelo menos 60 cartas (atual: {$total}).";
            $side = $cards->where('board', DeckCard::BOARD_SIDE)->sum('quantity');
            if ($side > 15) $warnings[] = "O sideboard aceita no máximo 15 cartas (atual: {$side}).";
            $over = $cards->reject(fn (DeckCard $card) => $card->isBasicLand() || in_array($card->name, self::UNLIMITED, true))
                ->groupBy('name')->filter(fn ($group) => $group->sum('quantity') > 4)->keys();
            if ($over->isNotEmpty()) $warnings[] = 'Máximo de 4 cópias por carta: '.$over->take(5)->implode(', ').'.';
        }

        return $warnings;
    }
}
