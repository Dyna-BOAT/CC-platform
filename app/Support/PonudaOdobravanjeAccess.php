<?php

namespace App\Support;

use App\Models\CommunicationPlan;
use App\Models\PonudaDokument;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Ko sme da čekira „Odobrena”, anotira dokumente i menja statuse obrade ponuda.
 */
class PonudaOdobravanjeAccess
{
    /**
     * @return list<string>
     */
    public static function approverRoles(): array
    {
        return array_values(array_unique(array_merge(
            [
                'admin',
                'superadmin',
                'Direktor',
                'direktor',
                'Zamenik direktora',
                'Izvršni direktor',
                'Izvrsni direktor',
                'Finansijski direktor',
                'Operativni direktor',
                'Operativni',
                'Referent tehnicke pripreme',
                'Referent tehničke pripreme',
                'Rukovodilac službe tehnicke pripreme',
                'Rukovodilac službe tehničke pripreme',
            ],
            TechnicalDirectorRoles::NAMES,
        )));
    }

    /**
     * Samo uloge koje stvarno postoje u bazi (Spatie baca grešku za nepostojeće).
     *
     * @return list<string>
     */
    public static function existingApproverRoles(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $cache = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', self::approverRoles())
            ->pluck('name')
            ->map(fn ($n) => (string) $n)
            ->values()
            ->all();

        return $cache;
    }

