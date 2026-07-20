<?php

namespace App\Services\AI\Chat;

use App\Models\Project;

/**
 * Adresa / lokacija gradilišta iz projekta i tendera (MySQL).
 */
class ProjectSiteContextBuilder
{
    public function build(Project $project): string
    {
        $project->loadMissing('tender');

        $lines = [];
        if ($project->name) {
            $lines[] = 'Projekat: '.$project->name;
        }
        if ($project->zavodni_broj) {
            $lines[] = 'Zavodni broj: '.$project->zavodni_broj;
        }

        $adresa = trim((string) ($project->adresa ?? ''));
        $grad = trim((string) ($project->grad ?? ''));
        $drzava = trim((string) ($project->drzava ?? ''));

        if ($adresa === '' && $project->tender) {
            $adresa = trim((string) ($project->tender->adresa ?? ''));
        }
        if ($grad === '' && $project->tender) {
            $grad = trim((string) ($project->tender->grad ?? ''));
        }
        if ($drzava === '' && $project->tender) {
            $drzava = trim((string) ($project->tender->drzava ?? ''));
        }

        if ($adresa !== '') {
            $lines[] = 'Adresa gradilišta: '.$adresa;
        }
        if ($grad !== '') {
            $lines[] = 'Grad: '.$grad;
        }
        if ($drzava !== '') {
            $lines[] = 'Država: '.$drzava;
        }

        if ($lines === []) {
            return 'Lokacija gradilišta nije uneta u projektu ni tenderu.';
        }

        return implode("\n", $lines);
    }

    public function oneLine(Project $project): string
    {
        $project->loadMissing('tender');
        $adresa = trim((string) ($project->adresa ?? $project->tender?->adresa ?? ''));
        $grad = trim((string) ($project->grad ?? $project->tender?->grad ?? ''));
        $parts = array_filter([$adresa, $grad, trim((string) ($project->drzava ?? $project->tender?->drzava ?? ''))]);

        return $parts !== [] ? implode(', ', $parts) : 'lokacija nije poznata';
    }
}
