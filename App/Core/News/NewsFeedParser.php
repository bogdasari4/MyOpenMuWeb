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

final class NewsFeedParser
{
    private const ITEM_LIMIT = 100;
    private const ATOM_NS = 'http://www.w3.org/2005/Atom';
    private const CONTENT_NS = 'http://purl.org/rss/1.0/modules/content/';
    private const DC_NS = 'http://purl.org/dc/elements/1.1/';
    private const MEDIA_NS = 'http://search.yahoo.com/mrss/';

    /** @return list<array{id:string,title:string,description:string,link:?string,media:?string,author:string,publishedAt:?int}> */
    public function parse(string $body, string $contentType, string $type, string $sourceUrl): array
    {
        $type = strtolower(trim($type));
        if (!in_array($type, ['auto', 'rss', 'atom', 'json-feed'], true)) {
            throw new \RuntimeException('unsupported_type');
        }

        if ($type === 'json-feed') {
            return $this->parseJsonFeed($body, $sourceUrl);
        }

        if ($type === 'auto' && $this->looksLikeJsonFeed($body, $contentType)) {
            try {
                return $this->parseJsonFeed($body, $sourceUrl);
            } catch (\RuntimeException) {
                // Continue with XML auto-detection. Some endpoints mislabel content types.
            }
        }

        $xml = $this->xml($body);
        $root = strtolower($xml->getName());
        if ($type === 'rss' || ($type === 'auto' && $root === 'rss')) {
            return $this->parseRss($xml, $sourceUrl);
        }
        if ($type === 'atom' || ($type === 'auto' && $root === 'feed')) {
            return $this->parseAtom($xml, $sourceUrl);
        }

        throw new \RuntimeException('unsupported_feed');
    }

    private function looksLikeJsonFeed(string $body, string $contentType): bool
    {
        $trimmed = ltrim($body);
        return str_contains(strtolower($contentType), 'json') || str_starts_with($trimmed, '{');
    }

