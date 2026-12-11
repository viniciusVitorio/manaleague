{{-- Mesa Commander casual em andamento (em Desafios e em Minhas partidas). Na sala de espera: quem já entrou e o atalho
     para a sala (link e QR). Em jogo: o contador de vida e o formulário de posições. O resultado lançado já vale
     (ninguém precisa confirmar) e a mesa vai para o histórico.
     O id (#mesa-12) abre a linha quando um link aponta para ela. --}}
@php($pod = $row['pod'])
@php($n = $pod->players->count())
@php($names = $pod->players->map(fn ($p) => $row['me'] && $p->id === $row['me']->id ? 'Você' : $p->displayName()))
<details class="mm-open @if($row['needs_me']) is-needs-me @endif" id="mesa-{{ $pod->id }}">
    <summary class="ui-row mm-row is-{{ $row['tone'] }}">
        <span class="mm-round" aria-hidden="true"><x-icon name="users" :size="15" /></span>
        <span class="ui-row-main">
            <span class="ui-row-title"><span class="mm-opp">{{ $names->implode(' · ') }}</span></span>
            <span class="ui-row-sub"><span class="mm-kind">Mesa Commander</span> · {{ $pod->format }} · {{ $n }} jogadores</span>
        </span>
        <x-ui.badge :tone="$row['tone']">{{ $row['label'] }}</x-ui.badge>
        <x-icon name="chevron-down" :size="16" class="mm-toggle" />
    </summary>

    <div class="mm-body">
@if($pod->status === 'lobby')
        <p class="mm-note">Aguardando jogadores: {{ $n }} de {{ \App\Models\CasualPod::MAX_PLAYERS }} na mesa.@if($row['is_creator']) Mostre o QR ou mande o link; com {{ \App\Models\CasualPod::MIN_PLAYERS }} ou mais, você começa.@endif</p>
        <div class="mm-actions">
            <a class="ui-btn ui-btn-primary" href="{{ route('pods.show', $pod) }}"><x-icon name="link" />{{ $row['is_creator'] ? 'Abrir sala (QR e link)' : 'Abrir sala da mesa' }}</a>
        </div>
@else
        <div class="mm-actions">
            <a class="ui-btn ui-btn-primary" href="{{ route('life.pod', $pod) }}"><x-icon name="heart" />Abrir contador de vida</a>
        </div>
        <form class="pod-report" method="POST" action="{{ route('pods.report', $pod) }}">@csrf
            <p class="mm-help">Jogou sem o contador? Lance a posição de cada um (1º = venceu a mesa). O resultado vale na hora, sem pedir confirmação; pelo contador, as posições já vêm prontas.</p>
            <div class="pod-report-grid">
                @foreach($pod->players as $p)
                    <label class="pod-report-seat">
                        <x-avatar :of="$p" class="ui-avatar" aria-hidden="true" />
                        <span>{{ $row['me'] && $p->id === $row['me']->id ? 'Você' : $p->displayName() }}</span>
                        <select name="placements[{{ $p->id }}]" required aria-label="Posição de {{ $p->displayName() }}">
                            <option value="">–</option>
                            @for($i = 1; $i <= $n; $i++)<option value="{{ $i }}">{{ $i }}º</option>@endfor
                        </select>
                    </label>
                @endforeach
            </div>
            <div class="mm-actions">
                <button class="ui-btn ui-btn-outline" data-confirm="Lançar este resultado? Ele vale na hora para a mesa toda."><x-icon name="circle-check" />Lançar resultado</button>
            </div>
        </form>
        @if($row['is_creator'])
            <form method="POST" action="{{ route('pods.cancel', $pod) }}">@csrf<button class="ui-btn ui-btn-ghost ui-btn-sm" data-confirm="Cancelar esta mesa? Nada fica registrado.">Cancelar mesa</button></form>
        @endif
@endif
    </div>
</details>
