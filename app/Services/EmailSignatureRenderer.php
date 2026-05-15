<?php

namespace App\Services;

use App\Models\EmailSignatureTemplate;
use App\Models\User;

class EmailSignatureRenderer
{
    private const DEFAULT_GREETING = 'S poštovanjem,';

    private const FONT_STACK = 'Segoe UI, Arial, Noto Sans, DejaVu Sans, sans-serif';

    private const DEFAULT_ACCENT = '#7B3F9E';

    public function renderHtml(?User $user, ?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$user && !$template) {
            return '';
        }

        $accent = self::DEFAULT_ACCENT;
        $greeting = $this->resolveGreeting($user);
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

        if ($user) {
            $userBlock = $this->renderUserContactHtml($user, $accent);
            if ($userBlock !== '') {
                $html .= $userBlock;
            } elseif (trim((string) ($user->email_signature ?? '')) !== '') {
                $html .= '<div style="margin:0 0 10px 0;white-space:normal;">'
                    . nl2br(e(trim($user->email_signature)), false)
                    . '</div>';
            }
        }

        if ($body !== '') {
            $html .= '<div style="margin:0 0 10px 0;">' . $this->sanitizeBody($body) . '</div>';
        }

        if ($linkUrl !== '') {
            $safeUrl = e($linkUrl);
            $label = $linkText !== '' ? $linkText : 'Learn more:';
            if (!str_ends_with($label, ':')) {
                $label .= ':';
            }
            $html .= '<div style="margin:0 0 10px 0;">'
                . e($label) . ' '
                . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
                . 'style="color:' . e($accent) . ';text-decoration:underline;">' . $safeUrl . '</a>'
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

        if ($user) {
            $contact = $this->renderUserContactPlain($user);
            if ($contact !== '') {
                $sections[] = $contact;
            } elseif (trim((string) ($user->email_signature ?? '')) !== '') {
                $sections[] = trim($user->email_signature);
            }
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
                $label = $linkText !== '' ? $linkText : 'Learn more:';
                if (!str_ends_with($label, ':')) {
                    $label .= ':';
                }
                $sections[] = $label . ' ' . $linkUrl;
            }
        }

        if ($sections === []) {
            return '';
        }

        return "\n\n--\n" . implode("\n\n", $sections);
    }

    /**
     * HTML kontakt blok iz polja korisnika (ime, titula, telefon, email).
     */
    public function renderUserContactHtml(User $user, string $accent = self::DEFAULT_ACCENT): string
    {
        $name = trim((string) ($user->name ?? ''));
        $titula = trim((string) ($user->signature_titula ?? ''));
        $phone = trim((string) ($user->signature_phone ?? ''));
        $email = trim((string) ($user->email ?? ''));

        if ($name === '' && $titula === '' && $phone === '' && $email === '') {
            return '';
        }

        $cells = [];
        if ($name !== '') {
            $cells[] = '<td style="padding:4px 12px 4px 0;vertical-align:top;white-space:nowrap;">'
                . $this->formatNameHtml($name)
                . '</td>';
        }
        if ($titula !== '') {
            $cells[] = '<td style="padding:4px 12px 4px 0;vertical-align:top;">' . e($titula) . '</td>';
        }
        if ($phone !== '') {
            $cells[] = '<td style="padding:4px 12px 4px 0;vertical-align:top;white-space:nowrap;">'
                . $this->formatPhoneHtml($phone)
                . '</td>';
        }
        if ($email !== '') {
            $safeEmail = e($email);
            $cells[] = '<td style="padding:4px 0;vertical-align:top;">'
                . '<a href="mailto:' . $safeEmail . '" style="color:' . e($accent) . ';text-decoration:underline;">'
                . $safeEmail . '</a></td>';
        }

        if ($cells === []) {
            return '';
        }

        $row = '<tr>' . implode('', $cells) . '</tr>';

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" '
            . 'style="margin:0 0 10px 0;border-collapse:collapse;font-size:13px;line-height:1.45;color:#212529;">'
            . $row
            . '</table>';
    }

    private function renderUserContactPlain(User $user): string
    {
        $parts = array_filter([
            trim((string) ($user->name ?? '')),
            trim((string) ($user->signature_titula ?? '')),
            trim((string) ($user->signature_phone ?? '')),
            trim((string) ($user->email ?? '')),
        ], fn ($v) => $v !== '');

        return implode(' | ', $parts);
    }

    private function formatNameHtml(string $name): string
    {
        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts || count($parts) === 0) {
            return '<strong>' . e($name) . '</strong>';
        }

        $first = array_shift($parts);
        $rest = implode(' ', $parts);
        $html = '<span style="background-color:#fff3cd;padding:0 2px;"><strong>' . e($first) . '</strong></span>';
        if ($rest !== '') {
            $html .= ' <strong>' . e($rest) . '</strong>';
        }

        return $html;
    }

    private function formatPhoneHtml(string $phone): string
    {
        if (preg_match('~^(\+\(\d+\)\s*)(.+)$~u', $phone, $m)) {
            return e($m[1]) . '<strong>' . e(trim($m[2])) . '</strong>';
        }

        return '<strong>' . e($phone) . '</strong>';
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
