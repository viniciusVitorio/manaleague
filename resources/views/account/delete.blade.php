@extends('layouts.app')
@if(auth()->user()->email_verification_required && ! auth()->user()->hasVerifiedEmail())@section('verification-pending', '1')@endif
@section('content')
<a class="back-link" href="{{ route('profiles.edit') }}">← Editar perfil</a>
<header class="page-head">
    <div><h1>Excluir conta</h1><p>A exclusão é imediata e não pode ser desfeita.</p></div>
</header>

<div class="settings-main">
@if($blocking->isNotEmpty())
    <x-ui.card title="Antes, resolva seus eventos em andamento" icon="alert">
        <p class="muted">Encerre ou exclua {{ $blocking->count() === 1 ? 'este evento' : 'estes eventos' }} para não deixar os jogadores sem organizador.</p>
        @foreach($blocking as $tournament)
            <a class="ui-row" href="{{ route('tournaments.show', $tournament) }}">
                <span class="ui-row-main"><span class="ui-row-title">{{ $tournament->name }}</span><span class="ui-row-sub">{{ $tournament->kindLabel() }} · {{ $tournament->format }}</span></span>
                <x-ui.status :status="$tournament->status" />
                <x-icon name="chevron-right" />
            </a>
        @endforeach
    </x-ui.card>
@endif

<section class="card settings-card">
    <div class="settings-card-body account-delete">
        <h2>O que acontece</h2>
        <ul>
            <li><strong>Apagamos</strong> seu e-mail, senha, foto, decks, coleção, amizades, conquistas e avisos em clubes.</li>
            <li><strong>Suas partidas continuam</strong> no histórico dos adversários, com o nome "Jogador removido". As cópias das listas usadas em eventos ficam sem o seu nome.</li>
            <li><strong>Seus clubes</strong> passam para o organizador ou o membro mais antigo. Clube sem mais ninguém é excluído.</li>
            <li><strong>Desafios sem placar</strong> são cancelados, e você sai dos eventos que ainda não começaram. Os que você organiza sem um clube são excluídos.</li>
        </ul>
    </div>
    @if($blocking->isEmpty())
        <form method="POST" action="{{ route('account.destroy') }}" data-confirm="Excluir sua conta para sempre?">@csrf @method('DELETE')
            <div class="settings-card-body account-delete-password">
                <label>Digite sua senha para confirmar<input type="password" name="current_password" required autocomplete="current-password"></label>
            </div>
            <div class="settings-card-foot">
                <p class="muted small-note">Você receberá um e-mail confirmando a exclusão.</p>
                <button class="ui-btn ui-btn-outline settings-danger"><x-icon name="trash" />Excluir minha conta</button>
            </div>
        </form>
    @endif
</section>
</div>
@endsection
