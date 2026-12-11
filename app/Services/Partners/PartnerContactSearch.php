<?php

namespace App\Services\Partners;

use App\Models\PoslovniPartner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PartnerContactSearch
{
    /**
     * Ista pretraga za slanje upita, komunikaciju i imenik.
     *
     * @return Collection<int, PoslovniPartner>
     */
    public function partners(string $term, int $limit = 12): Collection
    {
        $term = trim(str_replace(['%', '_'], '', $term));
        if ($term === '') {
            return collect();
        }

        return PoslovniPartner::query()
            ->searchTerm($term)
            ->with(['kontakti' => function ($query) {
                if (Schema::hasColumn('kontakt_osobas', 'inactive')) {
                    $query->where(function ($active) {
                        $active->where('inactive', false)->orWhereNull('inactive');
                    });
                }
                $query->orderBy('ime')->orderBy('prezime');
            }])
            ->orderBy('naziv')
            ->limit($limit)
            ->get();
    }

    /**
     * @return list<array{id: int, naziv: string, pib: string, email: string, mesto: string, drzava: string, kontakti: list<array{id: int, ime: string, email: string, telefon: string, pozicija: string, inactive: bool}>}>
     */
    public function firms(string $term, int $limit = 12): array
    {
        return $this->partners($term, $limit)
            ->map(function (PoslovniPartner $partner) {
                return [
                    'id' => (int) $partner->id,
                    'naziv' => (string) $partner->naziv,
                    'pib' => (string) ($partner->pib ?? ''),
                    'pib_oznaka' => PoslovniPartner::poreznaOznaka($partner->drzava),
                    'email' => (string) ($partner->email ?? ''),
                    'mesto' => (string) ($partner->mesto ?? ''),
                    'drzava' => (string) ($partner->drzava ?? ''),
                    'kontakti' => $partner->kontakti->map(fn ($kontakt) => [
                        'id' => (int) $kontakt->id,
                        'ime' => $kontakt->punoIme(),
                        'email' => (string) ($kontakt->email ?? ''),
                        'telefon' => (string) ($kontakt->telefon ?? ''),
                        'pozicija' => (string) ($kontakt->pozicija ?? ''),
                        'inactive' => false,
                    ])->values()->all(),
                ];
            })
            ->all();
    }

    /**
     * Oblik koji forma za slanje upita već očekuje: firma i ravna lista aktivnih emailova.
     *
     * @return list<array{id: int, naziv: string, email: string, mesto: string, drzava: ?string, pib: ?string, primarna_delatnost: ?string, tip: ?string, emails: list<string>}>
     */
    public function forMail(string $term, int $limit = 5): array
    {
        return $this->partners($term, $limit)
            ->map(function (PoslovniPartner $partner) {
                $emails = [];
                if (filled($partner->email)) {
                    $emails[] = (string) $partner->email;
                }
                foreach ($partner->kontakti as $kontakt) {
                    if (filled($kontakt->email)) {
                        $emails[] = (string) $kontakt->email;
                    }
                }

                return [
                    'id' => (int) $partner->id,
                    'naziv' => (string) $partner->naziv,
                    'email' => (string) ($partner->email ?? ''),
                    'mesto' => (string) ($partner->mesto ?? ''),
                    'drzava' => $partner->drzava,
                    'pib' => $partner->pib,
                    'pib_oznaka' => PoslovniPartner::poreznaOznaka($partner->drzava),
                    'primarna_delatnost' => $partner->primarna_delatnost,
                    'tip' => $partner->tip,
                    'emails' => array_values(array_unique(array_filter($emails))),
                ];
            })
            ->all();
    }
}
