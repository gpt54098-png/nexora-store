<?php

namespace App\Support;

/**
 * Arabic text and unit helpers.
 *
 * Names are compared through normalize() so that «شيكولاتة», «شوكولاته» and
 * «شيكولاتة  » all match the same product on import.
 */
final class Arabic
{
    public static function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = trim($text);

        // Arabic-Indic and Persian digits → ASCII digits.
        $text = strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        // Harakat, tanween, shadda, sukun, superscript alef, tatweel.
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);

        // Letter variants.
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
        ]);

        // Keep letters, digits and spaces only.
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return mb_strtolower(trim($text));
    }

    /** Human quantity in the product's base unit. */
    public static function quantity(float $quantity, string $baseUnit): string
    {
        $quantity = round($quantity, 3);

        if ($baseUnit === 'gram') {
            if ($quantity >= 1000) {
                return self::number($quantity / 1000).' كجم';
            }

            return self::number($quantity).' جرام';
        }

        return self::number($quantity).' قطعة';
    }

    public static function number(float $value): string
    {
        $formatted = number_format($value, 3, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }

    public static function money(float $value): string
    {
        return number_format($value, 2, '.', ',').' ج.م';
    }
}
