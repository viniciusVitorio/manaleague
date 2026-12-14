@extends('layouts.app')
@push('head')<link rel="stylesheet" href="{{ \App\Support\VersionedAsset::url('css/ranked.css') }}"><link rel="stylesheet" href="{{ \App\Support\VersionedAsset::url('css/landing.css') }}">@endpush
@php
    $title = 'ManaLeague - decks, coleção, partidas, campeonatos e torneios de Magic';
    $og = ['title' => $title, 'description' => 'Monte e teste decks, saiba quanto vale sua coleção, desafie amigos valendo ELO e organize campeonatos e torneios. Seu Magic inteiro num lugar só.'];
    $systems = array_values(\App\Models\Tournament::SYSTEMS);
    $rankedFormats = config('ranked.formats', []);
    $achievementCount = count(\App\Services\AchievementService::definitions());
    $tiers = ['ferro' => 'Ferro', 'bronze' => 'Bronze', 'prata' => 'Prata', 'ouro' => 'Ouro', 'platina' => 'Platina', 'diamante' => 'Diamante', 'mestre' => 'Mestre'];
    // Arte das cartas do exemplo de vitrine (recortes oficiais do Scryfall, mesma origem das capas de deck do app).
    $showcaseArt = [
        'faeries' => 'https://cards.scryfall.io/art_crop/front/3/8/3899605d-2203-4ab6-9ff5-69490382eea4.jpg?1783939994',
        'atraxa' => 'https://cards.scryfall.io/art_crop/front/d/0/d0d33d52-3d28-4635-b985-51e126289259.jpg?1783930136',
        'boros' => 'https://cards.scryfall.io/art_crop/front/7/6/76c3cad2-1e25-4abe-878d-9194de6fcc27.jpg?1790212061',
    ];
    $tabs = [['decks', 'Decks'], ['colecao', 'Coleção'], ['mesa', 'Mesa e desafios'], ['ranked', 'Ranked'], ['eventos', 'Eventos'], ['comunidade', 'Comunidade']];
    $audiences = [
        ['user', 'Para quem joga', 'Seu histórico de Magic, finalmente guardado.', [
            'Decks, coleção e lista de compras no mesmo lugar',
            'Estatísticas, sequências e confronto direto com cada amigo',
            'Ranque por formato e conquistas para desbloquear',
        ]],
        ['users', 'Para o grupo de amigos', 'A rivalidade da mesa da cozinha, valendo pontos.', [
            'Desafios 1v1 casuais ou ranqueados',
            'Ranking do grupo, feed e destaques da semana',
            'Troca de cartas: veja quem tem o que falta no seu deck',
        ]],
        ['shield', 'Para lojas e organizadores', 'O evento anda sozinho enquanto você atende o balcão.', [
            implode(', ', array_slice($systems, 0, -1)).' e '.end($systems),
            'Check-in, cronômetro, QR de inscrição e Modo TV',
            'Clube da loja com mural, agenda e ranking acumulado',
        ]],
    ];
