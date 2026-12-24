@if($activity->isNotEmpty())
    @if($ranked)
        <h3 class="achievement-category">Últimas variações</h3>
    @else
        <h2>Partidas recentes de Commander</h2>
    @endif
    <div class="tx-list">
    @foreach($activity as $item)
        @if(isset($item['transaction']))
            @php($tx = $item['transaction'])
            <div class="tx-row"><span class="delta {{ $tx->delta >= 0 ? 'up' : 'down' }}">{{ $tx->delta >= 0 ? '+' : '' }}{{ $tx->delta }}</span><div>@if($tx->event_type === 'correction')<strong>Correção da moderação</strong><small>{{ $tx->note }}</small>@else<strong>@if($isOwner)<a href="{{ route('ranked.matches.show', $tx->ranked_match_id) }}">@endif{{ $tx->rankedMatch?->playerOne?->displayName() }} {{ $tx->rankedMatch?->score_one }}×{{ $tx->rankedMatch?->score_two }} {{ $tx->rankedMatch?->playerTwo?->displayName() }}@if($isOwner)</a>@endif</strong><small>{{ $tx->format }} · {{ $tx->rating_before }} → {{ $tx->rating_after }}</small>@endif</div><time datetime="{{ $tx->effective_at->toIso8601String() }}">{{ $tx->effective_at->timezone(config('app.timezone'))->format('d/m H:i') }}</time></div>
        @else
            <div class="tx-row">
                <span class="delta tx-place {{ $item['place'] === 1 ? 'up' : '' }}">{{ $item['place'] }}º lugar</span>
                <div>
                    <strong>
                        @if($isOwner)
                            <a href="{{ route('matches.detail', [$item['kind'] === 'casual' ? 'pod' : 'tournament', $item['id']]) }}">Mesa {{ $item['format'] }}</a>
                        @else
                            Mesa {{ $item['format'] }}
                        @endif
                    </strong>
                    <small>{{ $item['context'] }} · Sem variação de ELO</small>
                </div>
                <time datetime="{{ $item['date']->toIso8601String() }}">{{ $item['date']->timezone(config('app.timezone'))->format('d/m H:i') }}</time>
            </div>
        @endif
    @endforeach
    </div>
@endif
