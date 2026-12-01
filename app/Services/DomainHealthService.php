<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * "Is this company domain really ready?" — a live check of one host, run from the Domains page
 * ("Re-check"), because cPanel saying a certificate is installed is not the same as a browser
 * being able to use it.
 *
 * Three steps, each ok / fail with a short note:
 *   dns  — the name resolves to an address
 *   tls  — HTTPS on port 443 presents a certificate a browser would trust (not expired, not
 *          self-signed, right name); the expiry date is read either way
 *   http — the site answers over HTTPS without a server error
 *
 * Results are kept for a day so the page can show the last check without repeating it.
 */
class DomainHealthService
{
    private const CACHE_PREFIX = 'domains.health.';

    /** @return array{checked_at: int, steps: array<string, array{ok: bool, note: string}>, expires: ?int, ready: bool} */
    public function check(string $fqdn): array
    {
        $dns = $this->dns($fqdn);
        $tls = $dns['ok'] ? $this->tls($fqdn) : ['ok' => false, 'note' => 'Skipped: the name does not resolve yet.', 'expires' => null];
        $http = $tls['ok'] ? $this->http($fqdn) : ['ok' => false, 'note' => 'Skipped: no trusted certificate yet.'];

        $result = [
            'checked_at' => time(),
            'steps' => [
                'dns' => ['ok' => $dns['ok'], 'note' => $dns['note']],
                'tls' => ['ok' => $tls['ok'], 'note' => $tls['note']],
                'http' => ['ok' => $http['ok'], 'note' => $http['note']],
            ],
            'expires' => $tls['expires'],
            'ready' => $dns['ok'] && $tls['ok'] && $http['ok'],
        ];

        Cache::put(self::CACHE_PREFIX.$fqdn, $result, 86400);

        return $result;
    }

    /** The last stored check of a host, or null when it was never checked (or the result expired). */
    public function last(string $fqdn): ?array
    {
        $stored = Cache::get(self::CACHE_PREFIX.$fqdn);

        return is_array($stored) ? $stored : null;
    }

    /** @return array{ok: bool, note: string} */
    private function dns(string $fqdn): array
    {
        $ip = gethostbyname($fqdn);

        return $ip !== $fqdn && filter_var($ip, FILTER_VALIDATE_IP)
            ? ['ok' => true, 'note' => 'Resolves to '.$ip.'.']
            : ['ok' => false, 'note' => 'The name does not resolve. Add the DNS record (an A record for this name or for *.<base>).'];
    }

    /** @return array{ok: bool, note: string, expires: ?int} */
    private function tls(string $fqdn): array
    {
        [$cert, $error] = $this->handshake($fqdn, true);
        if ($cert !== null) {
            $info = openssl_x509_parse($cert);
            $expires = isset($info['validTo_time_t']) ? (int) $info['validTo_time_t'] : null;
            $days = $expires ? (int) floor(($expires - time()) / 86400) : null;

            return [
                'ok' => true,
                'note' => 'Trusted certificate'.($expires ? ', valid until '.date('Y-m-d', $expires).' ('.$days.' days left)' : '').'.',
                'expires' => $expires,
            ];
        }

        // Not trusted: read the certificate anyway, to say why and until when.
        [$cert] = $this->handshake($fqdn, false);
        $expires = null;
        $why = $error !== '' ? $error : 'The certificate was refused.';
        if ($cert !== null) {
            $info = openssl_x509_parse($cert) ?: [];
            $expires = isset($info['validTo_time_t']) ? (int) $info['validTo_time_t'] : null;
            if (($info['subject'] ?? null) === ($info['issuer'] ?? 0)) {
                $why = 'Self-signed certificate: the certificate has not been issued yet. Run AutoSSL or the SSL wizard in cPanel.';
            } elseif ($expires !== null && $expires < time()) {
                $why = 'The certificate expired on '.date('Y-m-d', $expires).'. Run AutoSSL in cPanel.';
            }
        } else {
            $why = 'Could not open HTTPS on port 443: '.$why;
        }

        return ['ok' => false, 'note' => $why, 'expires' => $expires];
    }

    /** @return array{ok: bool, note: string} */
    private function http(string $fqdn): array
    {
        try {
            $status = Http::timeout(8)->withoutRedirecting()->get('https://'.$fqdn.'/')->status();
        } catch (\Throwable $e) {
            return ['ok' => false, 'note' => 'The site did not answer over HTTPS.'];
        }

        return $status < 500
            ? ['ok' => true, 'note' => 'The site answers (HTTP '.$status.').']
            : ['ok' => false, 'note' => 'The site answers with a server error (HTTP '.$status.').'];
    }

    /** @return array{0: mixed, 1: string} certificate resource (or null) and the error text */
    private function handshake(string $fqdn, bool $verify): array
    {
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
            'SNI_enabled' => true,
            'peer_name' => $fqdn,
        ]]);

        $socket = @stream_socket_client('ssl://'.$fqdn.':443', $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return [null, trim((string) $errstr)];
        }

        $params = stream_context_get_params($socket);
        fclose($socket);

        return [$params['options']['ssl']['peer_certificate'] ?? null, ''];
    }
}
