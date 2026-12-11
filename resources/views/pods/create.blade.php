@extends('layouts.app')
@section('content')
<a class="back-link" href="{{ route('challenges.index') }}">← Desafios</a>
<header class="page-head">
    <div><h1>Nova mesa Commander</h1><p>Você ganha um link e um QR code. Quem abrir entra na mesa (de {{ $min }} a {{ $max }} jogadores); quando todo mundo estiver sentado, você começa e cada um abre o contador de vida no celular. No fim, qualquer um lança as posições e o resultado vale na hora.</p></div>
</header>

<form method="POST" action="{{ route('pods.store') }}" class="challenge-form">@csrf
    <x-ui.card title="Mesa" icon="users">
        <div class="challenge-fields">
            <label>Formato
                <input name="format" maxlength="60" value="{{ old('format', 'Commander') }}" list="pod-formats" required>
                <datalist id="pod-formats">@foreach(['Commander', 'Brawl', 'Oathbreaker', 'Pauper Commander', 'Commander (cEDH)'] as $format)<option value="{{ $format }}">@endforeach</datalist>
            </label>
        </div>
        <p class="mm-help">Casual: não mexe no ELO nem nas estatísticas de eventos. Vida inicial 40 (Brawl: 30), com dano de comandante e imposto no contador.</p>
    </x-ui.card>

    <div class="challenge-form-actions">
        <a class="ui-btn ui-btn-ghost" href="{{ route('challenges.index') }}">Cancelar</a>
        <button class="ui-btn ui-btn-primary"><x-icon name="users" />Criar mesa e gerar link</button>
    </div>
</form>
@endsection