    private function xml(string $body): \SimpleXMLElement
    {
        if (!function_exists('simplexml_load_string')) {
            throw new \RuntimeException('simplexml_unavailable');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            $xml = \simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
            if (!$xml instanceof \SimpleXMLElement) {
                throw new \RuntimeException('invalid_xml');
            }
            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @return list<array{id:string,title:string,description:string,link:?string,media:?string,author:string,publishedAt:?int}> */
    private function parseRss(\SimpleXMLElement $xml, string $sourceUrl): array
    {
        if (strtolower($xml->getName()) !== 'rss' || !isset($xml->channel)) {
            throw new \RuntimeException('invalid_rss');
        }

        $result = [];
        foreach ($xml->channel->item as $item) {
            if (count($result) >= self::ITEM_LIMIT) {
                break;
            }

            $title = $this->text((string) ($item->title ?? ''), 300);
            if ($title === '') {
                continue;
            }

            $content = $item->children(self::CONTENT_NS);
            $descriptionRaw = isset($content->encoded) ? $this->xmlNodeText($content->encoded) : '';
            if ($descriptionRaw === '') {
                $descriptionRaw = $this->xmlNodeText($item->description ?? null);
            }

            $dc = $item->children(self::DC_NS);
            $author = isset($dc->creator) ? $this->text((string) $dc->creator, 200) : '';
            if ($author === '') {
                $author = $this->text((string) ($item->author ?? ''), 200);
            }

            $dateRaw = trim((string) ($item->pubDate ?? ''));
            if ($dateRaw === '' && isset($dc->date)) {
                $dateRaw = trim((string) $dc->date);
            }

            $link = $this->httpReference((string) ($item->link ?? ''), $sourceUrl);
            $guid = trim((string) ($item->guid ?? ''));
            if ($link === null && $guid !== '') {
                $attributes = isset($item->guid) ? $item->guid->attributes() : null;
                $permalink = $attributes === null || !isset($attributes['isPermaLink']) || strtolower((string) $attributes['isPermaLink']) !== 'false';
                if ($permalink) {
                    $link = $this->httpReference($guid, $sourceUrl);
                }
            }

            $result[] = [
                'id' => $guid !== '' ? $guid : ($link ?? hash('sha256', $title . '|' . $dateRaw)),
                'title' => $title,
                'description' => $this->text($descriptionRaw, 4000),
                'link' => $link,
                'media' => $this->rssMedia($item, $sourceUrl),
                'author' => $author,
                'publishedAt' => $this->timestamp($dateRaw),
            ];
        }

        return $result;
    }

    /** @return list<array{id:string,title:string,description:string,link:?string,media:?string,author:string,publishedAt:?int}> */
    private function parseAtom(\SimpleXMLElement $xml, string $sourceUrl): array
    {
        if (strtolower($xml->getName()) !== 'feed') {
            throw new \RuntimeException('invalid_atom');
        }

        $namespace = $xml->getNamespaces(true)[''] ?? self::ATOM_NS;
        $feed = $xml->children($namespace);
        $result = [];
        foreach ($feed->entry as $entry) {
            if (count($result) >= self::ITEM_LIMIT) {
                break;
            }

            $entryData = $entry->children($namespace);
            $title = $this->text($this->xmlNodeText($entryData->title ?? null), 300);
            if ($title === '') {
                continue;
            }

            $link = null;
            $enclosure = null;
            foreach ($entryData->link as $linkNode) {
                $attributes = $linkNode->attributes();
                $href = trim((string) ($attributes['href'] ?? ''));
                $rel = strtolower(trim((string) ($attributes['rel'] ?? 'alternate')));
                $type = strtolower(trim((string) ($attributes['type'] ?? '')));
                if (($rel === '' || $rel === 'alternate') && $link === null) {
                    $link = $this->httpReference($href, $sourceUrl);
                }
                if ($rel === 'enclosure' && str_starts_with($type, 'image/') && $enclosure === null) {
                    $enclosure = $this->httpReference($href, $sourceUrl);
                }
            }

            $descriptionRaw = $this->xmlNodeText($entryData->summary ?? null);
            if ($descriptionRaw === '') {
                $descriptionRaw = $this->xmlNodeText($entryData->content ?? null);
            }

            $author = '';
            if (isset($entryData->author)) {
                $authorData = $entryData->author->children($namespace);
                $author = $this->text((string) ($authorData->name ?? $entryData->author), 200);
            }
            $dateRaw = trim((string) ($entryData->published ?? ''));
            if ($dateRaw === '') {
                $dateRaw = trim((string) ($entryData->updated ?? ''));
            }
            $id = trim((string) ($entryData->id ?? ''));

            $media = $this->mediaNamespaceUrl($entry, $sourceUrl) ?? $enclosure;
            $result[] = [
                'id' => $id !== '' ? $id : ($link ?? hash('sha256', $title . '|' . $dateRaw)),
                'title' => $title,
                'description' => $this->text($descriptionRaw, 4000),
                'link' => $link,
                'media' => $media,
                'author' => $author,
                'publishedAt' => $this->timestamp($dateRaw),
            ];
        }

        return $result;
    }

    /** @return list<array{id:string,title:string,description:string,link:?string,media:?string,author:string,publishedAt:?int}> */
    private function parseJsonFeed(string $body, string $sourceUrl): array
    {
        try {
            $feed = json_decode($body, true, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('invalid_json_feed');
        }

        if (!is_array($feed)
            || !isset($feed['version'])
            || !is_string($feed['version'])
            || !str_starts_with($feed['version'], 'https://jsonfeed.org/version/')
            || !isset($feed['items'])
            || !is_array($feed['items'])) {
            throw new \RuntimeException('invalid_json_feed');
        }

        $result = [];
        foreach ($feed['items'] as $item) {
            if (count($result) >= self::ITEM_LIMIT) {
                break;
            }
            if (!is_array($item)) {
                continue;
            }

            $title = $this->text((string) ($item['title'] ?? ''), 300);
            if ($title === '') {
                continue;
            }

            $descriptionRaw = (string) ($item['summary'] ?? $item['content_text'] ?? $item['content_html'] ?? '');
            $dateRaw = trim((string) ($item['date_published'] ?? $item['date_modified'] ?? ''));
            $link = $this->httpReference((string) ($item['url'] ?? $item['external_url'] ?? ''), $sourceUrl);
            $id = trim((string) ($item['id'] ?? ''));
            $author = '';
            if (isset($item['authors'][0]) && is_array($item['authors'][0])) {
                $author = $this->text((string) ($item['authors'][0]['name'] ?? ''), 200);
            } elseif (isset($item['author']) && is_array($item['author'])) {
                $author = $this->text((string) ($item['author']['name'] ?? ''), 200);
            }

            $media = $this->httpReference((string) ($item['image'] ?? $item['banner_image'] ?? ''), $sourceUrl);
            $result[] = [
                'id' => $id !== '' ? $id : ($link ?? hash('sha256', $title . '|' . $dateRaw)),
                'title' => $title,
                'description' => $this->text($descriptionRaw, 4000),
                'link' => $link,
                'media' => $media,
                'author' => $author,
                'publishedAt' => $this->timestamp($dateRaw),
            ];
        }

        return $result;
    }

    private function rssMedia(\SimpleXMLElement $item, string $sourceUrl): ?string
    {
        $media = $this->mediaNamespaceUrl($item, $sourceUrl);
        if ($media !== null) {
            return $media;
        }

        foreach ($item->enclosure as $enclosure) {
            $attributes = $enclosure->attributes();
            $type = strtolower(trim((string) ($attributes['type'] ?? '')));
            if ($type !== '' && !str_starts_with($type, 'image/')) {
                continue;
            }
            $url = $this->httpReference((string) ($attributes['url'] ?? ''), $sourceUrl);
            if ($url !== null) {
                return $url;
            }
        }
        return null;
    }

    private function mediaNamespaceUrl(\SimpleXMLElement $node, string $sourceUrl): ?string
    {
        $media = $node->children(self::MEDIA_NS);
        foreach (['content', 'thumbnail'] as $name) {
            foreach ($media->{$name} as $candidate) {
                $attributes = $candidate->attributes();
                $url = $this->httpReference((string) ($attributes['url'] ?? ''), $sourceUrl);
                if ($url !== null) {
                    return $url;
                }
            }
        }
        return null;
    }

    private function httpReference(string $value, string $sourceUrl): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return ExternalUrl::http($value) ?? ExternalUrl::resolveHttp($sourceUrl, $value);
    }

    private function timestamp(string $value): ?int
    {
        if ($value === '') {
            return null;
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? null : $timestamp;
    }

    private function xmlNodeText(mixed $node): string
    {
        if (!$node instanceof \SimpleXMLElement) {
            return '';
        }
        $text = trim((string) $node);
        if ($text !== '') {
            return $text;
        }
        $xml = $node->asXML();
        return is_string($xml) ? $xml : '';
    }

    private function text(string $value, int $limit): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/\s+/u', ' ', $value);
        $value = trim(is_string($normalized) ? $normalized : $value);
        if ($value === '' || $limit <= 0) {
            return $value;
        }
        if (preg_match('/^.{0,' . $limit . '}/us', $value, $matches) === 1 && isset($matches[0])) {
            return $matches[0];
        }
        return $value;
    }
}
