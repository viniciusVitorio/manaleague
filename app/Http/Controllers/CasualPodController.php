<?php

namespace App\Http\Controllers;

use App\Models\CasualPod;
use App\Models\PlayerProfile;
use App\Services\CasualPodService;
use App\Services\RegistrationQrService;
use Illuminate\Http\Request;

/**
 * Mesa Commander casual (sem torneio): criar a mesa, a sala de espera com link/QR, entrar pelo link, começar,
 * lançar as posições (valem na hora) e cancelar. Em jogo, ela aparece em Desafios.
 */
class CasualPodController extends Controller
{
    public function __construct(private readonly CasualPodService $service) {}

    public function create()
    {
        return view('pods.create', ['min' => CasualPod::MIN_PLAYERS, 'max' => CasualPod::MAX_PLAYERS]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['format' => ['required', 'string', 'max:60']]);
        $pod = $this->service->create($request->user(), $data['format']);

        return redirect()->route('pods.show', $pod);
    }

    /** Sala da mesa: link e QR para os outros entrarem, quem já sentou e, para quem criou, começar. */
    public function show(Request $request, CasualPod $pod)
    {
        $pod->load(['players', 'creator']);
        abort_unless($pod->involves($request->user()), 403);
        if (! $pod->isOpen()) {
            return redirect()->to($pod->url());
        }

        return response()->view('pods.show', [
            'pod' => $pod, 'me' => $pod->profileOf($request->user()), 'creator' => $pod->isCreator($request->user()),
            'min' => CasualPod::MIN_PLAYERS, 'max' => CasualPod::MAX_PLAYERS,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** QR do link de convite (só para quem está na mesa: o código é o segredo). */
    public function qr(Request $request, CasualPod $pod, RegistrationQrService $qr)
    {
        $pod->load('players');
        abort_unless($pod->involves($request->user()), 403);

        return response($qr->png($pod->inviteUrl()))->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    /** Quem abriu o link: vê a mesa e entra. Já sentado: vai direto para a sala. */
    public function join(Request $request, string $code)
    {
        $pod = CasualPod::with(['players', 'creator'])->where('code', $code)->firstOrFail();
        if ($pod->involves($request->user()) && $pod->isOpen()) {
            return redirect()->route('pods.show', $pod);
        }

        return response()->view('pods.join', ['pod' => $pod, 'max' => CasualPod::MAX_PLAYERS])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function joinStore(Request $request, string $code)
    {
        $pod = CasualPod::where('code', $code)->firstOrFail();
        $this->service->join($pod, $request->user());

        return redirect()->route('pods.show', $pod)->with('status', 'Você entrou na mesa.');
    }

    public function start(Request $request, CasualPod $pod)
    {
        $this->service->start($pod, $request->user());

        return redirect()->route('life.pod', $pod);
    }

    /** Sair da sala de espera, ou quem criou tirar alguém. */
    public function remove(Request $request, CasualPod $pod)
    {
        $data = $request->validate(['profile_id' => ['required', 'integer']]);
        $profile = PlayerProfile::findOrFail($data['profile_id']);
        $self = (int) $profile->account_user_id === (int) $request->user()->id;
        $this->service->remove($pod, $request->user(), $profile);

        return $self
            ? redirect()->route('challenges.index')->with('status', 'Você saiu da mesa.')
            : redirect()->route('pods.show', $pod)->with('status', $profile->displayName().' saiu da mesa.');
    }

    /** Posições: pelo formulário do cartão ou pelo contador de vida (JSON, igual à mesa do torneio). */
    public function report(Request $request, CasualPod $pod)
    {
        $data = $request->validate(['placements' => ['required', 'array', 'max:'.CasualPod::MAX_PLAYERS], 'placements.*' => ['required', 'integer', 'min:1', 'max:'.CasualPod::MAX_PLAYERS]]);
        $pod = $this->service->report($pod, $request->user(), $data['placements']);

        if ($request->expectsJson()) {
            return response()->json(['status' => $pod->status, 'url' => $pod->url()]);
        }

        return redirect()->back(fallback: $pod->url())->with('status', 'Resultado da mesa registrado.');
    }

    public function cancel(Request $request, CasualPod $pod)
    {
        $this->service->cancel($pod, $request->user());

        return redirect()->route('challenges.index')->with('status', 'Mesa cancelada.');
    }
}
