@extends('layouts.app')
{{-- Sala da mesa: atualiza sozinha quando alguém entra ou sai; quando quem criou começa, todo mundo vai para o contador. --}}
@section('live-scope', 'pod:'.$pod->id)
@push('head')<script defer src="{{ \App\Support\VersionedAsset::url('js/pod-lobby.js') }}"></script>@endpush
@section('content')
<a class="back-link" href="{{ route('challenges.index') }}">← Desafios</a>
<header class="page-head">
    <div><span class="eyebrow">Mesa casual · {{ $pod->format }}</span><h1>Mesa Commander</h1>
        @if($pod->status === 'lobby')
            <p>Aguardando jogadores: mostre o QR ou mande o link. Quem abrir entra na mesa.</p>
        @else
            <p>A mesa começou. Abra o contador de vida; no fim, qualquer um lança as posições.</p>
        @endif
    </div>
</header>

@if($pod->status === 'playing')
    <x-ui.card class="pod-started" data-pod-started data-href="{{ route('life.pod', $pod) }}">
        <p><strong>Mesa em jogo com {{ $pod->players->count() }} jogadores.</strong></p>
        <a class="ui-btn ui-btn-primary" href="{{ route('life.pod', $pod) }}"><x-icon name="heart" />Abrir contador de vida</a>
    </x-ui.card>
@else
    <div class="pod-lobby">
        <x-ui.card title="Convite" icon="link" class="pod-invite">
            <img class="pod-qr" src="{{ route('pods.qr', $pod) }}" alt="QR code para entrar na mesa" width="220" height="220">
            <label for="pod-invite-url" class="sr-only">Link da mesa</label>
            <div class="pod-invite-link">
                <input readonly id="pod-invite-url" value="{{ $pod->inviteUrl() }}">
                <button type="button" class="ui-btn ui-btn-outline" data-pod-copy="pod-invite-url"><x-icon name="link" />Copiar link</button>
                <button type="button" class="ui-btn ui-btn-outline" data-pod-share data-url="{{ $pod->inviteUrl() }}" data-title="Mesa {{ $pod->format }} no ManaLeague" hidden><x-icon name="arrow-right" />Compartilhar</button>
            </div>
            <p class="mm-help">Precisa ter conta no ManaLeague. Quem não tiver cria na hora e volta para a mesa.</p>
        </x-ui.card>

        <x-ui.card title="Na mesa" icon="users" :meta="$pod->players->count().' de '.$max">
            @include('pods.partials.seats', ['pod' => $pod, 'me' => $me, 'removable' => $creator, 'max' => $max])
            <div class="mm-actions pod-lobby-actions">
                @if($creator)
                    <form method="POST" action="{{ route('pods.start', $pod) }}">@csrf
                        <button class="ui-btn ui-btn-primary" @disabled($pod->players->count() < $min)><x-icon name="swords" />Começar mesa</button>
                    </form>
                    <form method="POST" action="{{ route('pods.cancel', $pod) }}">@csrf<button class="ui-btn ui-btn-ghost" data-confirm="Cancelar esta mesa? Nada fica registrado.">Cancelar mesa</button></form>
                @else
                    <form method="POST" action="{{ route('pods.remove', $pod) }}">@csrf<input type="hidden" name="profile_id" value="{{ $me->id }}"><button class="ui-btn ui-btn-ghost" data-confirm="Sair desta mesa?">Sair da mesa</button></form>
                @endif
            </div>
            @if($pod->players->count() < $min)
                <p class="mm-help">A mesa começa com pelo menos {{ $min }} jogadores. Para 1v1, use um desafio.</p>
            @elseif(! $creator)
                <p class="mm-help">{{ $pod->creator->displayName() }} começa a mesa quando todo mundo estiver sentado. Esta tela abre o contador sozinha.</p>
            @else
                <p class="mm-help">Todo mundo sentado? Começar fecha a mesa para novos jogadores e leva cada um para o contador de vida.</p>
            @endif
        </x-ui.card>
    </div>
@endif
@endsection