@endphp
@section('content')
{{-- HERO --}}
<section class="lp-hero">
    <div class="lp-copy">
        <p class="eyebrow">Para jogadores, grupos e lojas de Magic</p>
        <h1>Seu Magic inteiro num lugar só</h1>
        <p class="lp-lead">Monte e teste decks, saiba quanto vale sua coleção, desafie amigos valendo ELO e organize campeonatos e torneios, da mesa da cozinha ao evento da loja.</p>
        <div class="lp-actions">
            @auth
                <a class="ui-btn ui-btn-primary lp-btn" href="{{ route('dashboard') }}">Ir para o painel <x-icon name="arrow-right" :size="16" /></a>
                <a class="ui-btn ui-btn-outline lp-btn" href="{{ route('decks.index') }}"><x-icon name="layers" :size="16" /> Meus decks</a>
            @else
                <a class="ui-btn ui-btn-primary lp-btn" href="{{ route('register') }}">Criar minha conta <x-icon name="arrow-right" :size="16" /></a>
                <a class="ui-btn ui-btn-outline lp-btn" href="{{ route('login') }}">Já tenho conta</a>
            @endauth
        </div>
        <ul class="lp-proof">
            <li>Cartas oficiais do Scryfall</li>
            <li>Feito para o celular</li>
            <li>Sem instalar nada</li>
        </ul>
    </div>

    <figure class="lp-shot lp-profile" aria-label="Exemplo de perfil de jogador">
        <div class="lp-profile-head">
            <i class="lp-av lp-av-lg">VR</i>
            <div>
                <strong>Vini Rodrigues</strong>
                <span class="lp-muted">/p/vini · 12 amigos</span>
            </div>
            <span class="tier-badge tier-ouro">@include('ranked.partials.emblem', ['key' => 'ouro', 'size' => 18])Ouro II</span>
        </div>
        <dl class="lp-stats">
            <div><dt>Vitórias–derrotas</dt><dd>38–17</dd></div>
            <div><dt>Aproveitamento</dt><dd>69%</dd></div>
            <div><dt>Maior sequência</dt><dd>7</dd></div>
        </dl>
        <div class="lp-profile-block">
            <span class="lp-kicker">Vitrine de decks</span>
            <ul class="lp-decks">
                <li style="--art:url('{{ $showcaseArt['faeries'] }}')"><span>Mono-U Faeries</span><small>Pauper @include('partials.color-pips', ['colors' => 'U'])</small></li>
                <li style="--art:url('{{ $showcaseArt['atraxa'] }}')"><span>Atraxa Superfriends</span><small>Commander @include('partials.color-pips', ['colors' => 'WUBG'])</small></li>
                <li style="--art:url('{{ $showcaseArt['boros'] }}')"><span>Boros Energy</span><small>Modern @include('partials.color-pips', ['colors' => 'RW'])</small></li>
            </ul>
        </div>
        <div class="lp-profile-block">
            <div class="lp-trophies"><span class="lp-kicker">Conquistas</span><span class="lp-mono">14/{{ $achievementCount }}</span></div>
            <span class="lp-progress" aria-hidden="true"><i style="width: {{ round(14 / max(1, $achievementCount) * 100) }}%"></i></span>
        </div>
        <div class="lp-toast">
            <x-icon name="circle-check" :size="16" />
            <span><b>Lucas confirmou o placar</b> · Pauper MD3 · <span class="lp-mono">2×1</span> · <span class="lp-up"><span class="lp-mono">+16</span> ELO</span></span>
        </div>
    </figure>
</section>


{{-- PARA QUEM --}}
<section class="lp-section" aria-labelledby="lp-who-title">
    <div class="lp-section-head">
        <p class="eyebrow">Para quem é</p>
        <h2 id="lp-who-title">Do jogador de sexta à loja cheia de mesas</h2>
    </div>
    <div class="lp-features">
        @foreach($audiences as [, $name, $tagline, $items])
            <article class="lp-feature">
                <h3 class="lp-feature-title">{{ $name }}</h3>
                <p>{{ $tagline }}</p>
                <ul>
                    @foreach($items as $item)
            <li><span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            </article>
        @endforeach
    </div>
</section>

