<?php

namespace App\Http\Controllers;

use App\Models\ClubPost;
use App\Models\ContentReport;
use App\Models\PlayerProfile;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function profile(Request $request, PlayerProfile $profile): View
    {
        $this->authorizeProfile($request, $profile);

        return view('reports.create', ['profile' => $profile, 'post' => null, 'action' => route('reports.profile.store', $profile), 'back' => route('profiles.show', $profile)]);
    }

    public function storeProfile(Request $request, PlayerProfile $profile): RedirectResponse
    {
        $this->authorizeProfile($request, $profile);
        $types = $profile->avatar_path ? [ContentReport::PROFILE, ContentReport::PHOTO] : [ContentReport::PROFILE];
        $data = $request->validate(['type' => ['required', Rule::in($types)]] + $this->rules());
        $this->reports->report($request->user(), $profile, $data['type'], $data['reason'], $data['details'] ?? null);

        return redirect()->route('profiles.show', $profile)->with('status', self::THANKS);
    }

    public function post(Request $request, ClubPost $post): View
    {
        $author = $this->authorizePost($request, $post);

        return view('reports.create', ['profile' => $author, 'post' => $post, 'action' => route('reports.post.store', $post), 'back' => route('clubs.show', $post->club_id)]);
    }

    public function storePost(Request $request, ClubPost $post): RedirectResponse
    {
        $author = $this->authorizePost($request, $post);
        $data = $request->validate($this->rules());
        $this->reports->report($request->user(), $author, ContentReport::CLUB_POST, $data['reason'], $data['details'] ?? null, $post);

        return redirect()->route('clubs.show', $post->club_id)->with('status', self::THANKS);
    }

    public function index(): Response
    {
        $this->authorize('review', ContentReport::class);
        $with = ['reporter.playerProfile', 'profile', 'post'];

        return response()->view('reports.index', [
            'open' => ContentReport::query()->with($with)->where('status', ContentReport::OPEN)->oldest()->limit(50)->get(),
            'reviewed' => ContentReport::query()->with($with)->where('status', '!=', ContentReport::OPEN)->latest('reviewed_at')->limit(20)->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, ContentReport $report): RedirectResponse
    {
        $this->authorize('review', ContentReport::class);
        $data = $request->validate(['status' => ['required', Rule::in([ContentReport::DISMISSED, ContentReport::ACTIONED])], 'remove' => ['sometimes', 'boolean']]);
        $this->reports->review($report, $request->user(), $data['status'], $data['status'] === ContentReport::ACTIONED && $request->boolean('remove'));

        return back()->with('status', $data['status'] === ContentReport::DISMISSED ? 'Denúncia arquivada.' : 'Denúncia resolvida.');
    }

    private const THANKS = 'Denúncia enviada. Obrigado por avisar: a moderação vai analisar.';

    private function rules(): array
    {
        return ['reason' => ['required', Rule::in(array_keys(ContentReport::REASONS))], 'details' => ['nullable', 'string', 'max:500']];
    }

    private function authorizeProfile(Request $request, PlayerProfile $profile): void
    {
        $this->authorize('view', $profile);
        abort_if($profile->account_user_id === null || $profile->account_user_id === $request->user()->id, 404);
    }

    private function authorizePost(Request $request, ClubPost $post): PlayerProfile
    {
        $this->authorize('view', $post->club);
        abort_if($post->user_id === $request->user()->id, 404);

        return $post->author->ensurePlayerProfile();
    }
}
