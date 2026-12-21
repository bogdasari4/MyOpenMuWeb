<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\News;

use App\Core\Http\ExternalUrl;

final class NewsFetcher
{
    public const MAX_RESPONSE_BYTES = 2_097_152;
    public const MAX_REDIRECTS = 3;

    private readonly \Closure $resolver;
    private readonly ?\Closure $transport;

    public function __construct(?\Closure $resolver = null, ?\Closure $transport = null)
    {
        $this->resolver = $resolver ?? static function (string $host): array {
            $addresses = [];
            $records = function_exists('dns_get_record') ? @dns_get_record($host, DNS_A | DNS_AAAA) : false;
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (isset($record['ip']) && is_string($record['ip'])) {
                        $addresses[] = $record['ip'];
                    }
                    if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }

            if ($addresses === []) {
                $ipv4 = function_exists('gethostbynamel') ? @gethostbynamel($host) : false;
                if (is_array($ipv4)) {
                    $addresses = array_merge($addresses, $ipv4);
                }
            }

            return array_values(array_unique($addresses));
        };
        $this->transport = $transport;
    }

    /** @return array{body:string,contentType:string,finalUrl:string} */
    public function fetch(string $url, float $timeoutSeconds = 2.0): array
    {
        $timeoutSeconds = max(0.1, $timeoutSeconds);
        $deadline = microtime(true) + $timeoutSeconds;
        $current = $this->assertPublicUrl($url);

        for ($redirects = 0; ; $redirects++) {
            if ($redirects > self::MAX_REDIRECTS) {
                throw new \RuntimeException('redirect_limit');
            }

            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new \RuntimeException('timeout');
            }

            $response = $this->request($current, $remaining);
            if (in_array($response['status'], [301, 302, 303, 307, 308], true)) {
                $location = $response['location'];
                if ($location === null) {
                    throw new \RuntimeException('redirect_without_location');
                }
                $next = ExternalUrl::resolveHttp($current, $location);
                if ($next === null) {
                    throw new \RuntimeException('invalid_redirect');
                }
                $current = $this->assertPublicUrl($next);
                continue;
            }

            if ($response['status'] !== 200) {
                throw new \RuntimeException('http_status_' . $response['status']);
            }

            return [
                'body' => $response['body'],
                'contentType' => $response['contentType'],
                'finalUrl' => $current,
            ];
        }
    }

    public function assertPublicUrl(string $url): string
    {
        $url = ExternalUrl::publicHttp($url);
        if ($url === null) {
            throw new \RuntimeException('invalid_public_url');
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new \RuntimeException('invalid_public_url');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : ($this->resolver)($host);

        if (!is_array($addresses) || $addresses === []) {
            throw new \RuntimeException('dns_failed');
        }

        $hasAddress = false;
        foreach (array_values(array_unique($addresses)) as $address) {
            if (!is_string($address) || filter_var($address, FILTER_VALIDATE_IP) === false) {
                continue;
            }
            $hasAddress = true;
            if (!ExternalUrl::isPublicIp($address)) {
                throw new \RuntimeException('private_address');
            }
        }

        if (!$hasAddress) {
            throw new \RuntimeException('dns_failed');
        }

        return $url;
    }

    /** @return array{status:int,body:string,contentType:string,location:?string} */
    private function request(string $url, float $timeoutSeconds): array
    {
        if ($this->transport !== null) {
            $response = ($this->transport)($url, $timeoutSeconds);
            if (!is_array($response)
                || !isset($response['status'])
                || !is_int($response['status'])
                || !isset($response['body'])
                || !is_string($response['body'])) {
                throw new \RuntimeException('invalid_transport_response');
            }
            if (strlen($response['body']) > self::MAX_RESPONSE_BYTES) {
                throw new \RuntimeException('response_too_large');
            }
            return [
                'status' => $response['status'],
                'body' => $response['body'],
                'contentType' => is_string($response['contentType'] ?? null) ? strtolower(trim($response['contentType'])) : '',
                'location' => is_string($response['location'] ?? null) && trim($response['location']) !== '' ? trim($response['location']) : null,
            ];
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new \RuntimeException('invalid_public_url');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : ($this->resolver)($host);
        if (!is_array($addresses) || $addresses === []) {
            throw new \RuntimeException('dns_failed');
        }

        $public = [];
        foreach ($addresses as $address) {
            if (!is_string($address) || filter_var($address, FILTER_VALIDATE_IP) === false) {
                continue;
            }
            if (!ExternalUrl::isPublicIp($address)) {
                throw new \RuntimeException('private_address');
            }
            $public[] = $address;
        }
        if ($public === []) {
            throw new \RuntimeException('dns_failed');
        }

        $ip = $public[0];
        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        if (isset($parts['query']) && $parts['query'] !== '') {
            $path .= '?' . $parts['query'];
        }

        $connectHost = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
        $target = $scheme . '://' . $connectHost . ':' . $port . $path;
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $hostHeader = str_contains($host, ':') ? '[' . $host . ']' : $host;
        if ($port !== $defaultPort) {
            $hostHeader .= ':' . $port;
        }

        $headers = [
            'Host: ' . $hostHeader,
            'User-Agent: MyOpenMuWeb/NewsFetcher',
            'Accept: application/feed+json, application/json;q=0.9, application/atom+xml;q=0.9, application/rss+xml;q=0.9, application/xml;q=0.8, text/xml;q=0.8, */*;q=0.1',
            'Connection: close',
        ];
        $contextOptions = [
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers) . "\r\n",
                'timeout' => max(0.1, $timeoutSeconds),
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
                'protocol_version' => 1.1,
            ],
        ];
        if ($scheme === 'https') {
            $contextOptions['ssl'] = [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
                'SNI_server_name' => $host,
            ];
        }

        $handle = @fopen($target, 'rb', false, stream_context_create($contextOptions));
        if (!is_resource($handle)) {
            throw new \RuntimeException('request_failed');
        }

        try {
            $metadata = stream_get_meta_data($handle);
            $wrapperData = $metadata['wrapper_data'] ?? [];
            $responseHeaders = is_array($wrapperData) ? $wrapperData : [$wrapperData];
            $status = $this->statusCode($responseHeaders);
            $contentLength = $this->headerValue($responseHeaders, 'content-length');
            if ($contentLength !== null && ctype_digit($contentLength) && (int) $contentLength > self::MAX_RESPONSE_BYTES) {
                throw new \RuntimeException('response_too_large');
            }

            $body = '';
            while (!feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false) {
                    throw new \RuntimeException('read_failed');
                }
                $body .= $chunk;
                if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                    throw new \RuntimeException('response_too_large');
                }
            }

            $contentType = $this->headerValue($responseHeaders, 'content-type') ?? '';
            $location = $this->headerValue($responseHeaders, 'location');
            return [
                'status' => $status,
                'body' => $body,
                'contentType' => strtolower(trim(explode(';', $contentType, 2)[0])),
                'location' => $location,
            ];
        } finally {
            fclose($handle);
        }
    }

    /** @param list<mixed> $headers */
    private function statusCode(array $headers): int
    {
        foreach ($headers as $header) {
            if (is_string($header) && preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', $header, $matches) === 1) {
                return (int) $matches[1];
            }
        }
        throw new \RuntimeException('invalid_response');
    }

    /** @param list<mixed> $headers */
    private function headerValue(array $headers, string $name): ?string
    {
        $prefix = strtolower($name) . ':';
        $value = null;
        foreach ($headers as $header) {
            if (!is_string($header) || !str_starts_with(strtolower($header), $prefix)) {
                continue;
            }
            $value = trim(substr($header, strlen($prefix)));
        }
        return $value === '' ? null : $value;
    }
}
