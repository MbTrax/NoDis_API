<?php

namespace App\Services;

use App\Exceptions\LinkPreviewException;

class LinkPreviewUrlGuard
{
    /**
     * @var array<string, int>
     */
    private const BLOCKED_NETWORKS = [
        '0.0.0.0' => 8,
        '10.0.0.0' => 8,
        '100.64.0.0' => 10,
        '127.0.0.0' => 8,
        '169.254.0.0' => 16,
        '172.16.0.0' => 12,
        '192.0.0.0' => 24,
        '192.0.2.0' => 24,
        '192.168.0.0' => 16,
        '198.18.0.0' => 15,
        '198.51.100.0' => 24,
        '203.0.113.0' => 24,
        '224.0.0.0' => 4,
        '240.0.0.0' => 4,
        '::' => 128,
        '::1' => 128,
        '::ffff:0:0' => 96,
        '64:ff9b:1::' => 48,
        '100::' => 64,
        '2001:db8::' => 32,
        'fc00::' => 7,
        'fe80::' => 10,
        'ff00::' => 8,
    ];

    public function __construct(private readonly DnsResolver $dnsResolver) {}

    /**
     * @return array{url: string, host: string, scheme: string, port: int, ip: string, pin_dns: bool}
     */
    public function resolve(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts)
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])) {
            throw new LinkPreviewException;
        }

        $scheme = strtolower($parts['scheme']);
        $host = trim(rtrim(strtolower($parts['host']), '.'), '[]');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw new LinkPreviewException;
        }

        if (! in_array($port, [80, 443], true)) {
            throw new LinkPreviewException;
        }

        $isIpAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $addresses = $isIpAddress
            ? [$host]
            : $this->dnsResolver->resolve($host);

        if ($addresses === []) {
            throw new LinkPreviewException;
        }

        foreach ($addresses as $address) {
            if (! $this->isPublicIp($address)) {
                throw new LinkPreviewException;
            }
        }

        return [
            'url' => $url,
            'host' => $host,
            'scheme' => $scheme,
            'port' => $port,
            'ip' => $addresses[0],
            'pin_dns' => ! $isIpAddress,
        ];
    }

    private function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        foreach (self::BLOCKED_NETWORKS as $network => $prefix) {
            if ($this->isInNetwork($ip, $network, $prefix)) {
                return false;
            }
        }

        return true;
    }

    private function isInNetwork(string $ip, string $network, int $prefix): bool
    {
        $ipBytes = inet_pton($ip);
        $networkBytes = inet_pton($network);

        if ($ipBytes === false
            || $networkBytes === false
            || strlen($ipBytes) !== strlen($networkBytes)) {
            return false;
        }

        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        if ($fullBytes > 0
            && substr($ipBytes, 0, $fullBytes) !== substr($networkBytes, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBytes[$fullBytes]) & $mask) === (ord($networkBytes[$fullBytes]) & $mask);
    }
}
