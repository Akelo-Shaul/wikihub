<?php
// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Helpers;

class TotpHelper
{
    public static function generateSecret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret   = '';
        $bytes    = random_bytes(20);
        for ($i = 0; $i < 20; $i++) {
            $secret .= $alphabet[ord($bytes[$i]) & 0x1F];
        }
        return $secret;
    }

    public static function getQrUri(string $secret, string $email, string $issuer): string
    {
        $label = rawurlencode($issuer . ':' . $email);
        return "otpauth://totp/{$label}?secret={$secret}&issuer=" . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = str_pad(preg_replace('/\D/', '', $code), 6, '0', STR_PAD_LEFT);
        $time = (int) floor(time() / 30);
        for ($i = -$window; $i <= $window; $i++) {
            if (self::compute($secret, $time + $i) === $code) {
                return true;
            }
        }
        return false;
    }

    private static function compute(string $secret, int $counter): string
    {
        $key    = self::base32Decode($secret);
        $msg    = pack('J', $counter); // 64-bit big-endian unsigned
        $hash   = hash_hmac('sha1', $msg, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $code   = (
            ((ord($hash[$offset])     & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8)  |
             (ord($hash[$offset + 3]) & 0xFF)
        ) % 1_000_000;
        return str_pad((string) $code, 6, '0', STR_PAD_LEFT);
    }

    private static function base32Decode(string $input): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $input    = strtoupper(rtrim($input, '='));
        $output   = '';
        $v        = 0;
        $bits     = 0;
        for ($i = 0; $i < strlen($input); $i++) {
            $pos = strpos($alphabet, $input[$i]);
            if ($pos === false) {
                continue;
            }
            $v    = ($v << 5) | $pos;
            $bits += 5;
            if ($bits >= 8) {
                $bits   -= 8;
                $output .= chr(($v >> $bits) & 0xFF);
            }
        }
        return $output;
    }
}
