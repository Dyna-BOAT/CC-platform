<?php

namespace App\Services\DirectorVoice;

use App\Models\ListaPonuda;

class OfferFactsSpeech
{
    public function __construct(
        private readonly ?SerbianAmountSpeech $amounts = null,
    ) {}

    private function amounts(): SerbianAmountSpeech
    {
        return $this->amounts ?? new SerbianAmountSpeech;
    }

    /**
     * @return array{partner: string, price: ?string, purpose: string, category: string, products: list<string>}
     */
    public function facts(ListaPonuda $ponuda, ?string $pdfText = null): array
    {
        return [
            'partner' => $this->partner($ponuda),
            'price' => $this->price($ponuda),
            'purpose' => $this->purpose($ponuda),
            'category' => $this->category($ponuda),
            'products' => $this->products($ponuda, $pdfText),
        ];
    }

    /**
     * @return array{speak: string, answer: string}
     */
    public function summarize(ListaPonuda $ponuda, ?string $pdfText = null): array
    {
        $facts = $this->facts($ponuda, $pdfText);
        $partnerSpeak = $this->amounts()->companyName($facts['partner']);
        $priceSpeak = $this->priceSpoken($ponuda);
        $lines = [];
        $lines[] = 'Partner '.$partnerSpeak.'.';
        $lines[] = $priceSpeak !== null
            ? 'Cena '.$priceSpeak.'.'
            : 'Cena nije uneta na listi.';
        if ($facts['purpose'] !== '') {
            $lines[] = $facts['purpose'];
        }
        $lines[] = $facts['category'] !== ''
            ? 'Kategorija: '.$facts['category'].'.'
            : 'Kategorija nije navedena.';
        $lines[] = $facts['products'] !== []
            ? (count($facts['products']) === 1 ? 'Konkretan proizvod: ' : 'Proizvodi: ')
                .implode(', ', $facts['products']).'.'
            : 'Konkretan proizvod nije naveden.';

        $answerLines = [];
        $answerLines[] = 'Partner '.$facts['partner'].'.';
        $answerLines[] = $facts['price'] !== null
            ? 'Cena '.$facts['price'].'.'
            : 'Cena nije uneta na listi.';
        if ($facts['purpose'] !== '') {
            $answerLines[] = $facts['purpose'];
        }
        $answerLines[] = $facts['category'] !== ''
            ? 'Kategorija: '.$facts['category'].'.'
            : 'Kategorija nije navedena.';
        $answerLines[] = $facts['products'] !== []
            ? (count($facts['products']) === 1 ? 'Konkretan proizvod: ' : 'Proizvodi: ')
                .implode(', ', $facts['products']).'.'
            : 'Konkretan proizvod nije naveden.';

        return [
            'speak' => implode(' ', $lines),
            'answer' => implode("\n", $answerLines),
        ];
    }

    private function partner(ListaPonuda $ponuda): string
    {
        $name = '';
        if ($ponuda->relationLoaded('poslovniPartner')) {
            $name = (string) ($ponuda->poslovniPartner?->naziv ?: '');
        } elseif ($ponuda->poslovni_partner_id) {
            $name = (string) ($ponuda->poslovniPartner?->naziv ?: '');
        }
        if ($name === '') {
            $name = (string) ($ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: '');
        }

        return trim($name) !== '' ? trim($name) : 'nepoznat ponuđač';
    }

    private function price(ListaPonuda $ponuda): ?string
    {
        if ($ponuda->vrednost_radova === null || (float) $ponuda->vrednost_radova <= 0) {
            return null;
        }

        $formatted = number_format((float) $ponuda->vrednost_radova, 2, ',', '.');
        $valuta = strtoupper((string) ($ponuda->valuta_placanja ?: ''));
        if (in_array($valuta, ['EUR', '€', 'EVRO', 'EVRA'], true)) {
            return $formatted.' evra';
        }
        if (in_array($valuta, ['RSD', 'DIN', 'DINAR', 'DINARA'], true)) {
            return $formatted.' dinara';
        }

        return trim($formatted.' '.$valuta);
    }

    private function priceSpoken(ListaPonuda $ponuda): ?string
    {
        if ($ponuda->vrednost_radova === null || (float) $ponuda->vrednost_radova <= 0) {
            return null;
        }

        return $this->amounts()->money(
            (float) $ponuda->vrednost_radova,
            (string) ($ponuda->valuta_placanja ?: '')
        );
    }

    private function purpose(ListaPonuda $ponuda): string
    {
        $tip = mb_strtolower($ponuda->tipAngazovanjaLabel());
        $project = '';
        if ($ponuda->relationLoaded('project')) {
            $project = trim((string) ($ponuda->project?->name ?: ''));
        } elseif ($ponuda->project_id) {
            $project = trim((string) ($ponuda->project?->name ?: ''));
        }
        $parts = ['Ponuda je za '.$tip];
        if ($project !== '') {
            $parts[] = 'na projektu '.$project;
        }

        return implode(', ', $parts).'.';
    }

    private function category(ListaPonuda $ponuda): string
    {
        $names = [];
        $push = function (?string $name) use (&$names): void {
            $name = trim((string) $name);
            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        };

        $push($ponuda->grupa_radova);
        if ($ponuda->relationLoaded('grupaRadova')) {
            $push($ponuda->grupaRadova?->naziv);
        } elseif ($ponuda->grupa_radova_id) {
            $push($ponuda->grupaRadova?->naziv);
        }
        foreach ($ponuda->relationLoaded('grupeRadova') ? $ponuda->grupeRadova : [] as $grupa) {
            $push($grupa->naziv ?? null);
        }
        foreach ($ponuda->vrstaRadova ?? [] as $vrsta) {
            $push($vrsta->naziv ?? null);
        }
        foreach ($ponuda->pozicijaRadova ?? [] as $pozicija) {
            $push($pozicija->naziv ?? null);
        }

        return implode(', ', $names);
    }

    /**
     * @return list<string>
     */
    private function products(ListaPonuda $ponuda, ?string $pdfText): array
    {
        $names = [];
        foreach ($ponuda->materijali ?? [] as $materijal) {
            $name = trim((string) ($materijal->naziv ?? ''));
            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        if ($names !== []) {
            return $names;
        }

        $fromPdf = $this->productFromPdf((string) $pdfText);

        return $fromPdf !== null ? [$fromPdf] : [];
    }

    public function productFromPdf(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (preg_match('/\b(?:proizvod|artikal|stavka|materijal|opis)\s*[:\-]\s*([^\n.]{3,80})/iu', $text, $m)) {
            $name = trim($m[1], " \t\"'");

            return mb_strlen($name) >= 3 ? $name : null;
        }

        return null;
    }
}
