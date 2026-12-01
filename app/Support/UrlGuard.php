<?php

namespace App\Support;

/** SSRF protection for webhook URLs (checked on save AND right before every send). */
final class UrlGuard
{
    /** @return array{host:string,port:int,ip:string} */
    public function resolve(string $url): array
    {
        $parts = parse_url($url);
        if (! $parts || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeWebhookUrl('Invalid URL.');
        }

        $allowPrivate = (bool) config('coldchain.webhooks.allow_private');
        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, $allowPrivate ? ['http', 'https'] : ['https'], true)) {
            throw new UnsafeWebhookUrl('Scheme not allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeWebhookUrl('Credentials in URL not allowed.');
        }

        $host = trim($parts['host'], '[]');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($ips === []) {
            throw new UnsafeWebhookUrl('Host cannot be resolved.');
        }
        foreach ($ips as $ip) {
            if (! $allowPrivate && ! $this->isPublic($ip)) {
                throw new UnsafeWebhookUrl('Target address not allowed.');
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    private function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false; // loopback, 10/8, 172.16/12, 192.168/16, 169.254/16, 0/8 ...
        }
        $long = ip2long($ip);

        return ! ($long !== false && ($long & 0xFFC00000) === 0x64400000); // 100.64.0.0/10 (CGNAT)
    }
}
