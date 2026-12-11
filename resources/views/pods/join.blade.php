@extends('layouts.app')
@section('content')
<header class="page-head">
    <div><span class="eyebrow">Convite · mesa casual</span><h1>Mesa {{ $pod->format }}</h1>
        <p>{{ $pod->creator->displayName() }} chamou você para uma mesa Commander no ManaLeague.</p></div>
</header>
<x-ui.card title="Na mesa" icon="users" :meta="$pod->players->count().' de '.$max" class="pod-join">
    @include('pods.partials.seats', ['pod' => $pod, 'max' => $max])
    @if($pod->status === 'lobby' && $pod->players->count() < $max)
        <form method="POST" action="{{ route('pods.join.store', $pod->code) }}" class="mm-actions pod-lobby-actions">@csrf
            <button class="ui-btn ui-btn-primary"><x-icon name="user-plus" />Entrar na mesa</button>
        </form>
    @elseif($pod->status === 'lobby')
        <p class="mm-note">A mesa está cheia.</p>
    @else
        <p class="mm-note">Esta mesa já {{ $pod->status === 'playing' ? 'começou' : ($pod->status === 'cancelled' ? 'foi cancelada' : 'acabou') }}. Peça um link novo para quem está jogando.</p>
    @endif
</x-ui.card>
@endsection
