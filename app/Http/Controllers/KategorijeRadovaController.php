<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Services\Kategorije\KategorijaQuickCreateService;
use App\Support\UserRoleAccess;
use Illuminate\Http\Request;

class KategorijeRadovaController extends Controller
{
    public function searchGrupa(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = GrupaRadova::query()->orderBy('sifra');
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('naziv', 'like', "%{$q}%")
                    ->orWhere('sifra', 'like', "%{$q}%");
            });
        }

        return response()->json($query->get(['id', 'sifra', 'naziv']));
    }

    public function searchVrsteByGrupa($grupaId, Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = VrstaRadova::query()
            ->where('grupa_radova_id', $grupaId)
            ->orderBy('sifra');
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('naziv', 'like', "%{$q}%")
                    ->orWhere('sifra', 'like', "%{$q}%");
            });
        }

        return response()->json($query->get(['id', 'grupa_radova_id', 'sifra', 'naziv']));
    }

    public function searchPozicije($vrstaId, Request $request)
    {
        $pozicije = PozicijaRadova::where('vrsta_radova_id', $vrstaId)
            ->orderBy('sifra')
            ->get(['id', 'vrsta_radova_id', 'sifra', 'naziv', 'opis']);

        return response()->json($pozicije);
    }

    public function searchPodpozicije($pozicijaId, Request $request)
    {
        $podpozicije = PodpozicijaRadova::where('pozicija_radova_id', $pozicijaId)
            ->orderBy('sifra')
            ->orderBy('naziv')
            ->get(['id', 'pozicija_radova_id', 'sifra', 'naziv']);

        return response()->json($podpozicije);
    }

    /**
     * Jedinstvena pretraga po svim nivoima kategorija (grupa, vrsta, pozicija, podpozicija).
     */
    public function searchKategorije(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        $like = '%' . addcslashes($q, '%_\\') . '%';
        $matchText = static function ($query) use ($like) {
            $query->where(function ($w) use ($like) {
                $w->where('naziv', 'like', $like)
                    ->orWhere('sifra', 'like', $like);
            });
        };

        $formatLabel = static function (?string $sifra, ?string $naziv): string {
            $sifra = trim((string) $sifra);
            $naziv = trim((string) $naziv);

            return ($sifra !== '' ? $sifra . ' - ' : '') . $naziv;
        };

        $results = [];

        $grupe = GrupaRadova::query()
            ->where($matchText)
            ->orderBy('sifra')
            ->limit(8)
            ->get(['id', 'sifra', 'naziv']);

        foreach ($grupe as $grupa) {
            $results[] = [
                'type' => 'grupa',
                'label' => $formatLabel($grupa->sifra, $grupa->naziv),
                'sifra' => $grupa->sifra,
                'naziv' => $grupa->naziv,
                'grupa_radova_id' => $grupa->id,
                'vrsta_radova_id' => null,
                'pozicija_radova_id' => null,
                'podpozicija_radova_id' => null,
            ];
        }

        $vrste = VrstaRadova::query()
            ->with('grupa:id,sifra,naziv')
            ->where($matchText)
            ->orderBy('sifra')
            ->limit(10)
            ->get(['id', 'grupa_radova_id', 'sifra', 'naziv']);

        foreach ($vrste as $vrsta) {
            $grupaLabel = $vrsta->grupa
                ? $formatLabel($vrsta->grupa->sifra, $vrsta->grupa->naziv)
                : '';
            $vrstaLabel = $formatLabel($vrsta->sifra, $vrsta->naziv);
            $results[] = [
                'type' => 'vrsta',
                'label' => ($grupaLabel !== '' ? $grupaLabel . ' › ' : '') . $vrstaLabel,
                'sifra' => $vrsta->sifra,
                'naziv' => $vrsta->naziv,
                'grupa_radova_id' => $vrsta->grupa_radova_id,
                'vrsta_radova_id' => $vrsta->id,
                'pozicija_radova_id' => null,
                'podpozicija_radova_id' => null,
            ];
        }

        $pozicije = PozicijaRadova::query()
            ->with(['vrsta:id,grupa_radova_id,sifra,naziv', 'vrsta.grupa:id,sifra,naziv'])
            ->where($matchText)
            ->orderBy('sifra')
            ->limit(10)
            ->get(['id', 'vrsta_radova_id', 'sifra', 'naziv']);

        foreach ($pozicije as $pozicija) {
            $parts = [];
            if ($pozicija->vrsta?->grupa) {
                $parts[] = $formatLabel($pozicija->vrsta->grupa->sifra, $pozicija->vrsta->grupa->naziv);
            }
            if ($pozicija->vrsta) {
                $parts[] = $formatLabel($pozicija->vrsta->sifra, $pozicija->vrsta->naziv);
            }
            $parts[] = $formatLabel($pozicija->sifra, $pozicija->naziv);

            $results[] = [
                'type' => 'pozicija',
                'label' => implode(' › ', array_filter($parts)),
                'sifra' => $pozicija->sifra,
                'naziv' => $pozicija->naziv,
                'grupa_radova_id' => $pozicija->vrsta?->grupa_radova_id,
                'vrsta_radova_id' => $pozicija->vrsta_radova_id,
                'pozicija_radova_id' => $pozicija->id,
                'podpozicija_radova_id' => null,
            ];
        }

        $podpozicije = PodpozicijaRadova::query()
            ->with([
                'pozicija:id,vrsta_radova_id,sifra,naziv',
                'pozicija.vrsta:id,grupa_radova_id,sifra,naziv',
                'pozicija.vrsta.grupa:id,sifra,naziv',
            ])
            ->where($matchText)
            ->orderBy('sifra')
            ->limit(10)
            ->get(['id', 'pozicija_radova_id', 'sifra', 'naziv']);

        foreach ($podpozicije as $podpozicija) {
            $parts = [];
            $pozicija = $podpozicija->pozicija;
            $vrsta = $pozicija?->vrsta;
            $grupa = $vrsta?->grupa;

            if ($grupa) {
                $parts[] = $formatLabel($grupa->sifra, $grupa->naziv);
            }
            if ($vrsta) {
                $parts[] = $formatLabel($vrsta->sifra, $vrsta->naziv);
            }
            if ($pozicija) {
                $parts[] = $formatLabel($pozicija->sifra, $pozicija->naziv);
            }
            $parts[] = $formatLabel($podpozicija->sifra, $podpozicija->naziv);

            $results[] = [
                'type' => 'podpozicija',
                'label' => implode(' › ', array_filter($parts)),
                'sifra' => $podpozicija->sifra,
                'naziv' => $podpozicija->naziv,
                'grupa_radova_id' => $vrsta?->grupa_radova_id,
                'vrsta_radova_id' => $pozicija?->vrsta_radova_id,
                'pozicija_radova_id' => $podpozicija->pozicija_radova_id,
                'podpozicija_radova_id' => $podpozicija->id,
            ];
        }

        return response()->json(array_slice($results, 0, 30));
    }

    public function storeQuick(Request $request, KategorijaQuickCreateService $creator)
    {
        if (! $this->canQuickCreateKategorija()) {
            abort(403, 'Nemate dozvolu za kreiranje kategorija radova.');
        }

        $data = $request->validate([
            'nivo' => 'required|in:grupa,vrsta,pozicija,podpozicija',
            'naziv' => 'required|string|max:255',
            'sifra' => 'nullable|string|max:64',
            'grupa_radova_id' => 'nullable|integer|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|integer|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|integer|exists:pozicija_radovas,id',
            'jedinica_mere' => 'nullable|string|max:50',
        ]);

        try {
            $item = $creator->create($data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'item' => $item]);
    }

    private function canQuickCreateKategorija(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if (UserRoleAccess::canPreparePredmer($user)) {
            return true;
        }

        return $user->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Plan i analiza',
            'Plan i anlaiza',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
        ]);
    }
}
