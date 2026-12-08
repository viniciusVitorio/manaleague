@php
    // Uma linha da seção Tokens, no mesmo formato da linha de carta (card-line). De onde o token vem fica na dica,
    // no texto para leitor de tela e na janela da carta, para a linha ter uma altura só, como as outras.
    $manual = $token['card'];
    $sources = $token['sources'];
    $sourceText = match (true) {
        $sources === [] => 'Adicionado por você',
        count($sources) > 3 => 'Criado por '.implode(' · ', array_slice($sources, 0, 3)).' e mais '.(count($sources) - 3),
        default => 'Criado por '.implode(' · ', $sources),
    };
    if ($token['side_only']) $sourceText .= ' (sideboard)';
    // Coleção do dono: quantos ele tem (por nome). Com quantidade marcada, mostra pedido/tem, como nas cartas.
    $ownership = null;
    if ($isOwner && ($showOwnership ?? false)) {
        $have = (int) ($owned[mb_strtolower($token['name'])] ?? 0);
        $need = $manual?->quantity;
        $ownership = [
            'text' => $need ? $need.'/'.$have : (string) $have,
            'title' => $need ? "Para levar: {$need} · Na sua coleção: {$have}" : "Na sua coleção: {$have}",
            'class' => $need ? ($have >= $need ? 'is-ok' : ($have ? 'is-some' : 'is-none')) : ($have ? 'is-ok' : 'is-none'),
        ];
    }
    $label = trim($token['name'].' '.$token['power_toughness']);
@endphp
<div class="card-line token-line">
    <span class="card-qty">@if($manual){{ $manual->quantity }}@endif</span>
    <span class="card-name" tabindex="0" title="{{ $label }} · {{ $sourceText }}"
          @if($token['image_url']) role="button" aria-haspopup="dialog" data-card-view data-card-name="{{ $label }}" data-card-image="{{ $token['image_url'] }}" data-card-type="{{ $token['type_line'] }}" data-card-note="{{ $sourceText }}" @endif>
        <span class="card-face">{{ $token['name'] }}@if($token['power_toughness'])<span class="token-pt">{{ $token['power_toughness'] }}</span>@endif
            @if($manual?->foil)<span class="foil-mark" role="img" title="Foil" aria-label="Foil">✦</span>@endif
            @if($ownership)<span class="owned-badge {{ $ownership['class'] }}" title="{{ $ownership['title'] }}">{{ $ownership['text'] }}</span>@endif
            <span class="sr-only">, {{ $sourceText }}</span>
        </span>
        @if($token['image_url'])<img class="card-preview" src="{{ $token['image_url'] }}" alt="" loading="lazy" width="244" height="340">@endif
    </span>
    <span class="card-cost"></span>
    @if($isOwner)
        <span class="card-controls">
            @if($manual)
                <form method="POST" action="{{ route('decks.cards.update', [$deck, $manual]) }}">@csrf @method('PATCH')<input type="hidden" name="delta" value="-1"><button class="qty-btn" aria-label="Levar um {{ $token['name'] }} a menos">−</button></form>
                <form method="POST" action="{{ route('decks.cards.update', [$deck, $manual]) }}">@csrf @method('PATCH')<input type="hidden" name="delta" value="1"><button class="qty-btn" aria-label="Levar mais um {{ $token['name'] }}">+</button></form>
            @elseif($token['scryfall_id'])
                {{-- Token só criado pelas cartas: o + marca quantos levar (entra como token adicionado, com quantidade). --}}
                <form method="POST" action="{{ route('decks.cards.store', $deck) }}">@csrf<input type="hidden" name="scryfall_id" value="{{ $token['scryfall_id'] }}"><input type="hidden" name="board" value="token"><button class="qty-btn" title="Marcar quantos levar" aria-label="Marcar quantos {{ $token['name'] }} levar">+</button></form>
            @endif
        </span>
    @endif
</div>
