{{-- O deck aberto na mesa: uma pilha por custo, terrenos e sideboard no fim. Cada carta mostra a faixa do nome e a última aparece inteira.
     Tocar numa carta abre a janela dela (data-card-view, deck-builder.js). Aqui só se vê: mudar quantidade é na lista. Espera $summary. --}}
@php
    $main = $summary['groups']->flatten(1);
    $isLand = fn ($card) => $card->isLand();
    $piles = $main->reject($isLand)->sortBy([['cmc', 'asc'], ['name', 'asc']])
        ->groupBy(fn ($card) => $card->cmc >= 7 ? 'Custo 7 ou mais' : 'Custo '.(int) $card->cmc)
        ->when($main->contains($isLand), fn ($piles) => $piles->put('Terrenos', $main->filter($isLand)->sortBy([['quantity', 'desc'], ['name', 'asc']])))
        ->when($summary['sideboard']->isNotEmpty(), fn ($piles) => $piles->put('Sideboard', $summary['sideboard']));
@endphp
<div class="deck-piles">
    @foreach($piles as $label => $cards)
        <section class="deck-pile" aria-label="{{ $label }}, {{ $cards->sum('quantity') }} {{ $cards->sum('quantity') === 1 ? 'carta' : 'cartas' }}">
            <h3>{{ $label }} <span>{{ $cards->sum('quantity') }}</span></h3>
            <ol>
                @foreach($cards as $card)
                    <li>
                        <span class="deck-pile-qty">{{ $card->quantity }}</span>
                        @if($card->image_url)
                            <button type="button" class="deck-pile-card" aria-haspopup="dialog" aria-label="{{ $card->quantity }} {{ $card->name }}, ver a carta"
                                    data-card-view data-card-name="{{ $card->name }}" data-card-image="{{ $card->image_url }}" data-card-type="{{ $card->type_line }}" data-card-set="{{ strtoupper((string) $card->set_code) }}">
                                <img src="{{ $card->image_url }}" alt="" loading="lazy" width="244" height="340">
                            </button>
                        @else
                            <span class="deck-pile-card is-text">{{ $card->name }}</span>
                        @endif
                        @if(in_array($card->name, $bannedNames, true))<span class="ban-tag deck-pile-tag">Banido</span>@elseif(in_array($card->name, $invalidNames, true))<span class="ban-tag is-invalid deck-pile-tag">Inválida</span>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
</div>
