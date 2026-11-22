<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Writes a small JSON blob (the server address) into an APK without breaking its signature.
 *
 * An APK signed with scheme v2/v3 carries an "APK Signing Block" just before the ZIP central directory:
 *
 *   uint64 blockSize | repeated { uint64 pairLength | uint32 id | value } | uint64 blockSize | "APK Sig Block 42"
 *
 * Android's signature digest covers the ZIP entries, the central directory and the end-of-central-directory
 * record, but not the signing block itself, and it ignores pairs whose id it does not know. So an extra pair
 * can be added for every download. Only the central-directory offset in the end record has to move.
 * The Flutter app reads the pair back (lib/core/apk_meta.dart).
 */
final class ApkInjector
{
    public const PAIR_ID = 0x1A2B3C4D;

    private const MAGIC = 'APK Sig Block 42';

    private const EOCD_SIGNATURE = "PK\x05\x06";

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function inject(string $apk, array $meta): string
    {
        [$eocd, $cdOffset] = self::locate($apk);
        [$blockStart, $pairs] = self::block($apk, $cdOffset);

        $kept = '';
        foreach (self::splitPairs($pairs) as [$id, $raw]) {
            if ($id !== self::PAIR_ID) {
                $kept .= $raw;
            }
        }

        $value = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $kept .= pack('P', 4 + strlen($value)).pack('V', self::PAIR_ID).$value;

        $size = strlen($kept) + 24;
        $newBlock = pack('P', $size).$kept.pack('P', $size).self::MAGIC;

        $newCdOffset = $blockStart + strlen($newBlock);
        $centralDirectoryAndEnd = substr($apk, $cdOffset);
        $eocdInTail = $eocd - $cdOffset;
        $centralDirectoryAndEnd = substr_replace($centralDirectoryAndEnd, pack('V', $newCdOffset), $eocdInTail + 16, 4);

        return substr($apk, 0, $blockStart).$newBlock.$centralDirectoryAndEnd;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function extract(string $apk): ?array
    {
        try {
            [, $cdOffset] = self::locate($apk);
            [, $pairs] = self::block($apk, $cdOffset);
        } catch (InvalidArgumentException) {
            return null;
        }
        foreach (self::splitPairs($pairs) as [$id, , $value]) {
            if ($id === self::PAIR_ID) {
                $decoded = json_decode($value, true);

                return is_array($decoded) ? $decoded : null;
            }
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int} position of the end-of-central-directory record and the central directory offset
     */
    private static function locate(string $apk): array
    {
        $length = strlen($apk);
        $min = max(0, $length - 65557);
        for ($pos = $length - 22; $pos >= $min; $pos--) {
            if (substr_compare($apk, self::EOCD_SIGNATURE, $pos, 4) !== 0) {
                continue;
            }
            $commentLength = unpack('v', substr($apk, $pos + 20, 2))[1];
            if ($pos + 22 + $commentLength === $length) {
                return [$pos, unpack('V', substr($apk, $pos + 16, 4))[1]];
            }
        }
        throw new InvalidArgumentException('Not a ZIP/APK file.');
    }

    /**
     * @return array{0: int, 1: string} start of the signing block and its raw pairs
     */
    private static function block(string $apk, int $cdOffset): array
    {
        if ($cdOffset < 32 || substr($apk, $cdOffset - 16, 16) !== self::MAGIC) {
            throw new InvalidArgumentException('This APK has no v2/v3 signing block (it must be signed).');
        }
        $size = unpack('P', substr($apk, $cdOffset - 24, 8))[1];
        $start = $cdOffset - $size - 8;
        if ($start < 0 || unpack('P', substr($apk, $start, 8))[1] !== $size) {
            throw new InvalidArgumentException('Corrupt APK signing block.');
        }

        return [$start, substr($apk, $start + 8, $size - 24)];
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: string}> [id, raw pair bytes, value]
     */
    private static function splitPairs(string $pairs): array
    {
        $out = [];
        $pos = 0;
        $end = strlen($pairs);
        while ($pos + 12 <= $end) {
            $length = unpack('P', substr($pairs, $pos, 8))[1];
            $id = unpack('V', substr($pairs, $pos + 8, 4))[1];
            if ($length < 4 || $pos + 8 + $length > $end) {
                throw new InvalidArgumentException('Corrupt signing block pair.');
            }
            $out[] = [$id, substr($pairs, $pos, 8 + $length), substr($pairs, $pos + 12, $length - 4)];
            $pos += 8 + $length;
        }

        return $out;
    }
}
