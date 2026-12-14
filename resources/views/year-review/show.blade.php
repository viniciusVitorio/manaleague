@extends('layouts.app')
{{-- Retrospectiva do ano em telas, como stories. Sem JS, as telas aparecem uma embaixo da outra. --}}
{{-- Cada tela tem a cor de uma cor de mana (yir-tone-*); só aparece a tela que tem dado. --}}
@push('head')<link rel="stylesheet" href="{{ \App\Support\VersionedAsset::url('css/year-review.css') }}">@endpush
@section('content')
@php
    $year = $review['year'];
    $name = $profile->nickname ?: $profile->displayName();
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
    $deck = $review['deck'];
    $rival = $review['rival'];
    $ranked = $review['ranked'];
    $life = $review['life'];
    $achievements = $review['achievements'];
    $events = $review['events'];
    $topMonth = $review['top_month'];
    // O gráfico de meses começa no primeiro mês com partida, para não abrir com meses vazios.
    $firstMonth = collect($review['months'])->filter()->keys()->first() ?? 12;
    $monthBars = collect($review['months'])->filter(fn ($n, $m) => $m >= $firstMonth);
    $monthMax = max(1, $monthBars->max());
    $leader = $rival ? ($rival['wins'] <=> $rival['losses']) : 0;
    // Resumo: o deck ocupa a linha toda; se sobrar um cartão sozinho no fim, ele também ocupa.
    $summaryTiles = array_values(array_filter([
        ['Partidas', $review['played'], false],
        ['Aproveitamento', $review['winrate'].'%', false],
        $deck ? ['Deck do ano', $deck['name'], true] : null,
        $rival ? ['Rival', $rival['profile']->nickname ?: $rival['profile']->displayName(), false] : null,
        $ranked ? ['Pico no Ranked', $ranked['rating'], false] : null,
        $review['best_streak'] >= 2 ? ['Maior sequência', $review['best_streak'], false] : null,
        $events['titles'] ? ['Títulos', $events['titles'], false] : null,
    ]));
    $smallAfterWide = count(array_filter(array_slice($summaryTiles, 2), fn ($tile) => ! $tile[2]));
    if ($smallAfterWide % 2 === 1) {
        $summaryTiles[array_key_last($summaryTiles)][2] = true;
    }
    $shareData = [
        'year' => $year,
        'name' => $name,
        'played' => $review['played'],
        'record' => $review['wins'].'–'.$review['losses'].($review['draws'] ? '–'.$review['draws'] : ''),
        'winrate' => $review['winrate'],
        'deck' => $deck ? ['name' => $deck['name'], 'colors' => $deck['colors'], 'art' => $deck['art']] : null,
        'rival' => $rival ? ['name' => $rival['profile']->nickname ?: $rival['profile']->displayName(), 'score' => $rival['wins'].'–'.$rival['losses']] : null,
        'ranked' => $ranked ? ['rating' => $ranked['rating'], 'division' => $ranked['division']] : null,
        'streak' => $review['best_streak'],
        'month' => $topMonth ? \App\Services\YearInReviewService::MONTHS[$topMonth] : null,
        'site' => parse_url(config('app.url'), PHP_URL_HOST) ?: 'manaleague.com.br',
    ];
