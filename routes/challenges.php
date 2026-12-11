<?php
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\AchievementShareController;
use Illuminate\Support\Facades\Route;

Route::get('/s/achievement/{token}', [AchievementShareController::class, 'publicShow'])->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1')->name('achievements.public');
Route::middleware('auth')->group(function () {
    Route::get('/challenges', [ChallengeController::class, 'index'])->name('challenges.index');
    // Rivalidades e a antiga página do desafio só redirecionam (links de notificações antigas continuam funcionando):
    // rivalidades são uma seção de /challenges; o desafio vai para o cartão dele (em andamento) ou para o resumo da partida.
    Route::get('/challenges/rivalries', [ChallengeController::class, 'rivalries'])->name('challenges.rivalries');
    Route::get('/challenges/new', [ChallengeController::class, 'create'])->name('challenges.create');
    Route::post('/challenges', [ChallengeController::class, 'store'])->middleware('throttle:10,1')->name('challenges.store');
    Route::get('/challenges/{challenge}', [ChallengeController::class, 'show'])->name('challenges.show');
    foreach (['transition', 'report', 'review'] as $action) Route::post('/challenges/{challenge}/'.$action, [ChallengeController::class, $action])->middleware('throttle:30,1')->name('challenges.'.$action);
    // Mesa Commander casual (3 a 6 amigos, sem torneio): aparece em Desafios; encerrada, vira resumo em Minhas partidas.
    // Entra-se pelo link/QR da sala de espera (/mesa/{código}); quem criou começa a mesa.
    Route::get('/pods/new', [\App\Http\Controllers\CasualPodController::class, 'create'])->name('pods.create');
    Route::post('/pods', [\App\Http\Controllers\CasualPodController::class, 'store'])->middleware('throttle:10,1')->name('pods.store');
    Route::get('/pods/{pod}', [\App\Http\Controllers\CasualPodController::class, 'show'])->whereNumber('pod')->name('pods.show');
    Route::get('/pods/{pod}/qr.png', [\App\Http\Controllers\CasualPodController::class, 'qr'])->whereNumber('pod')->name('pods.qr');
    Route::get('/mesa/{code}', [\App\Http\Controllers\CasualPodController::class, 'join'])->where('code', '[A-Za-z0-9]{6,16}')->middleware('throttle:60,1')->name('pods.join');
    Route::post('/mesa/{code}', [\App\Http\Controllers\CasualPodController::class, 'joinStore'])->where('code', '[A-Za-z0-9]{6,16}')->middleware('throttle:20,1')->name('pods.join.store');
    foreach (['start', 'remove', 'report', 'cancel'] as $action) Route::post('/pods/{pod}/'.$action, [\App\Http\Controllers\CasualPodController::class, $action])->middleware('throttle:30,1')->name('pods.'.$action);
    Route::get('/achievements/{key}/share', [AchievementShareController::class, 'show'])->name('achievements.share');
    Route::post('/achievements/{key}/share', [AchievementShareController::class, 'store'])->middleware('throttle:10,1')->name('achievements.share.store');
    Route::delete('/achievements/{key}/share', [AchievementShareController::class, 'destroy'])->name('achievements.share.destroy');
});
