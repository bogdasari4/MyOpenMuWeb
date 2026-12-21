<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Service;

use App\Core\News\{NewsFeedParser, NewsFetcher};

final class NewsService
{
    private const DEFAULT_LIMIT = 5;
    private const MAX_LIMIT = 20;
    private const MAX_SOURCES = 5;
    private const SOURCE_TIMEOUT_SECONDS = 2.0;
    private const TOTAL_BUDGET_SECONDS = 5.0;

    public function __construct(
        private readonly NewsFetcher $fetcher,
        private readonly NewsFeedParser $parser
    ) {
    }

    /** @return list<array{id:string,title:string,description:string,link:?string,media:?string,author:string,publishedAt:?int}> */
    public function latest(array $config): array
    {
        $limit = filter_var($config['limit'] ?? self::DEFAULT_LIMIT, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => self::MAX_LIMIT],
        ]);
        $limit = $limit === false ? self::DEFAULT_LIMIT : $limit;
        $sources = is_array($config['sources'] ?? null) ? array_slice(array_values($config['sources']), 0, self::MAX_SOURCES) : [];
        $deadline = microtime(true) + self::TOTAL_BUDGET_SECONDS;
        $items = [];
        $sequence = 0;

        foreach ($sources as $source) {
            if (!is_array($source) || empty($source['enabled'])) {
                continue;
            }
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                break;
            }

            $id = preg_match('/^[a-f0-9]{16}$/', (string) ($source['id'] ?? '')) === 1
                ? (string) $source['id']
                : 'unknown';
            $url = trim((string) ($source['url'] ?? ''));
            $type = strtolower(trim((string) ($source['type'] ?? 'auto')));

            try {
                $response = $this->fetcher->fetch($url, min(self::SOURCE_TIMEOUT_SECONDS, $remaining));
                foreach ($this->parser->parse($response['body'], $response['contentType'], $type, $response['finalUrl']) as $item) {
                    $item['__sequence'] = $sequence++;
                    $items[] = $item;
                }
            } catch (\Throwable $exception) {
                error_log(sprintf('[MyOpenMuWeb] News source %s failed: %s', $id, $exception->getMessage()));
            }
        }

        $deduplicated = [];
        foreach ($items as $item) {
            $key = $this->deduplicationKey($item);
            if (!isset($deduplicated[$key])) {
                $deduplicated[$key] = $item;
            }
        }
        $items = array_values($deduplicated);

        usort($items, static function (array $left, array $right): int {
            $leftDate = $left['publishedAt'] ?? null;
            $rightDate = $right['publishedAt'] ?? null;
            if ($leftDate !== $rightDate) {
                if ($leftDate === null) {
                    return 1;
                }
                if ($rightDate === null) {
                    return -1;
                }
                return $rightDate <=> $leftDate;
            }
            return (int) ($left['__sequence'] ?? 0) <=> (int) ($right['__sequence'] ?? 0);
        });

        $result = [];
        foreach (array_slice($items, 0, $limit) as $item) {
            unset($item['__sequence']);
            $result[] = $item;
        }
        return $result;
    }

    private function deduplicationKey(array $item): string
    {
        $link = $item['link'] ?? null;
        if (is_string($link) && $link !== '') {
            $parts = parse_url($link);
            if (is_array($parts)) {
                unset($parts['fragment']);
                $scheme = strtolower((string) ($parts['scheme'] ?? ''));
                $host = strtolower((string) ($parts['host'] ?? ''));
                $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
                $path = (string) ($parts['path'] ?? '/');
                $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
                return 'url:' . $scheme . '://' . $host . $port . $path . $query;
            }
        }

        $id = trim((string) ($item['id'] ?? ''));
        if ($id !== '') {
            return 'id:' . $id;
        }

        return 'hash:' . hash('sha256', (string) ($item['title'] ?? '') . '|' . (string) ($item['publishedAt'] ?? ''));
    }
}
