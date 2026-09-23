<?php

namespace App\Http\Controllers;

use App\Models\ListaPonuda;
use App\Services\DirectorVoice\DirectorVoiceIntentRouter;
use App\Services\DirectorVoice\MaterijalPonudeListService;
use App\Services\DirectorVoice\PonudaPdfReader;
use App\Support\DirectorVoiceAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DirectorVoiceAssistantController extends Controller
{
    public function show(): View
    {
        $this->authorizeOpen();

        return view('asistent-direktora.index');
    }

    public function ask(
        Request $request,
        DirectorVoiceIntentRouter $router,
        MaterijalPonudeListService $list,
        PonudaPdfReader $reader,
    ): JsonResponse {
        $this->authorizeOpen();

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $intent = $router->classify($validated['message']);

        if ($intent['type'] === 'list_materijal') {
            return response()->json($this->listOffers($list, $request));
        }

        if ($intent['type'] === 'read_offer') {
            return response()->json($this->readOffer($list, $reader, $request, (int) $intent['index']));
        }

        return response()->json([
            'ok' => true,
            'intent' => 'help',
            'answer' => $this->helpText(),
            'speak' => 'Pritisnite Počni pa recite: daj mi sve obrađene ponude za materijale od najstarijeg datuma. Zatim: pročitaj prvu ponudu.',
            'items' => session(MaterijalPonudeListService::SESSION_KEY.'.items', []),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function listOffers(MaterijalPonudeListService $list, Request $request): array
    {
        $result = $list->listOldestFirst();
        $request->session()->put(MaterijalPonudeListService::SESSION_KEY, [
            'ids' => $list->ids($result['items']),
            'items' => $result['items'],
        ]);

        return [
            'ok' => true,
            'intent' => 'list_materijal',
            'answer' => $result['answer'],
            'speak' => $result['speak'],
            'items' => $result['items'],
            'ukupno' => $result['ukupno'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readOffer(
        MaterijalPonudeListService $list,
        PonudaPdfReader $reader,
        Request $request,
        int $index,
    ): array {
        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY);
        if (! is_array($session) || empty($session['ids'])) {
            $listed = $this->listOffers($list, $request);
            $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY);
            if (empty($session['ids'])) {
                return $listed;
            }
        }

        $ids = array_values($session['ids'] ?? []);
        $offset = max(1, $index) - 1;
        if (! isset($ids[$offset])) {
            $msg = 'Na listi nema ponude broj '.$index.'. Recite pročitaj prvu, ili ponovite listu.';

            return [
                'ok' => true,
                'intent' => 'read_offer',
                'answer' => $msg,
                'speak' => $msg,
                'items' => $session['items'] ?? [],
            ];
        }

        $ponuda = ListaPonuda::query()
            ->with(['documents', 'poslovniPartner:id,naziv'])
            ->find($ids[$offset]);

        if (! $ponuda) {
            return [
                'ok' => false,
                'intent' => 'read_offer',
                'answer' => 'Ponuda više nije u evidenciji.',
                'speak' => 'Ponuda više nije u evidenciji.',
                'items' => $session['items'] ?? [],
            ];
        }

        $read = $reader->read($ponuda);

        return [
            'ok' => $read['ok'],
            'intent' => 'read_offer',
            'answer' => $read['answer'],
            'speak' => $read['speak'],
            'filename' => $read['filename'],
            'source' => $read['source'] ?? null,
            'items' => $session['items'] ?? [],
        ];
    }

    private function helpText(): string
    {
        return "Primeri:\n"
            ."• daj mi sve obrađene ponude za materijale od najstarijeg datuma ka najnovijim\n"
            ."• pročitaj mi prvu ponudu";
    }

    private function authorizeOpen(): void
    {
        abort_unless(DirectorVoiceAssistantAccess::canOpen(auth()->user()), 403);
    }
}
