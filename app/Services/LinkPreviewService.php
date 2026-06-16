<?php

namespace App\Services;

use App\Exceptions\LinkPreviewException;
use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LinkPreviewService
{
    private const MAX_RESPONSE_BYTES = 2 * 1024 * 1024;

    public function __construct(private readonly LinkPreviewUrlGuard $urlGuard) {}

    /**
     * @return array<string, string>
     */
    public function preview(string $url): array
    {
        $currentUrl = $url;

        for ($redirects = 0; $redirects <= 1; $redirects++) {
            $resolved = $this->urlGuard->resolve($currentUrl);
            $response = $this->fetch($resolved);

            if ($this->isRedirect($response)) {
                if ($redirects === 1 || ! $response->header('Location')) {
                    throw new LinkPreviewException;
                }

                $currentUrl = (string) UriResolver::resolve(
                    Utils::uriFor($currentUrl),
                    Utils::uriFor($response->header('Location')),
                );

                continue;
            }

            if ($response->status() === 404) {
                throw new LinkPreviewException(status: 404);
            }

            if (! $response->successful()) {
                throw new LinkPreviewException;
            }

            $contentType = strtolower((string) $response->header('Content-Type'));

            if ($contentType !== ''
                && ! str_contains($contentType, 'text/html')
                && ! str_contains($contentType, 'application/xhtml+xml')) {
                throw new LinkPreviewException;
            }

            if (strlen($response->body()) > self::MAX_RESPONSE_BYTES) {
                throw new LinkPreviewException;
            }

            return $this->parse($currentUrl, $response->body());
        }

        throw new LinkPreviewException;
    }

    /**
     * @param  array{url: string, host: string, scheme: string, port: int, ip: string, pin_dns: bool}  $resolved
     */
    private function fetch(array $resolved): Response
    {
        if (! defined('CURLOPT_RESOLVE')) {
            throw new LinkPreviewException;
        }

        $curlOptions = [];

        if ($resolved['pin_dns']) {
            $ip = str_contains($resolved['ip'], ':') ? '['.$resolved['ip'].']' : $resolved['ip'];
            $curlOptions[CURLOPT_RESOLVE] = [
                "{$resolved['host']}:{$resolved['port']}:{$ip}",
            ];
        }

        try {
            return Http::accept('text/html,application/xhtml+xml')
                ->withUserAgent('NoDIS Link Preview Bot')
                ->withHeader('Accept-Encoding', 'identity')
                ->connectTimeout(3)
                ->timeout(5)
                ->withOptions([
                    'allow_redirects' => false,
                    'proxy' => null,
                    'curl' => $curlOptions,
                    'progress' => static function (
                        $downloadTotal,
                        $downloadedBytes,
                        $uploadTotal,
                        $uploadedBytes,
                    ): void {
                        if ($downloadTotal > self::MAX_RESPONSE_BYTES
                            || $downloadedBytes > self::MAX_RESPONSE_BYTES) {
                            throw new RuntimeException('Response too large.');
                        }
                    },
                ])
                ->get($resolved['url']);
        } catch (ConnectionException|RuntimeException $exception) {
            throw new LinkPreviewException(previous: $exception);
        }
    }

    /**
     * @return array<string, string>
     */
    private function parse(string $url, string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            if (! $document->loadHTML(
                '<?xml encoding="utf-8" ?>'.$html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            )) {
                throw new LinkPreviewException;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);
        $result = [
            'url' => $url,
            'domain' => (string) parse_url($url, PHP_URL_HOST),
        ];

        $title = $this->firstValue($xpath, [
            "//meta[translate(@property, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')='og:title']/@content",
            '//title',
        ]);
        $description = $this->firstValue($xpath, [
            "//meta[translate(@property, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')='og:description']/@content",
            "//meta[translate(@name, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')='description']/@content",
        ]);
        $image = $this->firstValue($xpath, [
            "//meta[translate(@property, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')='og:image']/@content",
        ]);

        if ($title !== null) {
            $result['title'] = $this->limit($title, 300);
        }

        if ($description !== null) {
            $result['description'] = $this->limit($description, 1000);
        }

        if ($image !== null) {
            $imageUrl = (string) UriResolver::resolve(Utils::uriFor($url), Utils::uriFor($image));
            $scheme = strtolower((string) parse_url($imageUrl, PHP_URL_SCHEME));

            if (in_array($scheme, ['http', 'https'], true)) {
                try {
                    $this->urlGuard->resolve($imageUrl);
                    $result['image'] = $imageUrl;
                } catch (LinkPreviewException) {
                    // Ignore unsafe or unresolvable preview images.
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $queries
     */
    private function firstValue(DOMXPath $xpath, array $queries): ?string
    {
        foreach ($queries as $query) {
            $nodes = $xpath->query($query);
            $value = $nodes?->item(0)?->nodeValue;

            if (is_string($value) && trim($value) !== '') {
                return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
            }
        }

        return null;
    }

    private function limit(string $value, int $length): string
    {
        return function_exists('mb_substr')
            ? mb_substr($value, 0, $length)
            : substr($value, 0, $length);
    }

    private function isRedirect(Response $response): bool
    {
        return in_array($response->status(), [301, 302, 303, 307, 308], true);
    }
}
