<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAllowedDomain extends Model
{
    protected $fillable = [
        'domain',
        'enabled',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    public static function normalizeDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
        $domain = explode('/', $domain)[0];
        $domain = explode(':', $domain)[0];

        return ltrim($domain, '.');
    }

    public static function hostIsAllowed(string $host): bool
    {
        $host = self::normalizeDomain($host);

        return self::query()
            ->where('enabled', true)
            ->get(['domain'])
            ->contains(fn (self $row) => self::hostMatches($host, self::normalizeDomain($row->domain)));
    }

    public static function hostMatches(string $host, string $allowed): bool
    {
        if ($host === '' || $allowed === '') {
            return false;
        }

        return $host === $allowed || str_ends_with($host, '.'.$allowed);
    }
}
