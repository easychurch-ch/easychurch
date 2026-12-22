<?php

namespace App\Support;

use RuntimeException;

/**
 * Handschlag der DSM-Anmeldeseite (DSM 7): Noise_IK_25519_ChaChaPoly_BLAKE2b, Seite des Anmeldenden, leerer Prolog.
 *
 * Eine Anmeldung ohne ihn gibt nur eine eingeschränkte Sitzung: Lesen geht, Änderungen an Konten meldet DSM auch
 * für Administratoren als «keine Berechtigung» (Fehler 105). Danach braucht jede Anfrage den Kopf X-SYNO-HASH.
 *
 * Alles über die Erweiterung openssl (die easychurch ohnehin verlangt). Beschrieb: https://noiseprotocol.org/noise.html
 */
final class SynologyHandshake
{
    private const PROTOCOL = 'Noise_IK_25519_ChaChaPoly_BLAKE2b';

    private const BLOCK = 128;   // Blockgrösse von BLAKE2b für HMAC

    // Kopf eines rohen X25519-Schlüssels im Format PKCS#8 bzw. SPKI
    private const PRIVATE_DER = '302e020100300506032b656e04220420';

    private const PUBLIC_DER = '302a300506032b656e032100';

    private string $ck;

    private string $h;

    private ?string $k = null;

    private int $n = 0;

    private string $static;

    private string $ephemeral;

    private ?string $sendKey = null;

    private int $requests = 0;

    /** Erste Nachricht (geht mit der Anmeldung mit) */
    public readonly string $message;

    /**
     * @param  string  $responder  öffentlicher Schlüssel der Synology (32 Bytes)
     * @param  ?string  $static  fester Schlüssel, nur für Tests
     * @param  ?string  $ephemeral  fester Schlüssel, nur für Tests
     */
    public function __construct(string $responder, string $payload, ?string $static = null, ?string $ephemeral = null)
    {
        if (strlen($responder) !== 32) {
            throw new RuntimeException('Ungültiger Schlüssel der Synology.');
        }
        $this->static = $static ?? random_bytes(32);
        $this->ephemeral = $ephemeral ?? random_bytes(32);
        $this->ck = $this->h = str_pad(self::PROTOCOL, 64, "\0");
        $this->mixHash('');
        $this->mixHash($responder);

        // -> e, es, s, ss
        $e = self::publicKey($this->ephemeral);
        $this->mixHash($e);
        $this->mixKey(self::dh($this->ephemeral, $responder));
        $s = $this->encryptAndHash(self::publicKey($this->static));
        $this->mixKey(self::dh($this->static, $responder));
        $this->message = $e.$s.$this->encryptAndHash($payload);
    }

    /** Antwort der Synology lesen (<- e, ee, se); danach gibt requestHash() den Kopf für jede Anfrage. */
    public function finish(string $reply): void
    {
        if (strlen($reply) < 48) {
            throw new RuntimeException('Unvollständige Antwort der Synology.');
        }
        $re = substr($reply, 0, 32);
        $this->mixHash($re);
        $this->mixKey(self::dh($this->ephemeral, $re));
        $this->mixKey(self::dh($this->static, $re));
        $data = substr($reply, 32);
        $plain = openssl_decrypt(substr($data, 0, -16), 'chacha20-poly1305', $this->k, OPENSSL_RAW_DATA, self::nonce($this->n), substr($data, -16), $this->h);
        if ($plain === false) {
            throw new RuntimeException('Die Antwort der Synology ist nicht echt.');
        }
        $this->mixHash($data);
        $this->sendKey = substr(self::hkdf($this->ck, '')[0], 0, 32);
    }

    /** Kopf X-SYNO-HASH für die nächste Anfrage. Jede Nummer gilt nur einmal. */
    public function requestHash(): string
    {
        if ($this->sendKey === null) {
            throw new RuntimeException('Der Handschlag mit der Synology ist nicht abgeschlossen.');
        }
        $n = $this->requests++;

        return substr(self::encode($this->h), 0, 8).self::encode(self::encrypt($this->sendKey, $n, '', '')).'.'.self::encode((string) $n);
    }

    /** base64url ohne Füllzeichen, wie DSM Schlüssel und Nachrichten überträgt */
    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }

    private function mixHash(string $data): void
    {
        $this->h = self::hash($this->h.$data);
    }

    private function mixKey(string $input): void
    {
        [$this->ck, $k] = self::hkdf($this->ck, $input);
        $this->k = substr($k, 0, 32);
        $this->n = 0;
    }

    private function encryptAndHash(string $plain): string
    {
        $out = self::encrypt($this->k, $this->n++, $this->h, $plain);
        $this->mixHash($out);

        return $out;
    }

    private static function encrypt(string $key, int $n, string $ad, string $plain): string
    {
        $tag = '';
        $out = openssl_encrypt($plain, 'chacha20-poly1305', $key, OPENSSL_RAW_DATA, self::nonce($n), $tag, $ad, 16);
        if ($out === false) {
            throw new RuntimeException('Der Server unterstützt die Verschlüsselung der Synology nicht.');
        }

        return $out.$tag;
    }

    private static function nonce(int $n): string
    {
        return "\0\0\0\0".pack('P', $n);
    }

    private static function hash(string $data): string
    {
        $out = openssl_digest($data, 'blake2b512', true);
        if ($out === false) {
            throw new RuntimeException('Der Server unterstützt die Verschlüsselung der Synology nicht.');
        }

        return $out;
    }

    private static function hmac(string $key, string $data): string
    {
        $key = str_pad($key, self::BLOCK, "\0");   // Schlüssel sind hier immer 64 Bytes

        return self::hash(($key ^ str_repeat("\x5c", self::BLOCK)).self::hash(($key ^ str_repeat("\x36", self::BLOCK)).$data));
    }

    /** @return array{0: string, 1: string} */
    private static function hkdf(string $ck, string $input): array
    {
        $temp = self::hmac($ck, $input);
        $one = self::hmac($temp, "\x01");

        return [$one, self::hmac($temp, $one."\x02")];
    }

    private static function dh(string $private, string $public): string
    {
        $pub = openssl_pkey_get_public(self::pem('PUBLIC', self::PUBLIC_DER, $public));
        $shared = $pub ? openssl_pkey_derive($pub, self::privateKey($private)) : false;
        if ($shared === false || strlen($shared) !== 32) {
            throw new RuntimeException('Der Schlüsseltausch mit der Synology ist fehlgeschlagen.');
        }

        return $shared;
    }

    private static function publicKey(string $private): string
    {
        $pem = openssl_pkey_get_details(self::privateKey($private))['key'] ?? '';

        return substr((string) base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem)), -32);
    }

    private static function privateKey(string $raw): \OpenSSLAsymmetricKey
    {
        return openssl_pkey_get_private(self::pem('PRIVATE', self::PRIVATE_DER, $raw))
            ?: throw new RuntimeException('Der Server unterstützt die Verschlüsselung der Synology nicht.');
    }

    private static function pem(string $type, string $der, string $raw): string
    {
        return "-----BEGIN {$type} KEY-----\n".base64_encode(hex2bin($der).$raw)."\n-----END {$type} KEY-----\n";
    }
}