    public static function isAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->getRoleNames()->contains(
            static fn ($name) => in_array(mb_strtolower(trim((string) $name)), ['admin', 'superadmin'], true)
        );
    }

    /**
     * Direktorske uloge (bez admina) — za vizuelni bedž odobrenja.
     *
     * @return list<string>
     */
    public static function directorRoles(): array
    {
        return array_values(array_unique(array_merge(
            [
                'Direktor',
                'direktor',
                'Zamenik direktora',
                'Izvršni direktor',
                'Izvrsni direktor',
                'Finansijski direktor',
                'Operativni direktor',
                'Operativni',
            ],
            TechnicalDirectorRoles::NAMES,
        )));
    }

    public static function isDirector(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $names = array_map(
            static fn (string $name) => mb_strtolower(trim($name)),
            self::directorRoles()
        );

        return $user->getRoleNames()->contains(
            static fn ($name) => in_array(mb_strtolower(trim((string) $name)), $names, true)
        );
    }

    public static function isDirectorOrAdminApprover(?User $user): bool
    {
        return self::isAdmin($user) || self::isDirector($user);
    }

    /**
     * Imena koja smeju da stoje kao „odobrio” na izlaznoj ponudi.
     *
     * @return list<string>
     */
    public static function extraApproverNames(): array
    {
        return [
            'Ivan Tanasković',
            'Jelica Rađen',
            'Zorica Brđanin Josić',
            'Nemanja Košević',
            'Marko Rodić',
        ];
    }

    public static function isNamedApprover(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $needle = self::nameTokens((string) $user->name);
        if ($needle === []) {
            return false;
        }

        foreach (self::extraApproverNames() as $name) {
            if (self::nameTokens($name) === $needle) {
                return true;
            }
        }

        return false;
    }

    public static function canApproveAny(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (self::isNamedApprover($user)) {
            return true;
        }

        if (self::isAdmin($user) || UserRoleAccess::canUseDocumentFaksimil($user)) {
            return true;
        }

        $roles = self::existingApproverRoles();
        if ($roles === []) {
            return false;
        }

        return $user->hasAnyRole($roles);
    }

    public static function canApproveDokument(?User $user, PonudaDokument $doc): bool
    {
        if (! $user) {
            return false;
        }

        if (self::canApproveAny($user)) {
            return true;
        }

        // Referent / korisnik koji je postavio dokument ili listu ponude
        if ((int) ($doc->user_id ?? 0) === (int) $user->id) {
            return true;
        }

        $listaUserId = (int) ($doc->ponuda?->user_id ?? 0);
        if ($listaUserId > 0 && $listaUserId === (int) $user->id) {
            return true;
        }

        return false;
    }

    /** Anotacija dokumenata ponude (PDF/Excel) i ishod saglasnost / revizija / odbijena. */
    public static function canAnnotateDokument(?User $user, ?PonudaDokument $doc = null): bool
    {
        if (! $user) {
            return false;
        }

        if (self::canChangeObradaStatus($user)) {
            return true;
        }

        if ($doc && self::canApproveDokument($user, $doc)) {
            return true;
        }

        $referent = array_map(
            static fn (string $name) => mb_strtolower(trim($name)),
            UpitPonudaAccess::REFERENT_ROLES
        );

        return $user->getRoleNames()->contains(
            static fn ($name) => in_array(mb_strtolower(trim((string) $name)), $referent, true)
        );
    }

    /**
     * Promena statusa obrade: odobrena, revidovanje, odustajanje.
     * Uključuje admina i direktorske uloge.
     */
    public static function canChangeObradaStatus(?User $user): bool
    {
        return self::canApproveAny($user);
    }

    /** Checkbox „Revidovanje” — isti krug kao anotacija (admin, direktori, referenti). */
    public static function canToggleRevidovanje(?User $user): bool
    {
        return self::canAnnotateDokument($user, null);
    }

    public const NAME_CHOICE_PREFIX = 'ime:';

    /**
     * Stavke popup-a „Odobrava”. Ime bez naloga i dalje stoji na listi.
     *
     * @return \Illuminate\Support\Collection<int, object{id: string, name: string}>
     */
    public static function selectableApproverChoices()
    {
        $users = self::namedApproverUsers();

        return collect(self::extraApproverNames())->map(function (string $name) use ($users) {
            $tokens = self::nameTokens($name);
            $user = $users->first(
                fn (User $candidate) => self::nameTokens((string) $candidate->name) === $tokens
            );

            return (object) [
                'id' => $user ? (string) $user->id : self::NAME_CHOICE_PREFIX.$name,
                'name' => $user ? (string) $user->name : $name,
            ];
        })->values();
    }

    /**
     * @return array{user_id: ?int, ime: ?string}|null
     */
    public static function resolveApproverChoice(mixed $raw): ?array
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '0') {
            return null;
        }

        if (str_starts_with($raw, self::NAME_CHOICE_PREFIX)) {
            $name = trim(substr($raw, strlen(self::NAME_CHOICE_PREFIX)));
            foreach (self::extraApproverNames() as $allowed) {
                if (self::nameTokens($name) === self::nameTokens($allowed)) {
                    return ['user_id' => null, 'ime' => $allowed];
                }
            }

            return null;
        }

        if (! ctype_digit($raw)) {
            return null;
        }

        $user = User::query()->find((int) $raw);
        if (! self::isSelectableApprover($user)) {
            return null;
        }

        return ['user_id' => (int) $user->id, 'ime' => null];
    }

    /**
     * Korisnici koji mogu biti izabrani u popup-u „Ko odobrava ponudu”.
     * Za izlaznu ponudu to su samo imena iz extraApproverNames().
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function selectableApprovers()
    {
        $order = [];
        foreach (self::extraApproverNames() as $index => $name) {
            $order[implode("\0", self::nameTokens($name))] = $index;
        }

        return self::namedApproverUsers()
            ->sortBy(function (User $user) use ($order) {
                $key = implode("\0", self::nameTokens((string) $user->name));

                return $order[$key] ?? 999;
            })
            ->values();
    }

    /**
     * Direktor, izvršni direktor i tehnički direktor — primaoci obaveštenja za anotiranje.
     *
     * @return list<string>
     */
    public static function anotacijaDirectorRoles(): array
    {
        return array_values(array_unique(array_merge(
            [
                'Direktor',
                'direktor',
                'Izvršni direktor',
                'Izvrsni direktor',
                'izvrsni direktor',
            ],
            TechnicalDirectorRoles::NAMES,
        )));
    }

    /**
     * Primaoci obaveštenja „Nova ponuda — Anotiraj dokument”:
     * direktori i koordinator projekta sa matrice komunikacije tog projekta.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function saglasnostNotifyUsers(PonudaDokument $document)
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', self::anotacijaDirectorRoles())
            ->pluck('name')
            ->map(fn ($name) => (string) $name)
            ->all();

        $directors = $roles === []
            ? collect()
            : User::query()->role($roles)->get(['id', 'name', 'email']);

        return $directors
            ->concat(self::matrixProjectCoordinators($document))
            ->unique('id')
            ->sortBy(fn (User $user) => mb_strtolower((string) $user->name))
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private static function matrixProjectCoordinators(PonudaDokument $document)
    {
        $project = IncomingPonudaDokumentNotify::resolveProject($document);
        $projectId = (int) ($project?->id ?? 0);
        $tenderId = (int) ($document->tender_id ?: $document->ponuda?->tender_id ?: 0);
        if ($projectId <= 0 && $tenderId <= 0) {
            return collect();
        }

        $rows = CommunicationPlan::query()
            ->with('user')
            ->where(function ($query) {
                $query->whereNull('inactive')->orWhere('inactive', 0)->orWhere('inactive', false);
            })
            ->where(function ($query) use ($projectId, $tenderId) {
                if ($projectId > 0) {
                    $query->where('project_id', $projectId);
                }
                if ($tenderId > 0) {
                    $projectId > 0
                        ? $query->orWhere('tender_id', $tenderId)
                        : $query->where('tender_id', $tenderId);
                }
            })
            ->get();

        $userIds = [];
        $emails = [];
        foreach ($rows as $row) {
            $label = mb_strtolower(trim((string) $row->position.' '.$row->contributor_role));
            $isCoordinator = str_contains($label, 'koordinator projekta')
                || ($row->user && $row->user->getRoleNames()->contains(
                    static fn ($name) => mb_strtolower(trim((string) $name)) === 'koordinator projekta'
                ));
            if (! $isCoordinator) {
                continue;
            }
            if ($row->user_id) {
                $userIds[] = (int) $row->user_id;
            }
            $email = mb_strtolower(trim((string) ($row->email ?: $row->user?->email)));
            if ($email !== '') {
                $emails[] = $email;
            }
        }

        if ($userIds === [] && $emails === []) {
            return collect();
        }

        return User::query()
            ->where(function ($query) use ($userIds, $emails) {
                if ($userIds !== []) {
                    $query->whereIn('id', $userIds);
                }
                if ($emails !== []) {
                    $userIds === []
                        ? $query->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(email)'), $emails)
                        : $query->orWhereIn(\Illuminate\Support\Facades\DB::raw('LOWER(email)'), $emails);
                }
            })
            ->get(['id', 'name', 'email'])
            ->unique('id')
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private static function namedApproverUsers()
    {
        $names = self::extraApproverNames();
        if ($names === []) {
            return collect();
        }

        return User::query()
            ->where(function ($query) use ($names) {
                foreach ($names as $name) {
                    $parts = preg_split('/\s+/u', trim($name)) ?: [];
                    $first = (string) ($parts[0] ?? '');
                    if ($first === '') {
                        continue;
                    }
                    $query->orWhere('name', 'like', '%'.$first.'%');
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->filter(fn (User $user) => self::isNamedApprover($user))
            ->values();
    }

    /**
     * @return list<string>
     */
    private static function nameTokens(string $name): array
    {
        $folded = self::foldPersonName($name);
        $parts = preg_split('/\s+/u', $folded) ?: [];
        $parts = array_values(array_filter($parts, static fn ($part) => $part !== ''));
        sort($parts);

        return $parts;
    }

    private static function foldPersonName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = str_replace(['-', '–', '—', ','], ' ', $name);
        $name = (string) (preg_replace('/\s+/u', ' ', $name) ?? '');

        return strtr($name, [
            'đ' => 'dj',
            'ž' => 'z',
            'č' => 'c',
            'ć' => 'c',
            'š' => 's',
        ]);
    }

    public static function isSelectableApprover(?User $user): bool
    {
        return self::isNamedApprover($user);
    }
}
