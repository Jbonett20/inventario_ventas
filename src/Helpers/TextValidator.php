<?php
namespace SIG\Helpers;

class TextValidator
{
    public static function repair(string $value): string
    {
        $replacements = [
            'Ã¡' => 'á', 'Ã©' => 'é', 'Ã­' => 'í', 'Ã³' => 'ó', 'Ãº' => 'ú',
            'Ã±' => 'ñ', 'Ã‘' => 'Ñ', 'ÃÁ' => 'Á', 'Ã‰' => 'É', 'Ã‘' => 'Ñ',
            'Ã“' => 'Ó', 'Ãš' => 'Ú', 'Ã¿' => 'ÿ',
            'â€”' => '—', 'â€“' => '–', 'â€¦' => '…',
            'Â¿' => '¿', 'Â¡' => '¡', 'Â' => '',
        ];

        $value = strtr($value, $replacements);
        if (preg_match('/(?:Ã.|Â.|â€)/u', $value) === 1) {
            $reencoded = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            if (is_string($reencoded) && mb_check_encoding($reencoded, 'UTF-8')) {
                $value = $reencoded;
            }
        }

        return $value;
    }

    public static function normalize(string $value, int $maxLength = 0): string
    {
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        $value = self::repair($value);

        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new \InvalidArgumentException('El texto no tiene una codificación UTF-8 válida');
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value) === 1) {
            throw new \InvalidArgumentException('El texto contiene caracteres de control no admitidos');
        }

        if (preg_match('/(?:Ã.|Â.|ðŸ.|â€|\\x{FFFD})/u', $value) === 1) {
            throw new \InvalidArgumentException('El texto contiene caracteres corruptos');
        }

        if ($maxLength > 0 && mb_strlen($value, 'UTF-8') > $maxLength) {
            throw new \InvalidArgumentException('El texto supera el límite máximo de ' . $maxLength . ' caracteres');
        }

        return $value;
    }

    public static function normalizeOptional(?string $value, int $maxLength = 0): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = self::normalize($value, $maxLength);
        return $value === '' ? null : $value;
    }
}