{{-- FUNCIONALIDADES: uma aba por área. As abas são links (#decks...) e o painel aberto vem do :target, então o link direto funciona e não precisa de JS. --}}
<section class="lp-tour" aria-labelledby="lp-tour-title">
    <div class="lp-section-head">
        <p class="eyebrow">Funcionalidades</p>
        <h2 id="lp-tour-title">Tudo o que acontece na mesa, registrado</h2>
    </div>
    <nav class="lp-tour-tabs" aria-label="Funcionalidades">
        @foreach($tabs as [$id, $label])
            <a class="lp-tour-tab" href="#{{ $id }}" data-tab="{{ $id }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="lp-tour-panels">
        <article class="lp-tour-panel" id="decks" aria-labelledby="lp-decks-title">
            <div class="lp-tour-copy">
                <h3 id="lp-decks-title">Monte, teste e chegue com o deck certo</h3>
                <p>Busque cartas até pelo nome em português e importe a lista do Arena, MTGO, Moxfield ou LigaMagic.</p>
                <ul class="lp-list">
                    <li><b>Simulador de mão</b> com mulligan de Londres</li>
                    <li>Aviso de <b>carta banida</b> no formato, atualizado todo dia</li>
                    <li>Histórico de versões e comparador de decks</li>
                </ul>
            </div>
            <figure class="lp-shot" aria-label="Exemplo de deck">
            <div class="lp-shot-head">
                <div><span class="lp-kicker">Pauper · 60 cartas · 15 no side</span><strong>Mono-U Faeries</strong></div>
                @include('partials.color-pips', ['colors' => 'U'])
            </div>
            <ul class="lp-cards">
                <li><b>4</b><span>Spellstutter Sprite</span><span class="lp-cost">@include('partials.mana-cost', ['symbols' => ['1', 'U']])</span></li>
                <li><b>4</b><span>Counterspell</span><span class="lp-cost">@include('partials.mana-cost', ['symbols' => ['U', 'U']])</span></li>
                <li><b>4</b><span>Moon-Circuit Hacker</span><span class="lp-cost">@include('partials.mana-cost', ['symbols' => ['1', 'U']])</span></li>
                <li><b>2</b><span>Gush</span><span class="ui-badge ui-badge-danger">Banido</span></li>
                <li><b>16</b><span>Island</span><span></span></li>
            </ul>
            <div class="lp-hand">
                <span class="lp-kicker">Simulador · 1.000 mãos</span>
                <div class="lp-bars" aria-hidden="true">
                    @foreach([['0', 3], ['1', 9], ['2', 27], ['3', 34], ['4', 19], ['5+', 8]] as [$lands, $pct])
                        <div><span><i style="height: {{ round($pct / 34 * 100) }}%"></i></span><small>{{ $lands }}</small></div>
                    @endforeach
                </div>
                <span class="lp-muted">Terrenos na mão inicial · 80% das mãos com 2 a 4</span>
            </div>
        </figure>
        </article>
        <article class="lp-tour-panel" id="colecao" aria-labelledby="lp-colecao-title">
            <div class="lp-tour-copy">
                <h3 id="lp-colecao-title">Saiba o que você tem e o que falta</h3>
                <p>Cadastre suas cartas e veja quanto vale a coleção e quanto falta para cada deck.</p>
                <ul class="lp-list">
                    <li>Lista de compras pronta para cada deck</li>
                    <li><b>Fichário de trocas</b> com os amigos</li>
                    <li>Filtros por cor, tipo, raridade e preço</li>
                </ul>
            </div>
            <figure class="lp-shot" aria-label="Exemplo de coleção">
            <dl class="lp-stats lp-stats-2">
                <div><dt>Cartas na coleção</dt><dd>2.413</dd></div>
                <div><dt>Valor estimado</dt><dd>US$ 1.284</dd></div>
            </dl>
            <div class="lp-row-card">
                <div><span class="lp-kicker">Faltantes · Atraxa Superfriends</span><strong>Faltam 6 cartas</strong></div>
                <span class="ui-btn ui-btn-outline ui-btn-sm" aria-hidden="true"><x-icon name="download" :size="14" /> Lista de compras</span>
            </div>
            <span class="lp-kicker lp-pad">Amigos com cartas da sua lista</span>
            <ul class="lp-feed">
                <li><i class="lp-av">LP</i><span><b>Lucas P.</b> tem 1× Doubling Season para troca</span><small>NM</small></li>
                <li><i class="lp-av">AM</i><span><b>Ana M.</b> tem 2× Teferi's Protection para troca</span><small>LP · foil</small></li>
            </ul>
        </figure>
        </article>
        <article class="lp-tour-panel" id="mesa" aria-labelledby="lp-mesa-title">
            <div class="lp-tour-copy">
                <h3 id="lp-mesa-title">Desafie um amigo e o placar fica para sempre</h3>
                <p>Séries em melhor de 1, 3 ou 5, casuais ou valendo ranque. O resultado só conta quando os dois confirmam.</p>
                <ul class="lp-list">
                    <li><b>Contador de vida</b> com veneno e dano de comandante</li>
                    <li><b>Histórico de vida</b> de cada game salvo na partida, lance a lance</li>
                    <li><b>Rivalidades</b> com seu retrospecto contra cada amigo e revanche em um toque</li>
                </ul>
            </div>
            <figure class="lp-shot lp-history" aria-label="Exemplo do histórico de vida de uma partida">
                <div class="lp-shot-head">
                    <div><span class="lp-kicker">Histórico da partida · Pauper MD3</span><strong>Vini × Lucas</strong></div>
                    <span class="lp-muted lp-mono">2×1</span>
                </div>
                <div class="lp-history-game">
                    <div class="lp-history-cap"><strong>Game 1</strong><span>vitória de Vini · 13 min</span></div>
                    <div class="lp-history-frame">
                        <div class="lp-history-y" aria-hidden="true"><span style="top:16.7%">20</span><span style="top:58.3%">10</span><span style="top:100%">0</span></div>
                        <div class="lp-history-plot" role="img" aria-label="Vida de cada jogador no game 1: Vini terminou com 11, Lucas terminou com 0">
                            <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                <line x1="0" x2="1000" y1="167" y2="167" class="lp-history-grid is-start" />
                                <line x1="0" x2="1000" y1="583" y2="583" class="lp-history-grid" />
                                <line x1="0" x2="1000" y1="1000" y2="1000" class="lp-history-grid" />
                                <polyline points="0,167 308,250 462,417 615,625 769,792 1000,1000" class="lp-history-line is-p2" />
                                <polyline points="0,167 231,167 385,292 692,458 923,542 1000,542" class="lp-history-line is-p1" />
                            </svg>
                            <i class="lp-history-dot is-p1" style="left:100.0%;top:54.2%"></i>
                            <i class="lp-history-dot is-p2" style="left:100.0%;top:100.0%"></i>
                        </div>
                        <ul class="lp-history-ends" aria-hidden="true"><li class="is-p1" style="top:54.2%">11</li><li class="is-p2" style="top:100%">0</li></ul>
                    </div>
                    <ul class="lp-history-legend" aria-hidden="true"><li class="is-p1">Vini</li><li class="is-p2">Lucas</li></ul>
                </div>
                <table class="lp-history-log">
                    <caption>Lance a lance</caption>
                    <thead><tr><th scope="col">Momento</th><th scope="col">Jogador</th><th scope="col">Vida</th><th scope="col">Mudança</th></tr></thead>
                    <tbody>
                        <tr><td>10:02</td><td><i class="is-p2" aria-hidden="true"></i>Lucas</td><td>5</td><td class="is-down">−4</td></tr>
                        <tr><td>11:48</td><td><i class="is-p1" aria-hidden="true"></i>Vini</td><td>11</td><td class="is-down">−2</td></tr>
                        <tr><td>13:10</td><td><i class="is-p2" aria-hidden="true"></i>Lucas</td><td>0</td><td class="is-down">−5</td></tr>
                    </tbody>
                </table>
            </figure>
        </article>
        <article class="lp-tour-panel" id="ranked" aria-labelledby="lp-ranked-title">
            <div class="lp-tour-copy">
                <h3 id="lp-ranked-title">De Ferro a Mestre, temporada após temporada</h3>
                <p>ELO e PDL em cada formato: {{ implode(', ', array_slice($rankedFormats, 0, -1)) }} e {{ end($rankedFormats) }}.</p>
                <ul class="lp-list">
                    <li>{{ count($tiers) }} patentes com divisões, sem série de promoção</li>
                    <li>Placar confirmado pelos dois e histórico auditável</li>
                    <li>Ranking final da temporada no seu perfil</li>
                </ul>
            </div>
            <figure class="lp-shot" aria-label="Exemplo de ranque">
            <div class="lp-rank">
                @include('ranked.partials.emblem', ['key' => 'platina', 'size' => 56])
                <div>
                    <span class="lp-kicker">Pauper · Temporada {{ now()->year }}</span>
                    <strong>Platina II</strong>
                    <span class="lp-muted">1.212 ELO · 14/25 PDL</span>
                    <span class="lp-progress" aria-hidden="true"><i style="width: 56%"></i></span>
                </div>
            </div>
            <ul class="lp-deltas">
                <li><span>vs. Lucas P. · 2×1</span><b class="lp-up">+16</b></li>
                <li><span>vs. Ana M. · 0×2</span><b class="lp-down">−12</b></li>
                <li><span>vs. Caio G. · 2×0</span><b class="lp-up">+15</b></li>
            </ul>
            <div class="lp-ladder" aria-label="Patentes">
                @foreach($tiers as $key => $name)
                    <span>@include('ranked.partials.emblem', ['key' => $key, 'size' => 26])<small>{{ $name }}</small></span>
                @endforeach
            </div>
        </figure>
        </article>
        <article class="lp-tour-panel" id="eventos" aria-labelledby="lp-eventos-title">
            <div class="lp-tour-copy">
                <h3 id="lp-eventos-title">Do convite ao pódio, sem planilha</h3>
                <p>Pontos corridos ou mata-mata, com as regras do formato ou da casa.</p>
                <ul class="lp-list">
                    <li>Placar enviado pelo celular e confirmado pelo oponente</li>
                    <li>QR de inscrição, check-in e cronômetro da rodada</li>
                    <li><b>Modo TV</b> para o telão e página pública para o WhatsApp</li>
                </ul>
            </div>
            <figure class="lp-shot" aria-label="Exemplo da arena de um campeonato em andamento">
            <div class="lp-shot-head">
                <div><span class="lp-kicker">Pauper · Suíço</span><strong>Friday Night Magic</strong></div>
                <span class="ui-badge ui-badge-success"><span class="ui-dot"></span>Ao vivo</span>
            </div>
            <div class="lp-preview-bar">
                <span>Rodada 3 de 4</span>
                <span class="lp-timer"><x-icon name="clock" :size="14" /> 38:12</span>
            </div>
            <ol class="lp-standings">
                <li class="lp-standings-head" aria-hidden="true"><span>#</span><span>Jogador</span><span>V–D</span><span>Pts</span></li>
                <li><b>1</b><span><i class="lp-av">VR</i>Vini R.</span><span>2–0</span><strong>6</strong></li>
                <li><b>2</b><span><i class="lp-av">LP</i>Lucas P.</span><span>2–0</span><strong>6</strong></li>
                <li><b>3</b><span><i class="lp-av">AM</i>Ana M.</span><span>1–1</span><strong>3</strong></li>
                <li><b>4</b><span><i class="lp-av">CG</i>Caio G.</span><span>1–1</span><strong>3</strong></li>
            </ol>
            <div class="lp-row-card">
                <div><span class="lp-kicker">Mesa 2</span><span>Ana M. <b>2 × 1</b> Caio G.</span></div>
                <span class="ui-badge ui-badge-warning">Aguardando confirmação</span>
            </div>
        </figure>
        </article>
        <article class="lp-tour-panel" id="comunidade" aria-labelledby="lp-comunidade-title">
            <div class="lp-tour-copy">
                <h3 id="lp-comunidade-title">O grupo e a loja juntos num feed</h3>
                <p>Crie o clube da loja ou do grupo, aberto ou só com convite.</p>
                <ul class="lp-list">
                    <li><b>Clubes</b> com mural, agenda e ranking acumulado</li>
                    <li>Feed com campeões, subidas de patente e conquistas</li>
                    <li>{{ $achievementCount }} conquistas, algumas secretas</li>
                </ul>
            </div>
            <figure class="lp-shot" aria-label="Exemplo do feed da comunidade">
            <div class="lp-shot-head">
                <div><span class="lp-kicker">Clube · 34 membros</span><strong>Liga da Quinta</strong></div>
                <span class="ui-badge">Público</span>
            </div>
            <ul class="lp-feed">
                <li><i class="lp-av">AM</i><span><b>Ana M.</b> é a campeã do Friday Night Magic</span><small><x-icon name="crown" :size="16" /></small></li>
                <li><i class="lp-av">CG</i><span><b>Caio G.</b> subiu para Diamante II no Modern</span><small>@include('ranked.partials.emblem', ['key' => 'diamante', 'size' => 18])</small></li>
                <li><i class="lp-av">LP</i><span><b>Lucas P.</b> desbloqueou "On Fire": 3 vitórias seguidas</span><small><x-icon name="medal" :size="16" /></small></li>
                <li><i class="lp-av">VR</i><span><b>Vini R.</b> abriu inscrições: Commander de sábado</span><small><x-icon name="calendar" :size="16" /></small></li>
            </ul>
        </figure>
        </article>
    </div>
</section>

<section class="lp-cta">
    <div>
        <h2>Chame o seu grupo para a próxima</h2>
        <p>Crie a conta, cadastre o primeiro deck e mande o seu código de amigo para a galera.</p>
    </div>
    @auth
        <a class="ui-btn ui-btn-outline lp-btn" href="{{ route('challenges.create') }}"><x-icon name="swords" :size="16" /> Desafiar um amigo</a>
    @else
        <a class="ui-btn ui-btn-primary lp-btn" href="{{ route('register') }}">Criar minha conta <x-icon name="arrow-right" :size="16" /></a>
    @endauth
</section>

<p class="lp-legal">ManaLeague é conteúdo de fã não oficial, permitido pela <a href="https://company.wizards.com/pt-br/legal/fancontentpolicy" rel="noopener" target="_blank">Política de Conteúdo de Fãs</a>; não é aprovado nem endossado pela Wizards of the Coast. Magic: The Gathering © Wizards of the Coast LLC. Dados e imagens de cartas via <a href="https://scryfall.com" rel="noopener" target="_blank">Scryfall</a>. Valores de coleção são estimativas de referência.</p>
@endsection
