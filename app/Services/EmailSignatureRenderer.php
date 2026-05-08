<?php

namespace App\Services;

use App\Models\EmailSignatureTemplate;
use App\Models\User;

/**
 * Generise kompletan blok potpisa koji se dodaje na kraj svakog mejla.
 *
 * Redosled (sa primera koji je dao korisnik):
 *   1. Pozdrav - "S postovanjem," (User::email_greeting; ako je prazno koristi se default)
 *   2. Logo / gornja slika (EmailSignatureTemplate::header_image)
 *   3. Licni potpis korisnika (User::email_signature) - ime, pozicija, kontakt
 *   4. Mesecni paragraf (EmailSignatureTemplate::body_html)
 *   5. "Learn more" link (EmailSignatureTemplate::learn_more_text + learn_more_url)
 *   6. Donja slika (EmailSignatureTemplate::footer_image)
 */
class EmailSignatureRenderer
{
    private const DEFAULT_GREETING = 'S poštovanjem,';

    private const FONT_STACK = 'Segoe UI, Arial, Noto Sans, DejaVu Sans, sans-serif';

    /**
     * HTML reprezentacija celog potpisnog bloka.
     */
    public function renderHtml(?User $user, ?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$user && !$template) {
            return '';
        }

        $greeting = $this->resolveGreeting($user);
        $userSignature = trim((string) ($user->email_signature ?? ''));
        $headerUrl = $template ? $template->headerImageUrl() : null;
        $footerUrl = $template ? $template->footerImageUrl() : null;
        $body = $template ? trim((string) $template->body_html) : '';
        $linkText = $template ? trim((string) $template->learn_more_text) : '';
        $linkUrl = $template ? trim((string) $template->learn_more_url) : '';

        $html = '<div style="margin-top:18px;padding-top:12px;border-top:1px solid #e9ecef;'
            . 'font-family:' . self::FONT_STACK . ';font-size:13px;line-height:1.5;color:#212529;">';

        if ($greeting !== '') {
            $html .= '<div style="margin:0 0 10px 0;">' . nl2br(e($greeting), false) . '</div>';
        }

        if ($headerUrl) {
            $safe = e($headerUrl);
            $html .= '<div style="margin:0 0 10px 0;">'
                . '<img src="' . $safe . '" alt="" style="max-width:520px;height:auto;display:block;border:0;outline:none;text-decoration:none;" />'
                . '</div>';
        }

        if ($userSignature !== '') {
            $html .= '<div style="margin:0 0 10px 0;white-space:normal;">'
                . nl2br(e($userSignature), false)
                . '</div>';
        }

        if ($body !== '') {
            $html .= '<div style="margin:0 0 10px 0;">' . $this->sanitizeBody($body) . '</div>';
        }

        if ($linkUrl !== '') {
            $safeUrl = e($linkUrl);
            $label = $linkText !== '' ? $linkText : 'Learn more';
            $html .= '<div style="margin:0 0 10px 0;">'
                . e($label) . ' '
                . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="color:#0d6efd;">' . $safeUrl . '</a>'
                . '</div>';
        }

        if ($footerUrl) {
            $safe = e($footerUrl);
            $html .= '<div style="margin:0;">'
                . '<img src="' . $safe . '" alt="" style="max-width:520px;height:auto;display:block;border:0;outline:none;text-decoration:none;" />'
                . '</div>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Plain-tekst reprezentacija (slike se izostavljaju).
     */
    public function renderPlain(?User $user, ?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$user && !$template) {
            return '';
        }

        $sections = [];

        $greeting = $this->resolveGreeting($user);
        if ($greeting !== '') {
            $sections[] = $greeting;
        }

        $userSignature = trim((string) ($user->email_signature ?? ''));
        if ($userSignature !== '') {
            $sections[] = $userSignature;
        }

        if ($template) {
            $body = trim((string) $template->body_html);
            if ($body !== '') {
                $plain = strip_tags(preg_replace('~<br\s*/?\s*>~i', "\n", $body) ?? $body);
                $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $sections[] = trim($plain);
            }

            $linkUrl = trim((string) $template->learn_more_url);
            if ($linkUrl !== '') {
                $linkText = trim((string) $template->learn_more_text);
                $label = $linkText !== '' ? $linkText : 'Learn more';
                $sections[] = $label . ' ' . $linkUrl;
            }
        }

        if (empty($sections)) {
            return '';
        }

        return "\n\n--\n" . implode("\n\n", $sections);
    }

    private function resolveGreeting(?User $user): string
    {
        $custom = $user ? trim((string) ($user->email_greeting ?? '')) : '';
        if ($custom !== '') {
            return $custom;
        }
        return self::DEFAULT_GREETING;
    }

    private function sanitizeBody(string $html): string
    {
        $allowed = '<p><br><strong><b><em><i><u><span><a><ul><ol><li>';
        return strip_tags($html, $allowed);
    }
}
