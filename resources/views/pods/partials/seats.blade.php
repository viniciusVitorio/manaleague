{{-- Quem já sentou na mesa (sala de espera e página do link). $removable: mostra "Tirar" para quem criou. --}}
<ol class="pod-seats">
    @foreach($pod->players as $p)
        <li>
            <x-avatar :of="$p" class="ui-avatar" aria-hidden="true" />
            <span class="pod-seat-name">{{ isset($me) && $me && $p->id === $me->id ? 'Você' : $p->displayName() }}</span>
            @if($p->id === $pod->creator_id)<x-ui.badge tone="neutral">Criou a mesa</x-ui.badge>@endif
            @if(($removable ?? false) && $p->id !== $pod->creator_id)
                <form method="POST" action="{{ route('pods.remove', $pod) }}">@csrf<input type="hidden" name="profile_id" value="{{ $p->id }}"><button class="ui-btn ui-btn-ghost ui-btn-sm" data-confirm="Tirar {{ $p->displayName() }} da mesa?">Tirar</button></form>
            @endif
        </li>
    @endforeach
    @for($i = $pod->players->count(); $i < $max; $i++)
        <li class="is-empty"><span class="ui-avatar pod-seat-empty" aria-hidden="true"></span><span class="pod-seat-name">Lugar livre</span></li>
    @endfor
</ol>
