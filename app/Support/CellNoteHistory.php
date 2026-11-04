<?php

namespace App\Support;

class CellNoteHistory
{
    public const LIMIT = 30;

    /**
     * @param  array<string, mixed>|null  $existing
     * @return array<string, mixed>|null
     */
    public static function apply(?array $existing, string $text, int $userId, string $name, string $at): ?array
    {
        $text = trim($text);
        $name = trim($name) !== '' ? trim($name) : 'Korisnik';
        $previous = is_array($existing) ? trim((string) ($existing['text'] ?? '')) : '';
        $history = self::normalize(is_array($existing) ? ($existing['history'] ?? null) : null);

        if ($text === '' && $previous === '' && $history === []) {
            return null;
        }

        if ($history === [] && is_array($existing) && $previous !== '' && $previous !== $text) {
            $history[] = self::snapshot(
                (int) ($existing['user_id'] ?? 0),
                trim((string) ($existing['name'] ?? '')),
                $previous,
                trim((string) ($existing['at'] ?? '')),
                false
            );
        }

        if (is_array($existing) && $previous === $text) {
            $existing['history'] = self::cap($history);

            return $existing;
        }

        $history[] = self::snapshot($userId, $name, $text, $at, $text === '');

        return [
            'user_id' => $userId,
            'name' => $name,
            'text' => $text,
            'at' => $at,
            'history' => self::cap($history),
        ];
    }

    /**
     * True when the stored note has a history array (past edits), ignoring display flags.
     *
     * @param  array<string, mixed>|null  $note
     */
    public static function hasStoredHistory(?array $note): bool
    {
        if (! is_array($note)) {
            return false;
        }

        return self::normalize($note['history'] ?? null) !== [];
    }

    /**
     * Najnovija izmena je prva.
     *
     * @param  array<string, mixed>|null  $note
     * @return list<array{name: string, at: string, text: string, cleared: bool}>
     */
    public static function entries(?array $note): array
    {
        if (! is_array($note)) {
            return [];
        }

        $history = self::normalize($note['history'] ?? null);
        if ($history === []) {
            $text = trim((string) ($note['text'] ?? ''));
            if ($text === '') {
                return [];
            }
            $history[] = self::snapshot(
                (int) ($note['user_id'] ?? 0),
                trim((string) ($note['name'] ?? '')),
                $text,
                trim((string) ($note['at'] ?? '')),
                false
            );
        }

        $rows = [];
        foreach (array_reverse($history) as $row) {
            $rows[] = [
                'name' => $row['name'],
                'at' => $row['at'],
                'text' => $row['text'],
                'cleared' => $row['cleared'],
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{name: string, at: string, text: string, cleared: bool}>
     */
    private static function normalize(mixed $history): array
    {
        if (! is_array($history)) {
            return [];
        }

        $out = [];
        foreach ($history as $row) {
            if (! is_array($row)) {
                continue;
            }
            $out[] = self::snapshot(
                (int) ($row['user_id'] ?? 0),
                trim((string) ($row['name'] ?? '')),
                trim((string) ($row['text'] ?? '')),
                trim((string) ($row['at'] ?? '')),
                (bool) ($row['cleared'] ?? false) || trim((string) ($row['text'] ?? '')) === ''
            );
        }

        return self::cap($out);
    }

    /**
     * @param  list<array{name: string, at: string, text: string, cleared: bool}>  $history
     * @return list<array{name: string, at: string, text: string, cleared: bool}>
     */
    private static function cap(array $history): array
    {
        if (count($history) <= self::LIMIT) {
            return array_values($history);
        }

        return array_values(array_slice($history, -self::LIMIT));
    }

    /**
     * @return array{name: string, at: string, text: string, cleared: bool, user_id: int}
     */
    private static function snapshot(int $userId, string $name, string $text, string $at, bool $cleared): array
    {
        return [
            'user_id' => $userId,
            'name' => $name !== '' ? $name : 'Korisnik',
            'text' => $text,
            'at' => $at,
            'cleared' => $cleared || $text === '',
        ];
    }
}