@endphp
<div class="yir-page">
    <a class="back-link" href="{{ route('dashboard') }}">← Meu painel</a>
    <section class="yir" data-yir aria-label="Retrospectiva {{ $year }}">
        <div class="yir-progress" aria-hidden="true"></div>
        <div class="yir-track">
            {{-- Abertura --}}
            <article class="yir-slide yir-tone-c yir-intro" id="yir-inicio">
                <span class="yir-eyebrow">Retrospectiva {{ $year }}</span>
                <h1 class="yir-title">Seu {{ $year }} no ManaLeague</h1>
                <div class="yir-who">
                    <x-avatar :of="$profile" class="ui-avatar yir-avatar" aria-hidden="true" />
                    <span>{{ $name }}</span>
                </div>
                <p class="yir-lead">
                    @if($review['short'])
                        Sua temporada ainda está começando. Veja o que já rolou.
                    @else
                        {{ $year === \App\Services\YearInReviewService::FIRST_YEAR ? 'A primeira temporada do ManaLeague' : 'Mais uma temporada' }} chegou ao fim. Veja como foi a sua.
                    @endif
                </p>
                <span class="yir-hint" data-yir-hint>Toque para continuar</span>
            </article>

            @if($review['short'])
                {{-- Pouca partida: um resumo honesto e o convite para jogar --}}
                <article class="yir-slide yir-tone-g" id="yir-comeco">
                    <span class="yir-eyebrow">Até agora</span>
                    <p class="yir-big"><span data-yir-count="{{ $review['played'] }}">{{ $review['played'] }}</span></p>
                    <p class="yir-caption">{{ $review['played'] === 1 ? 'partida confirmada' : 'partidas confirmadas' }} em {{ $year }}</p>
                    <p class="yir-lead">Com {{ \App\Services\YearInReviewService::MIN_MATCHES }} partidas a sua retrospectiva ganha deck do ano, rival e o mês mais intenso.</p>
                    <div class="yir-actions">
                        <a class="ui-btn ui-btn-primary" href="{{ route('challenges.create') }}"><x-icon name="swords" />Desafiar amigo</a>
                    </div>
                </article>
            @else
                {{-- Partidas --}}
                <article class="yir-slide yir-tone-u" id="yir-partidas">
                    <span class="yir-eyebrow">Em {{ $year }} você jogou</span>
                    <p class="yir-big"><span data-yir-count="{{ $review['played'] }}">{{ $review['played'] }}</span></p>
                    <p class="yir-caption">partidas confirmadas</p>
                    <dl class="yir-facts">
                        <div><dt>Vitórias</dt><dd>{{ $review['wins'] }}</dd></div>
                        <div><dt>Derrotas</dt><dd>{{ $review['losses'] }}</dd></div>
                        @if($review['draws'])<div><dt>Empates</dt><dd>{{ $review['draws'] }}</dd></div>@endif
                        <div><dt>Aproveitamento</dt><dd>{{ $review['winrate'] }}%</dd></div>
                    </dl>
                    <ul class="yir-kinds">
                        @foreach(\App\Services\PlayerStatsService::KINDS as $kind => $label)
                            @if($review['by_kind'][$kind])<li><span>{{ $label }}</span><b>{{ $review['by_kind'][$kind] }}</b></li>@endif
                        @endforeach
                    </ul>
                </article>

                {{-- Mês mais intenso --}}
                @if($topMonth)
                <article class="yir-slide yir-tone-r" id="yir-mes">
                    <span class="yir-eyebrow">Seu mês mais intenso</span>
                    <h2 class="yir-title">{{ \App\Services\YearInReviewService::MONTHS[$topMonth] }}</h2>
                    <p class="yir-caption">{{ $plural($review['months'][$topMonth], 'partida', 'partidas') }}</p>
                    <ol class="yir-months">
                        @foreach($monthBars as $month => $count)
                            <li class="{{ $month === $topMonth ? 'is-top' : '' }}" title="{{ \App\Services\YearInReviewService::MONTHS[$month] }}: {{ $plural($count, 'partida', 'partidas') }}">
                                <span class="yir-month-bar" style="--h: {{ round($count / $monthMax * 100) }}%"></span>
                                <span class="yir-month-label" aria-hidden="true">{{ mb_strtolower(mb_substr(\App\Services\YearInReviewService::MONTHS[$month], 0, 3)) }}</span>
                                <span class="sr-only">{{ \App\Services\YearInReviewService::MONTHS[$month] }}: {{ $plural($count, 'partida', 'partidas') }}</span>
                            </li>
                        @endforeach
                    </ol>
                </article>
                @endif

                {{-- Deck do ano --}}
                @if($deck)
                <article class="yir-slide yir-tone-c yir-deck @if($deck['art']) has-art @endif" id="yir-deck" @if($deck['art']) style="--art: url('{{ $deck['art'] }}')" @endif>
                    <span class="yir-eyebrow">Deck do ano</span>
                    <h2 class="yir-title">{{ $deck['name'] }}</h2>
                    @if($deck['colors'])
                        <span class="yir-pips" title="Cores: {{ $deck['colors'] }}">@foreach(str_split(strtolower($deck['colors'])) as $color)<i class="pip-{{ $color }}" aria-hidden="true"></i>@endforeach<span class="sr-only">Cores: {{ $deck['colors'] }}</span></span>
                    @endif
                    <dl class="yir-facts">
                        <div><dt>Partidas</dt><dd>{{ $deck['played'] }}</dd></div>
                        <div><dt>Recorde</dt><dd>{{ $deck['wins'] }}–{{ $deck['losses'] }}</dd></div>
                        <div><dt>Eventos</dt><dd>{{ $deck['events'] }}</dd></div>
                    </dl>
                </article>
                @endif

                {{-- Rival do ano --}}
                @if($rival)
                <article class="yir-slide yir-tone-b" id="yir-rival">
                    <span class="yir-eyebrow">Rival do ano</span>
                    <div class="yir-versus">
                        <x-avatar :of="$profile" class="ui-avatar yir-avatar-lg" aria-hidden="true" />
                        <p class="yir-score"><b class="{{ $leader > 0 ? 'is-lead' : '' }}">{{ $rival['wins'] }}</b><span>–</span><b class="{{ $leader < 0 ? 'is-lead' : '' }}">{{ $rival['losses'] }}</b></p>
                        <x-avatar :of="$rival['profile']" class="ui-avatar yir-avatar-lg" aria-hidden="true" />
                    </div>
                    <h2 class="yir-title">{{ $rival['profile']->nickname ?: $rival['profile']->displayName() }}</h2>
                    <p class="yir-caption">Vocês se enfrentaram {{ $rival['played'] }} vezes</p>
                    <p class="yir-lead">
                        @if($leader > 0) Você levou a melhor. @elseif($leader < 0) Ainda dá tempo de virar esse placar. @else Empate perfeito. Alguém precisa desempatar. @endif
                    </p>
                    <span class="sr-only">Seu placar contra {{ $rival['profile']->nickname ?: $rival['profile']->displayName() }}: {{ $plural($rival['wins'], 'vitória', 'vitórias') }}, {{ $plural($rival['losses'], 'derrota', 'derrotas') }}</span>
                </article>
                @endif

                {{-- Eventos e sequência --}}
                @if($events['played'] || $review['best_streak'] >= 2)
                <article class="yir-slide yir-tone-w" id="yir-eventos">
                    @if($events['played'])
                        <span class="yir-eyebrow">Eventos</span>
                        <p class="yir-big"><span data-yir-count="{{ $events['played'] }}">{{ $events['played'] }}</span></p>
                        <p class="yir-caption">{{ $events['played'] === 1 ? 'evento disputado' : 'eventos disputados' }}</p>
                        @if($events['titles'])
                            <p class="yir-badge"><x-icon name="crown" />{{ $plural($events['titles'], 'título', 'títulos') }}</p>
                        @endif
                    @endif
                    @if($review['best_streak'] >= 2)
                        <dl class="yir-facts">
                            <div><dt>Maior sequência</dt><dd>{{ $plural($review['best_streak'], 'vitória', 'vitórias') }} seguidas</dd></div>
                        </dl>
                    @endif
                </article>
                @endif

                {{-- Ranked --}}
                @if($ranked)
                <article class="yir-slide yir-tone-u" id="yir-ranked">
                    <span class="yir-eyebrow">Seu pico no Ranked</span>
                    <p class="yir-big"><span data-yir-count="{{ $ranked['rating'] }}">{{ $ranked['rating'] }}</span></p>
                    <p class="yir-caption">de ELO em {{ $ranked['format'] }}</p>
                    <p class="yir-badge"><x-icon name="trophy" />{{ $ranked['division'] }}</p>
                </article>
                @endif

                {{-- Conquistas --}}
                @if($achievements['count'])
                <article class="yir-slide yir-tone-g" id="yir-conquistas">
                    <span class="yir-eyebrow">Conquistas</span>
                    <p class="yir-big"><span data-yir-count="{{ $achievements['count'] }}">{{ $achievements['count'] }}</span></p>
                    <p class="yir-caption">{{ $achievements['count'] === 1 ? 'conquista desbloqueada' : 'conquistas desbloqueadas' }}</p>
                    <ul class="yir-trophies">
                        @foreach(array_slice($achievements['items'], -8) as $item)
                            <li title="{{ $item['name'] }}"><span aria-hidden="true">{{ $item['icon'] }}</span><span class="sr-only">{{ $item['name'] }}</span></li>
                        @endforeach
                    </ul>
                </article>
                @endif

                {{-- Contador de vida --}}
                @if($life)
                <article class="yir-slide yir-tone-r" id="yir-mesa">
                    <span class="yir-eyebrow">Na mesa</span>
                    <p class="yir-big"><span data-yir-count="{{ $life['minutes'] }}">{{ $life['minutes'] }}</span></p>
                    <p class="yir-caption">{{ $life['minutes'] === 1 ? 'minuto' : 'minutos' }} de jogo no contador de vida</p>
                    <p class="yir-lead">{{ $plural($life['games'], 'game ficou salvo', 'games ficaram salvos') }} com o histórico de vida, lance a lance.</p>
                </article>
                @endif

                {{-- Resumo para compartilhar --}}
                <article class="yir-slide yir-tone-c yir-summary" id="yir-resumo">
                    <span class="yir-eyebrow">Retrospectiva {{ $year }}</span>
                    <h2 class="yir-title">{{ $name }}</h2>
                    <dl class="yir-grid">
                        @foreach($summaryTiles as [$label, $value, $wide])
                            <div @class(['is-wide' => $wide])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <div class="yir-actions" data-yir-share hidden>
                        <button type="button" class="ui-btn ui-btn-primary" data-yir-share-story><x-icon name="share" />Compartilhar nos stories</button>
                        <button type="button" class="ui-btn ui-btn-outline" data-yir-download><x-icon name="download" />Baixar imagem</button>
                    </div>
                    <p class="yir-feedback" data-yir-feedback role="status" aria-live="polite"></p>
                </article>
            @endif
        </div>
        <div class="yir-controls">
            <button type="button" class="yir-control" data-yir-prev aria-label="Tela anterior" title="Tela anterior"><x-icon name="chevron-left" /></button>
            <button type="button" class="yir-control" data-yir-pause aria-label="Pausar" title="Pausar"><x-icon name="pause" class="yir-icon-pause" /><x-icon name="play" class="yir-icon-play" /></button>
            <button type="button" class="yir-control" data-yir-restart aria-label="Ver de novo" title="Ver de novo"><x-icon name="rotate-ccw" /></button>
            <button type="button" class="yir-control" data-yir-next aria-label="Próxima tela" title="Próxima tela"><x-icon name="chevron-right" /></button>
        </div>
    </section>
</div>
@unless($review['short'])
<script type="application/json" id="yir-data">@json($shareData)</script>
@endunless
<script src="{{ \App\Support\VersionedAsset::url('js/year-review.js') }}" defer></script>
@endsection
