<?php

namespace App\Service\Mail\Mailbox;

/**
 * Parses PrivatBank SMS/email bodies such as:
 * "-90₴ Ресторани, кафе, бари. ..."
 * "+99 004.31₴ Поповнення. ..."
 * Description may include "Бал. 87 383.66₴".
 *
 * @phpstan-type ParsedAmount array{amount: string, description: string, sign: string, signed_amount: float, balance: ?string}
 */
final class PrivatBankSmsExpenseParser
{
    public  function parseBankTransaction(string $text): array
    {
        $result = [
            'sign' => '+',
            'amount' => 0.0,
            'credit_balance' => 0.0,
            'credit_limit' => 0.0,
        ];

        $text = trim($text);

        // Extract transaction amount and sign
        if (preg_match('/^([+-])?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*₴/u', $text, $matches)) {
            $result['sign'] = $matches[1] ?: '+';
            $result['amount'] = (float) str_replace(
                [',', ' '],
                ['.', ''],
                $matches[2]
            );

            $text = substr($text, strlen($matches[0]));
        }
        $result['signed_amount'] =(string)($result['sign'] === '-' ? -$result['amount'] : $result['amount']);
        $result['amount'] = (string)($result['amount']);
        // Extract balance
        if (preg_match('/Бал\.\s*([\d\s]+(?:[.,]\d{1,2})?)\s*₴/u', $text, $matches)) {
            $result['credit_balance'] = (float) str_replace(
                [',', ' '],
                ['.', ''],
                $matches[1]
            );
        }

        // Extract credit limit
        if (preg_match('/Кред\.\s*ліміт\s*([\d\s]+(?:[.,]\d{1,2})?)\s*₴/ui', $text, $matches)) {
            $result['credit_limit'] = (float) str_replace(
                [',', ' '],
                ['.', ''],
                $matches[1]
            );

        }
        $result['balance'] = (string)($result['credit_balance'] - $result['credit_limit']);

        // Remove balance and credit limit from description
        // Remove balance and credit limit from description
        $description = preg_replace('/Бал\..*$/imu', '', $text);
        $description = preg_replace('/Кред\.\s*ліміт.*$/imu', '', $description);

        // Replace line breaks with spaces
        $description = preg_replace('/\R+/u', ' ', $description);

        // Normalize spaces
        $description = preg_replace('/\s+/u', ' ', $description);
        $result['description'] = trim($description);

        return $result;
    }



    /**
     * @return array{amount: string, description: string, sign: string, signed_amount: float, balance: ?string}|null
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
            if ($line !== '' && preg_match('/^[+-]\s*\d/u', $line)) {
                $candidate = $line;
                break;
            }
            if ($line !== '' && preg_match('/^\d/u', $line) && $candidate === $text) {
                $candidate = $line;
            }
        }

        // Amount with optional/required sign, optional currency, then description.
        // Currency may be omitted for some income notifications: "+99 004.31 ..."
        if (!preg_match(
            '/^([+-])\s*(\d{1,3}(?:[\s\x{00A0}]\d{3})*|\d+)(?:[.,](\d{1,2}))?\s*(?:₴|грн\.?|UAH)?[\s,:]*(.+)$/ui',
            $candidate,
            $matches,
        )) {
            // Fallback: unsigned amount still requires an explicit currency marker.
            if (!preg_match(
                '/^()\s*(\d{1,3}(?:[\s\x{00A0}]\d{3})*|\d+)(?:[.,](\d{1,2}))?\s*(?:₴|грн\.?|UAH)[\s,:]*(.+)$/ui',
                $candidate,
                $matches,
            )) {
                return null;
            }
        }

        $rawSign = (string) ($matches[1] ?? '');
        $sign = $rawSign === '+' || $rawSign === '-' ? $rawSign : '';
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

        $balance = $this->parseBalance($description);
        $signed = $sign === '-' ? -$amountFloat : $amountFloat;

        return [
            'amount' => number_format($amountFloat, 2, '.', ''),
            'description' => mb_substr($description, 0, 2000),
            'sign' => $sign,
            'signed_amount' => $signed,
            'balance' => $balance,
        ];
    }

    /**
     * Extract "Бал. 87 383.66₴" from the operation description.
     */
    public function parseBalance(string $text): ?string
    {
        if (!preg_match(
            '/Бал\.?\s*(\d{1,3}(?:[\s\x{00A0}]\d{3})*|\d+)(?:[.,](\d{1,2}))?\s*(?:₴|грн\.?|UAH)?/ui',
            $text,
            $matches,
        )) {
            return null;
        }

        $intPart = preg_replace('/[\s\x{00A0}]/u', '', (string) ($matches[1] ?? '')) ?? '';
        $frac = (string) ($matches[2] ?? '');
        if ($intPart === '' || !ctype_digit($intPart)) {
            return null;
        }

        $value = (float) ($intPart.($frac !== '' ? '.'.$frac : ''));

        return number_format($value, 2, '.', '');
    }

    public function extractContent( ?string $bodyHtml): string
    {
        if ($bodyHtml !== null && trim($bodyHtml) !== '') {
            $fromHtml = html_entity_decode(strip_tags($bodyHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return $this->normalize($fromHtml);
        }
        return '';
    }

    public function normalize(?string $content): string
    {
        if ($content === null) {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $content);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/^\h*\R/mu', '', $text) ?? $text;
        $text = preg_replace('/Хочете отримувати.*$/us', '', $text) ?? $text;
        return trim($text);
    }
}
