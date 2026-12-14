<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Services\YearInReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Retrospectiva do ano: só o próprio jogador vê a sua. Para mostrar aos amigos, ele compartilha a imagem. */
class YearInReviewController extends Controller
{
    public function __construct(private readonly YearInReviewService $reviews) {}

    /** /me/year-in-review leva ao ano que o painel anuncia (ou ao ano atual, fora de dezembro e janeiro). */
    public function latest(): RedirectResponse
    {
        $year = $this->reviews->seasonYear() ?? CarbonImmutable::now(config('app.timezone'))->year;

        return redirect()->route('year-review.show', $year);
    }

    public function show(Request $request, int $year)
    {
        abort_unless($this->reviews->available($year), 404);
        $profile = $request->user()->ensurePlayerProfile();

        return response()->view('year-review.show', ['review' => $this->reviews->for($profile, $year), 'profile' => $profile])
            ->header('Cache-Control', 'private, no-store');
    }
}
