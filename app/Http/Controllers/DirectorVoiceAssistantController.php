<?php

namespace App\Http\Controllers;

use App\Models\ListaPonuda;
use App\Services\DirectorVoice\DirectorVoiceFilterParser;
use App\Services\DirectorVoice\DirectorVoiceIntentRouter;
use App\Services\DirectorVoice\DirectorVoicePonudaDecisionService;
use App\Services\DirectorVoice\MaterijalPonudeListService;
use App\Services\DirectorVoice\DirectorVoiceTtsService;
use App\Services\DirectorVoice\OfferFactsSpeech;
use App\Services\DirectorVoice\PonudaPdfReader;
use App\Services\DirectorVoice\SerbianAmountSpeech;
use App\Services\Whisper\WhisperApiClient;
use App\Support\DirectorVoiceAssistantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DirectorVoiceAssistantController extends Controller
{
    public const WORKFLOW_KEY = 'director_voice_workflow';

    public function show(): View
    {
        $this->authorizeOpen();

        return view('asistent-direktora.index');
    }

    public function tts(Request $request, DirectorVoiceTtsService $tts)
    {
        $this->authorizeOpen();

        $validated = $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:800'],
        ]);

        try {
            $audio = $tts->synthesize($validated['text']);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response($audio['contents'], 200, [
            'Content-Type' => $audio['mime'],
            'Cache-Control' => 'no-store',
        ]);
    }

    public function transcribe(Request $request, WhisperApiClient $whisper): JsonResponse
    {
        $this->authorizeOpen();

        if (! $whisper->enabled()) {
            return response()->json([
                'ok' => false,
                'message' => 'Transkripcija nije uključena. Na iPhoneu ukucajte naredbu ili pokrenite Whisper.',
            ], 503);
        }

        $maxKb = max(1024, (int) config('whisper.max_upload_mb', 20) * 1024);
        $validated = $request->validate([
            'audio' => ['required', 'file', 'max:'.$maxKb],
        ]);

        $file = $validated['audio'];
        $ext = strtolower((string) $file->getClientOriginalExtension()) ?: 'm4a';
        if (! in_array($ext, ['m4a', 'mp4', 'aac', 'caf', 'wav', 'webm', 'ogg', 'mp3'], true)) {
            $ext = 'm4a';
        }
        $path = $file->getRealPath() ?: $file->getPathname();

        try {
            $text = $whisper->transcribeAndWait($path, 'naredba.'.$ext, 90);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'text' => $text,
        ]);
    }

    public function ask(
        Request $request,
        DirectorVoiceIntentRouter $router,
        MaterijalPonudeListService $list,
        PonudaPdfReader $reader,
        DirectorVoiceFilterParser $parser,
        DirectorVoicePonudaDecisionService $decisions,
    ): JsonResponse {
        $this->authorizeOpen();

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $intent = $router->classify($validated['message']);
        $workflow = $this->workflow($request);

        if ($intent['type'] === 'help' && ($workflow['step'] ?? '') === 'awaiting_comment') {
            $intent['type'] = 'offer_comment';
            $intent['comment'] = trim($validated['message']);
        }

        if ($intent['type'] === 'reset_filters') {
            $request->session()->forget(MaterijalPonudeListService::SESSION_KEY);
            $request->session()->forget(self::WORKFLOW_KEY);

            return response()->json([
                'ok' => true,
                'intent' => 'reset_filters',
                'answer' => 'Filteri su poništeni. Recite npr. vodi me kroz odobrenje ponuda.',
                'speak' => 'Filteri su poništeni. Recite novu naredbu.',
                'items' => [],
                'filters' => [],
                'filter_label' => 'bez filtera',
            ]);
        }

        if ($intent['type'] === 'start_approval') {
            return response()->json($this->searchOffers($list, $parser, $request, [
                'type' => 'search_offers',
                'filters' => [
                    'tip' => 'materijal',
                    'status' => 'neobradjene',
                    'sort' => 'asc',
                ],
                'refine' => false,
            ], true));
        }

        if ($intent['type'] === 'review_offers') {
            return response()->json($this->reviewOffers($list, $parser, $reader, $request, $intent));
        }

        if (in_array($intent['type'], ['search_offers', 'list_materijal'], true)) {
            return response()->json($this->searchOffers($list, $parser, $request, $intent, true));
        }

        if ($intent['type'] === 'ask_offer_price') {
            return response()->json($this->answerOfferPrice($request, $intent));
        }

        if ($intent['type'] === 'ask_offer_partner') {
            return response()->json($this->answerOfferPartner($request, $intent));
        }

        if ($intent['type'] === 'ask_offer_category') {
            return response()->json($this->answerOfferCategory($request, $intent));
        }

        if ($intent['type'] === 'read_offer') {
            return response()->json($this->readOffer(
                $list,
                $parser,
                $reader,
                $request,
                (int) ($intent['index'] ?: $this->currentIndex($request)),
                $intent['filters'] ?? [],
                ! empty($intent['refresh'])
            ));
        }

        if ($intent['type'] === 'next_offer') {
            return response()->json($this->moveOffer($list, $parser, $reader, $request, 1));
        }
        if ($intent['type'] === 'previous_offer') {
            return response()->json($this->moveOffer($list, $parser, $reader, $request, -1));
        }

        if ($intent['type'] === 'decide_offer') {
            return response()->json($this->decide($list, $parser, $reader, $request, $decisions, $intent));
        }

        if ($intent['type'] === 'offer_comment') {
            return response()->json($this->completePendingComment(
                $list,
                $parser,
                $reader,
                $request,
                $decisions,
                $intent['comment'] ?? $validated['message']
            ));
        }

        return response()->json([
            'ok' => true,
            'intent' => 'help',
            'answer' => $this->helpText(),
            'speak' => 'Mogu da iščitam ponude za projekat redom. Recite: pročitaj mi ponude za projekat, pa ime projekta. Posle svake vas pitam kako da je označim: odobri, odbij ili odustani.',
            'items' => session(MaterijalPonudeListService::SESSION_KEY.'.items', []),
            'filter_label' => session(MaterijalPonudeListService::SESSION_KEY.'.filter_label', 'bez filtera'),
        ]);
    }

    /**
     * @param  array{type: string, filters: array<string, mixed>, refine?: bool}  $intent
     * @return array<string, mixed>
     */
    private function searchOffers(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        Request $request,
        array $intent,
        bool $startWorkflow = false,
    ): array {
        $incoming = $intent['filters'] ?? [];
        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY, []);
        $filters = ! empty($intent['refine']) && is_array($session['filters'] ?? null)
            ? $parser->merge($session['filters'], $incoming)
            : $incoming;

        if (! $parser->hasAnyFilter($filters)) {
            $filters = [
                'tip' => 'materijal',
                'status' => 'pristigle',
                'sort' => 'asc',
            ];
        }

        $result = $list->search($filters);
        $request->session()->put(MaterijalPonudeListService::SESSION_KEY, [
            'ids' => $list->ids($result['items']),
            'items' => $result['items'],
            'filters' => $filters,
            'filter_label' => $result['filter_label'],
        ]);

        $guide = '';
        if ($startWorkflow && $result['items'] !== []) {
            $this->putWorkflow($request, ['index' => 1, 'step' => 'choose', 'pending_action' => null, 'mode' => 'list']);
            $guide = ' '.$this->decisionPrompt($result['items'][0], 1, count($result['items']));
        }

        return [
            'ok' => true,
            'intent' => 'search_offers',
            'answer' => $result['answer'].($guide !== '' ? "\n\n".$guide : ''),
            'speak' => $result['speak'].$guide,
            'items' => $result['items'],
            'ukupno' => $result['ukupno'],
            'filters' => $filters,
            'filter_label' => $result['filter_label'],
        ];
    }

    /**
     * @param  array{type: string, filters: array<string, mixed>, refine?: bool}  $intent
     * @return array<string, mixed>
     */
    private function reviewOffers(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        PonudaPdfReader $reader,
        Request $request,
        array $intent,
    ): array {
        $filters = $intent['filters'] ?? [];
        if (($filters['status'] ?? null) === null || $filters['status'] === '') {
            $filters['status'] = 'neobradjene';
        }
        if (($filters['sort'] ?? null) === null || $filters['sort'] === '') {
            $filters['sort'] = 'asc';
        }

        $listed = $this->searchOffers($list, $parser, $request, [
            'type' => 'search_offers',
            'filters' => $filters,
            'refine' => false,
        ], false);

        $items = $listed['items'] ?? [];
        if ($items === []) {
            $label = $listed['filter_label'] ?? 'izabrani filter';
            $msg = 'Nema neobrađenih ponuda'.($label !== 'bez filtera' ? ' za '.$label : '')
                .'. Sve već imaju status obrade, ili recite drugi filter.';

            return [
                'ok' => true,
                'intent' => 'review_offers',
                'answer' => $msg,
                'speak' => $msg,
                'items' => [],
                'ukupno' => 0,
                'filters' => $filters,
                'filter_label' => $listed['filter_label'] ?? null,
            ];
        }

        $this->putWorkflow($request, ['index' => 1, 'step' => 'choose', 'pending_action' => null, 'mode' => 'review']);
        $read = $this->readOffer($list, $parser, $reader, $request, 1, $filters, true);
        $intro = 'Našla sam '.count($items).' neobrađenih ponuda koje čekaju saglasnost'
            .($listed['filter_label'] ? ', '.$listed['filter_label'] : '')
            .'. Čitam samo te, redom. Posle svake vas pitam kako da je označim.';

        return array_merge($read, [
            'intent' => 'read_offer',
            'answer' => $intro."\n\n".($read['answer'] ?? ''),
            'speak' => $intro.' '.$read['speak'],
            'ukupno' => count($items),
            'filters' => $filters,
            'filter_label' => $listed['filter_label'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function readOffer(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        PonudaPdfReader $reader,
        Request $request,
        int $index,
        array $filters = [],
        bool $refreshList = false,
    ): array {
        if ($refreshList || ! is_array($request->session()->get(MaterijalPonudeListService::SESSION_KEY)) || empty($request->session()->get(MaterijalPonudeListService::SESSION_KEY.'.ids'))) {
            if (($filters['status'] ?? null) === null || $filters['status'] === '') {
                $filters['status'] = 'pristigle';
            }
            if (($filters['sort'] ?? null) === null || $filters['sort'] === '') {
                $filters['sort'] = 'asc';
            }
            $listed = $this->searchOffers($list, $parser, $request, [
                'type' => 'search_offers',
                'filters' => $filters !== [] ? $filters : [
                    'tip' => 'materijal',
                    'status' => 'pristigle',
                    'sort' => 'asc',
                ],
                'refine' => false,
            ], false);
            $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY);
            if (empty($session['ids'])) {
                $msg = 'Nisam našla pristiglu ponudu za taj upit. Recite otvori sve ponude, ili drugi filter.';

                return [
                    'ok' => true,
                    'intent' => 'read_offer',
                    'answer' => $msg,
                    'speak' => $msg,
                    'items' => [],
                    'filter_label' => $listed['filter_label'] ?? null,
                ];
            }
        }

        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY);

        $ids = array_values($session['ids'] ?? []);
        $offset = max(1, $index) - 1;
        if (! isset($ids[$offset])) {
            $msg = 'Na listi nema ponude broj '.$index.'. Recite pročitaj prvu, ili ponovite pretragu.';

            return [
                'ok' => true,
                'intent' => 'read_offer',
                'answer' => $msg,
                'speak' => $msg,
                'items' => $session['items'] ?? [],
                'filter_label' => $session['filter_label'] ?? null,
            ];
        }

        $this->putWorkflow($request, [
            'index' => $offset + 1,
            'step' => 'choose',
            'pending_action' => null,
            'mode' => 'review',
        ]);

        $ponuda = ListaPonuda::query()
            ->with([
                'documents',
                'poslovniPartner:id,naziv',
                'project:id,name',
                'grupaRadova:id,naziv',
                'grupeRadova:id,naziv',
                'vrstaRadova:id,naziv',
                'pozicijaRadova:id,naziv',
                'materijali:id,lista_ponuda_id,naziv',
            ])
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
        $guide = ' '.$this->afterReadPrompt($session['items'][$offset] ?? [], $offset + 1, count($ids));
        $intro = '';
        if (($session['filters']['sort'] ?? '') === 'desc' && $offset === 0) {
            $who = $session['items'][$offset]['partner'] ?? 'ponuđač';
            $intro = 'Našla sam poslednju pristiglu ponudu: '.$who.'. ';
        }

        return [
            'ok' => $read['ok'],
            'intent' => 'read_offer',
            'answer' => trim($intro)."\n\n".$read['answer']."\n\n".$guide,
            'speak' => trim($intro).' '.$read['speak'].$guide,
            'filename' => $read['filename'],
            'source' => $read['source'] ?? null,
            'items' => $session['items'] ?? [],
            'filter_label' => $session['filter_label'] ?? null,
        ];
    }

    /**
     * @param  array{index?: int|null}  $intent
     * @return array<string, mixed>
     */
    private function answerOfferPrice(Request $request, array $intent): array
    {
        $ctx = $this->resolveCurrentOfferContext($request, $intent, 'ask_offer_price');
        if (isset($ctx['error'])) {
            return $ctx['error'];
        }

        /** @var ListaPonuda $ponuda */
        $ponuda = $ctx['ponuda'];
        $items = $ctx['items'];
        $offset = $ctx['offset'];

        $speech = new SerbianAmountSpeech;
        $partner = $speech->companyName(
            (string) ($ponuda->poslovniPartner?->naziv
                ?: $ponuda->naziv_ponudjaca
                ?: $ponuda->poslovni_partner_name
                ?: ($items[$offset]['partner'] ?? 'ponuđač'))
        );
        $amount = $ponuda->vrednost_radova !== null ? (float) $ponuda->vrednost_radova : null;
        $valutaRaw = strtoupper(trim((string) ($ponuda->valuta_placanja ?: ($items[$offset]['valuta'] ?? ''))));
        $valutaLabel = $this->currencySpeakLabel($valutaRaw);
        $more = $this->moreQuestionsPrompt();

        if ($amount === null || $amount <= 0) {
            $msg = 'Za ponudu '.$partner.' cena nije uneta na listi.';
            if ($valutaLabel !== '') {
                $msg .= ' Valuta na listi je '.$valutaLabel.'.';
            } else {
                $msg .= ' Valuta takođe nije navedena.';
            }
            $msg .= ' '.$more;

            return $this->withList($request, [
                'ok' => true,
                'intent' => 'ask_offer_price',
                'answer' => $msg,
                'speak' => $msg,
                'price' => null,
                'currency' => $valutaRaw !== '' ? $valutaRaw : null,
            ]);
        }

        $spoken = $speech->money($amount, $valutaRaw !== '' ? $valutaRaw : 'RSD');
        $formatted = number_format($amount, 2, ',', '.');
        $answer = 'Cena ponude '.$partner.' je '.$formatted
            .($valutaRaw !== '' ? ' '.$valutaRaw : '')
            .'. '
            .'Za govor: '.$spoken.'. '
            .'Valuta: '.($valutaLabel !== '' ? $valutaLabel : 'nije navedena').'. '
            .$more;

        $speak = 'Cena ponude '.$partner.' je '.$spoken.'. '
            .'Valuta je '.($valutaLabel !== '' ? $valutaLabel : 'nije navedena').'. '
            .$more;

        return $this->withList($request, [
            'ok' => true,
            'intent' => 'ask_offer_price',
            'answer' => $answer,
            'speak' => $speak,
            'price' => $amount,
            'currency' => $valutaRaw !== '' ? $valutaRaw : null,
        ]);
    }

    /**
     * @param  array{index?: int|null}  $intent
     * @return array<string, mixed>
     */
    private function answerOfferPartner(Request $request, array $intent): array
    {
        $ctx = $this->resolveCurrentOfferContext($request, $intent, 'ask_offer_partner');
        if (isset($ctx['error'])) {
            return $ctx['error'];
        }

        /** @var ListaPonuda $ponuda */
        $ponuda = $ctx['ponuda'];
        $items = $ctx['items'];
        $offset = $ctx['offset'];

        $speech = new SerbianAmountSpeech;
        $raw = (string) ($ponuda->poslovniPartner?->naziv
            ?: $ponuda->naziv_ponudjaca
            ?: $ponuda->poslovni_partner_name
            ?: ($items[$offset]['partner'] ?? ''));
        $spoken = $speech->companyName($raw !== '' ? $raw : 'nepoznat ponuđač');
        $more = $this->moreQuestionsPrompt();

        if (trim($raw) === '' || mb_strtolower(trim($raw)) === 'nepoznat ponuđač') {
            $msg = 'Ponuđač nije naveden na listi. '.$more;

            return $this->withList($request, [
                'ok' => true,
                'intent' => 'ask_offer_partner',
                'answer' => $msg,
                'speak' => $msg,
                'partner' => null,
            ]);
        }

        $answer = 'Ponuđač je '.$raw.'. '.$more;
        $speak = 'Ponuđač je '.$spoken.'. '.$more;

        return $this->withList($request, [
            'ok' => true,
            'intent' => 'ask_offer_partner',
            'answer' => $answer,
            'speak' => $speak,
            'partner' => $raw,
        ]);
    }

    /**
     * @param  array{index?: int|null}  $intent
     * @return array<string, mixed>
     */
    private function answerOfferCategory(Request $request, array $intent): array
    {
        $ctx = $this->resolveCurrentOfferContext($request, $intent, 'ask_offer_category');
        if (isset($ctx['error'])) {
            return $ctx['error'];
        }

        /** @var ListaPonuda $ponuda */
        $ponuda = $ctx['ponuda'];
        $items = $ctx['items'];
        $offset = $ctx['offset'];

        $category = trim((string) ($items[$offset]['kategorija'] ?? ''));
        if ($category === '') {
            $facts = (new OfferFactsSpeech)->facts($ponuda);
            $category = trim((string) ($facts['category'] ?? ''));
        }

        $more = $this->moreQuestionsPrompt();
        if ($category === '') {
            $msg = 'Kategorija ponude nije navedena. '.$more;

            return $this->withList($request, [
                'ok' => true,
                'intent' => 'ask_offer_category',
                'answer' => $msg,
                'speak' => $msg,
                'category' => null,
            ]);
        }

        $msg = 'Kategorija ponude je '.$category.'. '.$more;

        return $this->withList($request, [
            'ok' => true,
            'intent' => 'ask_offer_category',
            'answer' => $msg,
            'speak' => $msg,
            'category' => $category,
        ]);
    }

    /**
     * @param  array{index?: int|null}  $intent
     * @return array{ponuda: ListaPonuda, items: array<int, array<string, mixed>>, offset: int}|array{error: array<string, mixed>}
     */
    private function resolveCurrentOfferContext(Request $request, array $intent, string $intentName): array
    {
        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY, []);
        $ids = array_values($session['ids'] ?? []);
        $items = $session['items'] ?? [];
        if ($ids === []) {
            return [
                'error' => [
                    'ok' => false,
                    'intent' => $intentName,
                    'answer' => 'Nema otvorene ponude. Prvo recite pročitaj ponudu ili izlistajte ponude.',
                    'speak' => 'Nema otvorene ponude. Prvo pročitajte ponudu.',
                    'items' => [],
                ],
            ];
        }

        $index = (int) ($intent['index'] ?: $this->currentIndex($request));
        $index = min(count($ids), max(1, $index));
        $offset = $index - 1;
        $ponuda = ListaPonuda::query()
            ->with(['poslovniPartner', 'vrstaRadova', 'pozicijaRadova', 'materijali'])
            ->find($ids[$offset] ?? null);
        if (! $ponuda) {
            return [
                'error' => [
                    'ok' => false,
                    'intent' => $intentName,
                    'answer' => 'Ponuda više nije u evidenciji.',
                    'speak' => 'Ponuda više nije u evidenciji.',
                    'items' => $items,
                ],
            ];
        }

        return [
            'ponuda' => $ponuda,
            'items' => $items,
            'offset' => $offset,
        ];
    }

    private function moreQuestionsPrompt(): string
    {
        return 'Imate li još pitanja? Možete pitati za cenu, kategoriju ili ko je ponuđač. Ili recite odobri, odbij ili odustani.';
    }

    private function currencySpeakLabel(string $code): string
    {
        $c = mb_strtoupper(trim($code));
        if (in_array($c, ['EUR', '€', 'EVRO', 'EVRA'], true)) {
            return 'evro';
        }
        if (in_array($c, ['RSD', 'DIN', 'DINAR', 'DINARA'], true)) {
            return 'dinar';
        }
        if (in_array($c, ['USD', '$'], true)) {
            return 'dolar';
        }

        return $c !== '' ? mb_strtolower($c) : '';
    }

    /**
     * @param  array{decision?: string|null, comment?: string|null, index?: int|null}  $intent
     * @return array<string, mixed>
     */
    private function decide(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        PonudaPdfReader $reader,
        Request $request,
        DirectorVoicePonudaDecisionService $decisions,
        array $intent,
    ): array {
        $action = (string) ($intent['decision'] ?? '');
        $comment = $intent['comment'] ?? null;
        $needsComment = in_array($action, ['reject', 'withdraw'], true);
        $index = $intent['index'] ?: $this->currentIndex($request);

        if ($needsComment && ! filled($comment)) {
            $this->putWorkflow($request, [
                'index' => $index,
                'step' => 'awaiting_comment',
                'pending_action' => $action,
            ]);
            $ask = $action === 'reject'
                ? 'Recite razlog odbijanja.'
                : 'Recite komentar za odustajanje.';

            return $this->withList($request, [
                'ok' => true,
                'intent' => 'awaiting_comment',
                'answer' => $ask,
                'speak' => $ask,
            ]);
        }

        return $this->applyDecision($list, $parser, $reader, $request, $decisions, $action, $comment, $index);
    }

    /**
     * @return array<string, mixed>
     */
    private function completePendingComment(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        PonudaPdfReader $reader,
        Request $request,
        DirectorVoicePonudaDecisionService $decisions,
        ?string $comment,
    ): array {
        $workflow = $this->workflow($request);
        $action = $workflow['pending_action'] ?? null;
        if (! $action) {
            return $this->withList($request, [
                'ok' => true,
                'intent' => 'help',
                'answer' => 'Nema odluke na čekanju. Recite odobri, odbij ili odustani.',
                'speak' => 'Nema odluke na čekanju. Recite odobri, odbij ili odustani.',
            ]);
        }

        return $this->applyDecision($list, $parser, $reader, $request, $decisions, $action, $comment, $this->currentIndex($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function applyDecision(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        PonudaPdfReader $reader,
        Request $request,
        DirectorVoicePonudaDecisionService $decisions,
        string $action,
        ?string $comment,
        int $index,
    ): array {
        $user = $request->user();
        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY, []);
        $ids = array_values($session['ids'] ?? []);
        $offset = max(1, $index) - 1;
        if (! $user || ! isset($ids[$offset])) {
            return $this->withList($request, [
                'ok' => false,
                'intent' => 'decide_offer',
                'answer' => 'Nema izabrane ponude. Prvo recite vodi me kroz odobrenje, ili izlistajte ponude.',
                'speak' => 'Nema izabrane ponude. Prvo izlistajte ponude.',
            ]);
        }

        $ponuda = ListaPonuda::query()->with('documents')->find($ids[$offset]);
        if (! $ponuda) {
            return $this->withList($request, [
                'ok' => false,
                'intent' => 'decide_offer',
                'answer' => 'Ponuda više nije u evidenciji.',
                'speak' => 'Ponuda više nije u evidenciji.',
            ]);
        }

        $result = $decisions->apply($user, $ponuda, $action, $comment);
        $nextIndex = $offset + 2;
        $hasNext = isset($ids[$offset + 1]);
        $review = ($this->workflow($request)['mode'] ?? '') === 'review';
        $this->putWorkflow($request, [
            'index' => $hasNext ? $nextIndex : $offset + 1,
            'step' => 'choose',
            'pending_action' => null,
        ]);

        if ($hasNext && $review && ($result['ok'] ?? false)) {
            $read = $this->readOffer($list, $parser, $reader, $request, $nextIndex);
            $bridge = $result['message'].' Prelazim na sledeću ponudu.';

            return array_merge($read, [
                'ok' => $read['ok'] ?? true,
                'intent' => 'read_offer',
                'answer' => $bridge."\n\n".($read['answer'] ?? ''),
                'speak' => $bridge.' '.$read['speak'],
            ]);
        }

        $follow = $hasNext
            ? ' '.$this->decisionPrompt($session['items'][$offset + 1] ?? [], $nextIndex, count($ids))
            : ' Završila sam iščitavanje. To je bila poslednja ponuda na listi.';

        return $this->withList($request, [
            'ok' => $result['ok'],
            'intent' => 'decide_offer',
            'answer' => $result['message'].$follow,
            'speak' => $result['message'].$follow,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function moveOffer(
        MaterijalPonudeListService $list,
        DirectorVoiceFilterParser $parser,
        PonudaPdfReader $reader,
        Request $request,
        int $delta,
    ): array {
        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY, []);
        $items = $session['items'] ?? [];
        if ($items === []) {
            return [
                'ok' => true,
                'intent' => 'help',
                'answer' => 'Nema liste. Recite: pročitaj mi ponude za projekat, pa ime projekta.',
                'speak' => 'Nema liste. Recite pročitaj mi ponude za projekat.',
                'items' => [],
            ];
        }

        $index = min(count($items), max(1, $this->currentIndex($request) + $delta));
        $this->putWorkflow($request, ['index' => $index, 'step' => 'choose', 'pending_action' => null]);

        if (($this->workflow($request)['mode'] ?? '') === 'review') {
            return $this->readOffer($list, $parser, $reader, $request, $index);
        }

        $prompt = $this->decisionPrompt($items[$index - 1], $index, count($items));

        return $this->withList($request, [
            'ok' => true,
            'intent' => 'next_offer',
            'answer' => $prompt,
            'speak' => $prompt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function decisionPrompt(array $item, int $index, int $total): string
    {
        $who = $item['partner'] ?? 'ponuđač';
        $datum = $item['datum'] ?? '';

        return 'Ponuda '.$index.' od '.$total.': '.$who
            .($datum ? ', '.$datum : '')
            .'. Recite odobri, odbij ili odustani. Možete odmah da kažete i komentar, npr. odbij komentar previsoka cena.';
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function afterReadPrompt(array $item, int $index, int $total): string
    {
        $who = $item['partner'] ?? 'ponuđač';

        return 'Završila sam iščitavanje ponude '.$index.' od '.$total.', '.$who
            .'. Imate li pitanja? Možete pitati koja je cena, koja je kategorija, ili ko je ponuđač.'
            .' Kako da označim navedenu ponudu? Recite odobri, odbij ili odustani. Ako odbijate ili odustajete, recite i komentar. Ili recite preskoči za sledeću.';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withList(Request $request, array $payload): array
    {
        $session = $request->session()->get(MaterijalPonudeListService::SESSION_KEY, []);
        $payload['items'] = $session['items'] ?? [];
        $payload['filter_label'] = $session['filter_label'] ?? null;

        return $payload;
    }

    /**
     * @return array{index: int, step: string, pending_action: string|null, mode: string}
     */
    private function workflow(Request $request): array
    {
        $stored = $request->session()->get(self::WORKFLOW_KEY, []);

        return [
            'index' => (int) ($stored['index'] ?? 1),
            'step' => (string) ($stored['step'] ?? 'choose'),
            'pending_action' => $stored['pending_action'] ?? null,
            'mode' => (string) ($stored['mode'] ?? 'list'),
        ];
    }

    /**
     * @param  array{index?: int, step?: string, pending_action?: string|null, mode?: string}  $data
     */
    private function putWorkflow(Request $request, array $data): void
    {
        $request->session()->put(self::WORKFLOW_KEY, array_merge($this->workflow($request), $data));
    }

    private function currentIndex(Request $request): int
    {
        return max(1, $this->workflow($request)['index']);
    }

    private function helpText(): string
    {
        return "Asistent vodi kroz odobrenje ponude. Recite naredbu, pa na kraju pošalji.\n"
            ."• pročitaj mi poslednju pristiglu ponudu za materijal\n"
            ."• otvori sve ponude (samo neobrađene)\n"
            ."• pročitaj mi ponude za projekat, pa ime projekta\n"
            ."• koja je cena ponude / da li je dinar ili evro\n"
            ."• koja je kategorija / ko je ponuđač\n"
            ."• stop (pauza čitanja) / nastavi\n"
            ."• odobri / odbij komentar previsoka cena / odustani\n"
            ."• preskoči / sledeća / prethodna\n"
            ."• poništi filtere";
    }

    private function authorizeOpen(): void
    {
        abort_unless(DirectorVoiceAssistantAccess::canOpen(auth()->user()), 403);
    }
}
