<?php

namespace App\Http\Controllers;

use App\Models\PlayerProfile;
use App\Services\BlockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BlockController extends Controller
{
    public function __construct(private readonly BlockService $blocks) {}

    public function store(Request $request, PlayerProfile $profile): RedirectResponse
    {
        $this->authorize('view', $profile);
        $this->blocks->block($request->user(), $profile);

        return back()->with('status', "Você bloqueou {$profile->nickname}. Para desfazer, abra Amigos.");
    }

    public function destroy(Request $request, PlayerProfile $profile): RedirectResponse
    {
        abort_unless($this->blocks->hasBlocked($request->user(), $profile), 404);
        $this->blocks->unblock($request->user(), $profile);

        return back()->with('status', "Você desbloqueou {$profile->nickname}.");
    }
}
