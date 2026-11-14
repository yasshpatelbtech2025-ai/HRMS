<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Authenticator-app codes (TOTP, RFC 6238: 6 digits, 30 seconds, SHA-1), as used by
 * Google / Microsoft Authenticator. Secrets are base32; a code is accepted for the
 * current 30 seconds and two steps either side (up to a minute of clock drift between
 * the server and the phone), and only once.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::ALPHABET[bindec(str_pad($chunk, 5, '0'))], str_split($bits, 5)));
    }

    /** The otpauth:// link an authenticator app reads from the QR code. */
    public static function url(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30]);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0f;
        $number = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Whether the code is right now (±60 seconds). With $user, a code once used is refused
     * (someone who saw it cannot sign in with it again).
     */
    public static function verify(string $secret, string $code, ?int $user = null, ?int $time = null): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }
        $now = intdiv($time ?? time(), 30);
        foreach ([0, -1, 1, -2, 2] as $drift) {
            if (hash_equals(self::code($secret, $now + $drift), $code)) {
                return $user === null || Cache::add("totp-used:{$user}:".($now + $drift), true, 120);
            }
        }

        return false;
    }

    /** @return list<string> one-time recovery codes, e.g. "K7QJ2-M9X4P" */
    public static function recoveryCodes(int $count = 8): array
    {
        return array_map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)), range(1, $count));
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret))) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($byte) => chr(bindec($byte)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }
}
