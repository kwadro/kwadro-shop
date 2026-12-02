<?php

namespace App\Service\Mail\Mailbox;

/**
 * Parses PrivatBank SMS/email bodies such as:
 * "-90₴ Ресторани, кафе, бари. Maestro, Ivano-Frankiv 4*02 12:23 Бал. 87 293.66₴ ..."
 *
 * @phpstan-type ParsedExpense array{amount: string, description: string, signed_amount: float}
 */
final class PrivatBankSmsExpenseParser
{
    /**
     * @return array{amount: string, description: string, signed_amount: float}|null
     */
    public function parse(?string $content): ?array
    {
        $text = $this->normalize($content);
        if ($text === '') {
            return null;
        }

        // Prefer a whole line that starts with the amount (PrivatBank SMS / email bodies).
        $candidate = $text;
        foreach (preg_split("/\n+/u", $text) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && preg_match('/^[+-]?\s*\d/u', $line)) {
                $candidate = $line;
                break;
            }
        }

        // Amount with optional sign, then ₴ / грн / UAH.
        if (!preg_match(
            '/^([+-]?)\s*(\d{1,3}(?:[\s\x{00A0}]\d{3})*|\d+)(?:[.,](\d{1,2}))?\s*(?:₴|грн\.?|UAH)[\s,:]*(.*)$/ui',
            $candidate,
            $matches,
        )) {
            return null;
        }

        $sign = ($matches[1] ?? '') === '-' ? -1.0 : 1.0;
        $intPart = preg_replace('/[\s\x{00A0}]/u', '', (string) ($matches[2] ?? '')) ?? '';
        $frac = (string) ($matches[3] ?? '');
        if ($intPart === '' || !ctype_digit($intPart)) {
            return null;
        }

        $amountFloat = (float) ($intPart.($frac !== '' ? '.'.$frac : ''));
        if ($amountFloat <= 0) {
            return null;
        }

        $description = trim((string) ($matches[4] ?? ''));
        $description = preg_replace('/\s+/u', ' ', $description) ?? $description;
        $description = trim($description, " \t\n\r\0\x0B.,;");
        if ($description === '') {
            return null;
        }

        return [
            'amount' => number_format($amountFloat, 2, '.', ''),
            'description' => mb_substr($description, 0, 2000),
            'signed_amount' => $sign * $amountFloat,
        ];
    }

    public function extractContent(?string $bodyText, ?string $bodyHtml, ?string $bodyPreview, string $subject = ''): string
    {
        foreach ([$bodyText, $bodyPreview, $subject] as $candidate) {
            $normalized = $this->normalize($candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        if ($bodyHtml !== null && trim($bodyHtml) !== '') {
            $fromHtml = html_entity_decode(strip_tags($bodyHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return $this->normalize($fromHtml);
        }

        return '';
    }

    private function normalize(?string $content): string
    {
        if ($content === null) {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $content);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{2,}/u", "\n", $text) ?? $text;

        return trim($text);
    }
}
