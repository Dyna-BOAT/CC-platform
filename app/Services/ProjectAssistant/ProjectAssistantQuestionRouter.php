<?php

namespace App\Services\ProjectAssistant;

class ProjectAssistantQuestionRouter
{
    /**
     * @return array{type: string, composite: bool}
     */
    public function classify(string $question): array
    {
        $q = mb_strtolower(trim($question));

        if (ProjectUgovaranjeAnswerBuilder::matchesNeUgovoreno($q)) {
            return ['type' => 'ne_ugovoreno', 'composite' => false];
        }

        if (preg_match('/\b(problem|problemi|rizik|zastoj|šta ne valja|sta ne valja|koordinacion|koordinacionog tela)\b/u', $q)
            || preg_match('/\b(koji su|kakvi su|koje su)\b.*\b(problem|rizik)\b/u', $q)) {
            return ['type' => 'problemi', 'composite' => false];
        }

        if (preg_match('/\b(kooperant|ponud|preporuč|preporuc|najpovoljnij|sa kim smo|koga smo|angažov|angazov|odobren)\w*/u', $q)
            && preg_match('/\b(beton|radovi|betonsk|fasad|instalac|zemlj|izvođenj|izvodjenj|ag\b|kategorij)\w*/u', $q)) {
            return ['type' => 'kooperant_ponude', 'composite' => false];
        }

        if (preg_match('/\b(briefing|pregled projekta|stanje projekta|kako stoji|sažetak|sazetak)\b/u', $q)) {
            return ['type' => 'briefing', 'composite' => false];
        }

        if (ProjectUgovaranjeAnswerBuilder::matches($q)) {
            return ['type' => 'ugovaranje', 'composite' => false];
        }

        if (preg_match('/\b(rok|rokovi|kasni|kašnjenj|ističe|istic|nedelj)\b/u', $q)) {
            return ['type' => 'rokovi', 'composite' => false];
        }

        if (preg_match('/\b(tim|matric|ko je na projektu|koordinator projekta)\b/u', $q)) {
            return ['type' => 'tim', 'composite' => false];
        }

        if (preg_match('/\b(finansij|rekapitulac|vrednost|valut|eur|rsd)\b/u', $q)) {
            return ['type' => 'finansije', 'composite' => false];
        }

        if (preg_match('/\b(rfi|rfc|ms\b|mts|trm|dopis|obaveštenj|komunikac|poslat)\b/u', $q)
            && ! preg_match('/\b(radovi|beton|dinamik|izvođenj)\b/u', $q)) {
            return ['type' => 'komunikacija', 'composite' => false];
        }

        if (preg_match('/\b(dokument|drive|folder|fajl|pdf|gde je|primopredaj)\b/u', $q)) {
            return ['type' => 'dokumentacija', 'composite' => false];
        }

        if (preg_match('/\b(promen\w*|izmen\w*|istorij\w*|verzij\w*|changelog)\b/u', $q)
            && preg_match('/\b(dinamik\w*|dinimik\w*)\b/u', $q)) {
            return ['type' => 'dinamika_promene', 'composite' => false];
        }

        if (preg_match('/\b(imamo li dinamiku)\b/u', $q)) {
            return ['type' => 'dinamika', 'composite' => false];
        }

        if (preg_match('/\b(dinamik\w*|dinimik\w*|verzija dinamike)\b/u', $q)) {
            return ['type' => 'dinamika', 'composite' => false];
        }

        if (preg_match('/\b(radovi|beton|izvođenj|temelj|ag radovi|kako idu)\b/u', $q)) {
            return ['type' => 'izvodjenje', 'composite' => true];
        }

        return ['type' => 'general', 'composite' => true];
    }
}
