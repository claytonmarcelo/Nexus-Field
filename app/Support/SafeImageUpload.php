<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Validação estrita e sanitização de imagens enviadas por upload ou data URL.
 *
 * Defesas aplicadas (OWASP ASVS L3):
 * - Whitelist fechada de tipos raster (PNG, JPEG, WebP); SVG é explicitamente bloqueado (anti-Stored XSS).
 * - Detecção de MIME real por magic bytes via `finfo` (nunca confia em extensão ou header enviado).
 * - Checagem estrutural de dimensões via `getimagesizefromstring()` (bloqueia payloads falsificados).
 * - Re-encode limpo em memória via GD quando disponível (remove metadados EXIF/GPS e bytes polyglot).
 */
final class SafeImageUpload
{
    /** @var list<string> */
    public const ALLOWED_MIMES = [
        'image/png',
        'image/jpeg',
        'image/webp',
    ];

    private const MAX_DIMENSION_PX = 8000;

    /**
     * Converte um `UploadedFile` validado em data URL segura e re-encodada.
     * Retorna `null` se o arquivo for inválido, exceder o limite ou não for PNG/JPEG/WebP real.
     */
    public static function toSafeDataUrl(UploadedFile $file, int $maxBytes = 524288): ?string
    {
        if (! $file->isValid()) {
            return null;
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            return null;
        }

        $raw = @file_get_contents($realPath);
        if (! is_string($raw) || $raw === '' || strlen($raw) > $maxBytes) {
            return null;
        }

        $mime = self::detectAllowedMime($raw);
        if ($mime === null || ! self::hasValidDimensions($raw)) {
            return null;
        }

        $clean = self::reencodeCleanBytes($raw, $mime) ?? $raw;
        if (strlen($clean) > $maxBytes) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($clean);
    }

    /**
     * Valida uma data URL de imagem raster conferindo sintaxe estrita, decodificação
     * base64, magic bytes reais (`finfo`) e dimensões estruturais.
     */
    public static function validateDataUrl(string $dataUrl, int $maxDecodedBytes = 1048576): bool
    {
        if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,([A-Za-z0-9+/=]+)$#', trim($dataUrl), $matches) !== 1) {
            return false;
        }

        $raw = base64_decode($matches[2], true);
        if (! is_string($raw) || $raw === '' || strlen($raw) > $maxDecodedBytes) {
            return false;
        }

        $mime = self::detectAllowedMime($raw);
        if ($mime === null) {
            return false;
        }

        return self::hasValidDimensions($raw);
    }

    private static function detectAllowedMime(string $bytes): ?string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return null;
        }

        $mime = strtolower((string) finfo_buffer($finfo, $bytes));
        finfo_close($finfo);

        return in_array($mime, self::ALLOWED_MIMES, true) ? $mime : null;
    }

    private static function hasValidDimensions(string $bytes): bool
    {
        $info = @getimagesizefromstring($bytes);
        if (! is_array($info)) {
            return false;
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);

        return $width > 0
            && $height > 0
            && $width <= self::MAX_DIMENSION_PX
            && $height <= self::MAX_DIMENSION_PX;
    }

    private static function reencodeCleanBytes(string $bytes, string $mime): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        ob_start();
        $ok = match ($mime) {
            'image/png' => (static function ($img): bool {
                imagealphablending($img, false);
                imagesavealpha($img, true);

                return imagepng($img, null, 6);
            })($image),
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/webp' => function_exists('imagewebp') ? imagewebp($image, null, 85) : false,
            default => false,
        };
        $buffer = ob_get_clean();
        imagedestroy($image);

        if (! $ok || ! is_string($buffer) || $buffer === '') {
            return null;
        }

        return $buffer;
    }
}
