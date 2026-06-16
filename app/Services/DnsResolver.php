<?php

namespace App\Services;

class DnsResolver
{
    /**
     * @return array<int, string>
     */
    public function resolve(string $host): array
    {
        return array_values(array_unique($this->resolveHost($host, 0, [])));
    }

    /**
     * @param  array<int, string>  $visited
     * @return array<int, string>
     */
    private function resolveHost(string $host, int $depth, array $visited): array
    {
        if ($depth > 5 || in_array($host, $visited, true)) {
            return [];
        }

        $visited[] = $host;
        $records = @dns_get_record($host, DNS_A | DNS_AAAA | DNS_CNAME);

        $addresses = [];

        foreach ($records ?: [] as $record) {
            if (isset($record['ip'])) {
                $addresses[] = $record['ip'];
            }

            if (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }

            if (isset($record['target'])) {
                $target = rtrim(strtolower($record['target']), '.');
                $addresses = array_merge(
                    $addresses,
                    $this->resolveHost($target, $depth + 1, $visited),
                );
            }
        }

        if ($addresses === []) {
            $addresses = @gethostbynamel($host) ?: [];
        }

        return $addresses;
    }
}
