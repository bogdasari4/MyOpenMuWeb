<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Settings;

use App\Core\Config\ConfigRepository;
use App\Core\Http\ExternalUrl;
use App\Core\Install\InstallationService;
use App\Core\Paths;
use App\Core\Security\AdminAccessGenerator;
use App\Core\Translation\LanguageCatalog;

final class SystemSettingsService
{
    private readonly LanguageCatalog $languageCatalog;
    private const RUNTIME_CONFIG = 'runtime';
    private const PAGE_CACHE_IDS = ['main', 'ranking.character', 'ranking.guild', 'about', 'character', 'guild'];
    private const BLOCK_CACHE_IDS = ['serverInfo', 'rankingInfo'];
    private const RESET_STATS = ['strength', 'agility', 'vitality', 'energy', 'leadership'];
    private const DOWNLOAD_GROUP_LIMIT = 20;
    private const DOWNLOAD_ITEM_LIMIT_PER_GROUP = 50;
    private const DOWNLOAD_ITEM_LIMIT_TOTAL = 100;
    private const DOWNLOAD_LINK_LIMIT = 10;
    private const NEWS_SOURCE_LIMIT = 5;
    private const NEWS_LIMIT_MIN = 1;
    private const NEWS_LIMIT_MAX = 20;
    private const NEWS_SOURCE_TYPES = ['auto', 'rss', 'atom', 'json-feed'];

    public function __construct(
        private readonly Paths $paths,
        private readonly ConfigRepository $config,
        private readonly InstallationService $installation,
        ?LanguageCatalog $languageCatalog = null
    ) {
        $this->languageCatalog = $languageCatalog ?? new LanguageCatalog($paths);
    }

    public function general(): array
    {
        $system = $this->config->get('system');
        return [
            'template' => (string) $system['template'],
            'timezone' => (string) $system['timezone'],
            'templates' => $this->templates(),
        ];
    }

    public function saveGeneral(string $template, string $timezone): void
    {
        $template = trim($template);
        $timezone = trim($timezone);
        if (!in_array($template, $this->templates(), true)) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidTheme');
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidTimezone');
        }

        $system = $this->config->get('system');
        $system['template'] = $template;
        $system['timezone'] = $timezone;
        $this->config->save('system', $system);
    }

    public function openMu(): array
    {
        $runtime = $this->installation->runtime();
        return [
            'baseUrl' => (string) $runtime['openmu']['adminApi']['baseUrl'],
            'gameServerHost' => (string) $runtime['openmu']['gameServerProbe']['host'],
        ];
    }

    public function saveOpenMu(string $baseUrl, string $newApiKey, string $gameServerHost): void
    {
        $runtime = $this->installation->runtime();
        $newApiKey = trim($newApiKey);
        $apiKey = $newApiKey === '' ? (string) $runtime['openmu']['adminApi']['apiKey'] : $newApiKey;

        $runtime['openmu'] = $this->installation->testServerApi([
            'baseUrl' => $baseUrl,
            'apiKey' => $apiKey,
            'gameServerHost' => $gameServerHost,
        ]);
        $this->config->save(self::RUNTIME_CONFIG, $runtime, 0600);
    }

    public function blocks(): array
    {
        $blocks = $this->config->get('blocks');
        return [
            'accountMenu' => (bool) ($blocks['accountMenu']['enabled'] ?? false),
            'serverInfo' => (bool) ($blocks['serverInfo']['enabled'] ?? false),
            'siginForm' => (bool) ($blocks['siginForm']['enabled'] ?? false),
            'rankingInfo' => (bool) ($blocks['rankingInfo']['enabled'] ?? false),
            'rankingInfoRows' => (int) ($blocks['rankingInfo']['rows'] ?? 0),
            'serverInfoCache' => $this->cacheLifetime('block', 'serverInfo'),
            'rankingInfoCache' => $this->cacheLifetime('block', 'rankingInfo'),
        ];
    }

    public function saveBlocks(array $states, int|string $rankingInfoRows): void
    {
        $expected = ['accountMenu', 'serverInfo', 'siginForm', 'rankingInfo'];
        foreach ($expected as $key) {
            if (!array_key_exists($key, $states) || !is_bool($states[$key])) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidBlockState');
            }
        }

        $rankingInfoRows = $this->positiveInteger($rankingInfoRows, 'admin.settings.errors.invalidRows');
        $blocks = $this->config->get('blocks');
        foreach ($expected as $key) {
            $blocks[$key]['enabled'] = $states[$key];
        }
        $blocks['rankingInfo']['rows'] = $rankingInfoRows;
        $this->config->save('blocks', $blocks);
    }

    public function saveBlockCacheLifetime(string $id, bool $inherit, int|string $lifetime): void
    {
        $this->saveCacheLifetime('block', $id, $inherit, $lifetime);
    }

    public function pageMain(): array
    {
        $pages = $this->config->get('pages');
        $news = is_array($pages['main']['news'] ?? null) ? $pages['main']['news'] : [];
        $sources = [];
        foreach (is_array($news['sources'] ?? null) ? array_values($news['sources']) : [] as $source) {
            if (!is_array($source)) {
                continue;
            }
            $sources[] = [
                'id' => (string) ($source['id'] ?? ''),
                'enabled' => (bool) ($source['enabled'] ?? false),
                'type' => (string) ($source['type'] ?? 'auto'),
                'url' => (string) ($source['url'] ?? ''),
            ];
        }

        return [
            'news' => [
                'limit' => (int) ($news['limit'] ?? 5),
                'sources' => $sources,
                'types' => self::NEWS_SOURCE_TYPES,
            ],
            'cache' => $this->cacheLifetime('page', 'main'),
        ];
    }

    public function savePageMain(array $input): void
    {
        $limit = filter_var($input['limit'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => self::NEWS_LIMIT_MIN, 'max_range' => self::NEWS_LIMIT_MAX],
        ]);
        if ($limit === false) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidNewsLimit');
        }

        $rows = is_array($input['sources'] ?? null) ? array_values($input['sources']) : [];
        if (count($rows) > self::NEWS_SOURCE_LIMIT + 1) {
            throw new \InvalidArgumentException('admin.settings.errors.tooManyNewsSources');
        }

        $sources = [];
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidNewsSource');
            }
            if (!empty($row['remove']) || $this->newsSourceIsBlank($row)) {
                continue;
            }

            $type = strtolower(trim((string) ($row['type'] ?? 'auto')));
            if (!in_array($type, self::NEWS_SOURCE_TYPES, true)) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidNewsSourceType');
            }

            $url = trim((string) ($row['url'] ?? ''));
            $enabled = !empty($row['enabled']);
            if ($url === '' && $enabled) {
                throw new \InvalidArgumentException('admin.settings.errors.newsSourceUrlRequired');
            }
            if ($url !== '' && (strlen($url) > 2048 || ExternalUrl::publicHttp($url) === null)) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidNewsSourceUrl');
            }

            $sources[] = [
                'id' => $this->newsSourceId($row['id'] ?? '', $ids),
                'enabled' => $enabled,
                'type' => $type,
                'url' => $url,
            ];
            if (count($sources) > self::NEWS_SOURCE_LIMIT) {
                throw new \InvalidArgumentException('admin.settings.errors.tooManyNewsSources');
            }
        }

        $pages = $this->config->get('pages');
        $pages['main'] = [
            'news' => [
                'limit' => $limit,
                'sources' => $sources,
            ],
        ];
        $this->config->save('pages', $pages);
    }

    public function pageRankingCharacter(): array
    {
        return $this->rankingPage('character', 'ranking.character');
    }

    public function pageRankingGuild(): array
    {
        return $this->rankingPage('guild', 'ranking.guild');
    }

    public function savePageRankingCharacter(int|string $rows): void
    {
        $this->saveRankingPage('character', $rows);
    }

    public function savePageRankingGuild(int|string $rows): void
    {
        $this->saveRankingPage('guild', $rows);
    }

    public function pageDownloads(): array
    {
        $pages = $this->config->get('pages');
        $groups = $pages['downloads']['groups'] ?? [];
        $languages = $this->languageCatalog->all();
        $result = [];

        if (is_array($groups)) {
            foreach (array_values($groups) as $groupIndex => $group) {
                if (!is_array($group)) {
                    continue;
                }

                $items = [];
                foreach (array_values(is_array($group['items'] ?? null) ? $group['items'] : []) as $itemIndex => $item) {
                    if (!is_array($item)) {
                        continue;
                    }

                    $links = [];
                    foreach (array_values(is_array($item['links'] ?? null) ? $item['links'] : []) as $link) {
                        if (!is_array($link)) {
                            continue;
                        }
                        $links[] = [
                            'name' => (string) ($link['name'] ?? ''),
                            'url' => (string) ($link['url'] ?? ''),
                        ];
                    }

                    $items[] = [
                        'id' => (string) ($item['id'] ?? ''),
                        'enabled' => (bool) ($item['enabled'] ?? false),
                        'order' => ($itemIndex + 1) * 10,
                        'name' => $this->downloadLocalizationForForm($item['name'] ?? [], $languages),
                        'description' => $this->downloadLocalizationForForm($item['description'] ?? [], $languages),
                        'version' => (string) ($item['version'] ?? ''),
                        'size' => (string) ($item['size'] ?? ''),
                        'updatedAt' => (string) ($item['updatedAt'] ?? ''),
                        'sha256' => (string) ($item['sha256'] ?? ''),
                        'links' => $links,
                    ];
                }

                $result[] = [
                    'id' => (string) ($group['id'] ?? ''),
                    'enabled' => (bool) ($group['enabled'] ?? false),
                    'order' => ($groupIndex + 1) * 10,
                    'title' => $this->downloadLocalizationForForm($group['title'] ?? [], $languages),
                    'items' => $items,
                ];
            }
        }

        return [
            'groups' => $result,
            'languages' => $languages,
            'defaultLanguage' => (int) $this->config->get('system')['language']['default'],
        ];
    }

    public function savePageDownloads(array $rows): void
    {
        if (count($rows) > self::DOWNLOAD_GROUP_LIMIT + 1) {
            throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadGroups');
        }

        $languages = $this->languageCatalog->all();
        $languageCodes = array_map(static fn(array $language): int => (int) $language['code'], $languages);
        $defaultLanguage = (int) $this->config->get('system')['language']['default'];
        if (!in_array($defaultLanguage, $languageCodes, true)) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidLanguage');
        }

        $groups = [];
        $ids = [];
        $totalItems = 0;
        $groupSequence = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadGroup');
            }
            if (!empty($row['remove'])) {
                continue;
            }

            $rawItems = is_array($row['items'] ?? null) ? $row['items'] : [];
            if (count($rawItems) > self::DOWNLOAD_ITEM_LIMIT_PER_GROUP + 1) {
                throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadItems');
            }
            if ($this->downloadGroupIsBlank($row, $rawItems)) {
                continue;
            }

            $id = $this->downloadId($row['id'] ?? '', $ids);
            $title = $this->normalizeDownloadLocalization(
                $row['title'] ?? [],
                $languageCodes,
                $defaultLanguage,
                120,
                true,
                'admin.settings.errors.invalidDownloadTitle'
            );
            $groupSequence++;
            $group = [
                '__order' => $this->downloadOrder($row['order'] ?? null, $groupSequence * 10),
                '__sequence' => $groupSequence,
                'id' => $id,
                'enabled' => !empty($row['enabled']),
                'title' => $title,
                'items' => [],
            ];

            $itemSequence = 0;
            foreach ($rawItems as $itemRow) {
                if (!is_array($itemRow)) {
                    throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadItem');
                }
                if (!empty($itemRow['remove'])) {
                    continue;
                }
                if ($this->downloadItemIsBlank($itemRow)) {
                    continue;
                }

                $totalItems++;
                if ($totalItems > self::DOWNLOAD_ITEM_LIMIT_TOTAL) {
                    throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadItems');
                }

                $itemId = $this->downloadId($itemRow['id'] ?? '', $ids);
                $name = $this->normalizeDownloadLocalization(
                    $itemRow['name'] ?? [],
                    $languageCodes,
                    $defaultLanguage,
                    120,
                    true,
                    'admin.settings.errors.invalidDownloadName'
                );
                $description = $this->normalizeDownloadLocalization(
                    $itemRow['description'] ?? [],
                    $languageCodes,
                    $defaultLanguage,
                    1000,
                    false,
                    'admin.settings.errors.invalidDownloadDescription'
                );
                $version = trim((string) ($itemRow['version'] ?? ''));
                $size = trim((string) ($itemRow['size'] ?? ''));
                if (strlen($version) > 64) {
                    throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadVersion');
                }
                if (strlen($size) > 64) {
                    throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadSize');
                }

                $updatedAt = trim((string) ($itemRow['updatedAt'] ?? ''));
                if ($updatedAt !== '') {
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $updatedAt);
                    if ($date === false || $date->format('Y-m-d') !== $updatedAt) {
                        throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadDate');
                    }
                }

                $sha256 = strtolower(trim((string) ($itemRow['sha256'] ?? '')));
                if ($sha256 !== '' && preg_match('/^[a-f0-9]{64}$/', $sha256) !== 1) {
                    throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadChecksum');
                }

                $rawLinks = is_array($itemRow['links'] ?? null) ? $itemRow['links'] : [];
                if (count($rawLinks) > self::DOWNLOAD_LINK_LIMIT + 1) {
                    throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadLinks');
                }
                $links = [];
                foreach ($rawLinks as $linkRow) {
                    if (!is_array($linkRow)) {
                        throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadMirror');
                    }
                    $mirrorName = trim((string) ($linkRow['name'] ?? ''));
                    $mirrorUrl = trim((string) ($linkRow['url'] ?? ''));
                    if ($mirrorName === '' && $mirrorUrl === '') {
                        continue;
                    }
                    if ($mirrorName === '' || strlen($mirrorName) > 80 || $mirrorUrl === '' || strlen($mirrorUrl) > 2048) {
                        throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadMirror');
                    }
                    $safeUrl = ExternalUrl::http($mirrorUrl);
                    if ($safeUrl === null) {
                        throw new \InvalidArgumentException('admin.settings.errors.invalidExternalUrl');
                    }
                    $links[] = ['name' => $mirrorName, 'url' => $safeUrl];
                }
                if (count($links) > self::DOWNLOAD_LINK_LIMIT) {
                    throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadLinks');
                }

                $enabled = !empty($itemRow['enabled']);
                if ($enabled && $links === []) {
                    throw new \InvalidArgumentException('admin.settings.errors.downloadMirrorRequired');
                }

                $itemSequence++;
                $group['items'][] = [
                    '__order' => $this->downloadOrder($itemRow['order'] ?? null, $itemSequence * 10),
                    '__sequence' => $itemSequence,
                    'id' => $itemId,
                    'enabled' => $enabled,
                    'name' => $name,
                    'description' => $description,
                    'version' => $version,
                    'size' => $size,
                    'updatedAt' => $updatedAt,
                    'sha256' => $sha256,
                    'links' => $links,
                ];
            }

            if (count($group['items']) > self::DOWNLOAD_ITEM_LIMIT_PER_GROUP) {
                throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadItems');
            }
            $this->sortDownloadEntries($group['items']);
            $groups[] = $group;
        }

        if (count($groups) > self::DOWNLOAD_GROUP_LIMIT) {
            throw new \InvalidArgumentException('admin.settings.errors.tooManyDownloadGroups');
        }
        $this->sortDownloadEntries($groups);

        $pages = $this->config->get('pages');
        $pages['downloads'] = ['groups' => $groups];
        $this->config->save('pages', $pages);
    }

    public function pageCacheOnly(string $id): array
    {
        return ['cache' => $this->cacheLifetime('page', $id)];
    }

    public function savePageCacheLifetime(string $id, bool $inherit, int|string $lifetime): void
    {
        $this->saveCacheLifetime('page', $id, $inherit, $lifetime);
    }

    public function pageSignIn(): array
    {
        $security = $this->config->get('security');
        return [
            'validation' => $security['validation']['signin'],
            'rateLimit' => $security['rateLimit']['signin'],
        ];
    }

    public function savePageSignIn(array $input): void
    {
        $security = $this->config->get('security');
        $security['validation']['signin'] = [
            'loginName' => $this->lengthRange($input, 'loginMin', 'loginMax'),
            'password' => $this->lengthRange($input, 'passwordMin', 'passwordMax'),
        ];
        $security['rateLimit']['signin'] = [
            'accountLimit' => $this->positiveInteger($input['accountLimit'] ?? null, 'admin.settings.errors.invalidRateLimit'),
            'ipLimit' => $this->positiveInteger($input['ipLimit'] ?? null, 'admin.settings.errors.invalidRateLimit'),
            'window' => $this->positiveInteger($input['window'] ?? null, 'admin.settings.errors.invalidRateWindow'),
        ];
        $this->config->save('security', $security);
    }

    public function pageSignUp(): array
    {
        $security = $this->config->get('security');
        return [
            'validation' => $security['validation']['signup'],
            'rateLimit' => $security['rateLimit']['signup'],
        ];
    }

    public function savePageSignUp(array $input): void
    {
        $security = $this->config->get('security');
        $security['validation']['signup'] = [
            'loginName' => $this->lengthRange($input, 'loginMin', 'loginMax'),
            'password' => $this->lengthRange($input, 'passwordMin', 'passwordMax'),
            'email' => $this->lengthRange($input, 'emailMin', 'emailMax'),
        ];
        $security['rateLimit']['signup'] = [
            'limit' => $this->positiveInteger($input['limit'] ?? null, 'admin.settings.errors.invalidRateLimit'),
            'window' => $this->positiveInteger($input['window'] ?? null, 'admin.settings.errors.invalidRateWindow'),
        ];
        $this->config->save('security', $security);
    }

    public function pageChangePassword(): array
    {
        $security = $this->config->get('security');
        return [
            'validation' => $security['validation']['changePassword'],
            'rateLimit' => $security['rateLimit']['changePassword'],
        ];
    }

    public function savePageChangePassword(array $input): void
    {
        $security = $this->config->get('security');
        $security['validation']['changePassword'] = [
            'password' => $this->lengthRange($input, 'passwordMin', 'passwordMax'),
        ];
        $security['rateLimit']['changePassword'] = [
            'limit' => $this->positiveInteger($input['limit'] ?? null, 'admin.settings.errors.invalidRateLimit'),
            'window' => $this->positiveInteger($input['window'] ?? null, 'admin.settings.errors.invalidRateWindow'),
        ];
        $this->config->save('security', $security);
    }

    public function pageReset(): array
    {
        $account = $this->config->get('account');
        $requirements = $account['reset']['requirements'] ?? [];
        return [
            'requirements' => is_array($requirements) ? array_values($requirements) : [],
            'classIds' => $this->resetClassIds(is_array($requirements) ? $requirements : []),
        ];
    }

    public function savePageReset(array $rows): void
    {
        $current = $this->pageReset();
        $classIds = $current['classIds'];
        if ($classIds === []) {
            throw new \InvalidArgumentException('admin.settings.errors.resetClassesMissing');
        }
        if (count($rows) > 50) {
            throw new \InvalidArgumentException('admin.settings.errors.tooManyResetRanges');
        }

        $requirements = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !empty($row['remove'])) {
                continue;
            }
            $hasValue = trim((string) ($row['level'] ?? '')) !== ''
                || trim((string) ($row['resetmin'] ?? '')) !== ''
                || trim((string) ($row['resetmax'] ?? '')) !== '';
            if (!$hasValue) {
                continue;
            }

            $points = is_array($row['points'] ?? null) ? $row['points'] : [];
            $pointMap = [];
            foreach ($classIds as $classId) {
                $pointMap[$classId] = [
                    'point' => $this->nonNegativeInteger($points[$classId] ?? null, 'admin.settings.errors.invalidResetPoints'),
                ];
            }

            $requirements[] = [
                'level' => $this->positiveInteger($row['level'] ?? null, 'admin.settings.errors.invalidResetLevel'),
                'resetmin' => $this->nonNegativeInteger($row['resetmin'] ?? null, 'admin.settings.errors.invalidResetRange'),
                'resetmax' => $this->nonNegativeInteger($row['resetmax'] ?? null, 'admin.settings.errors.invalidResetRange'),
                'zen' => $this->nonNegativeInteger($row['zen'] ?? null, 'admin.settings.errors.invalidResetZen'),
                'resetstats' => !empty($row['resetstats']),
                'addpoints' => !empty($row['addpoints']),
                'pointsforclass' => $pointMap,
            ];
        }

        if ($requirements === []) {
            throw new \InvalidArgumentException('admin.settings.errors.resetRangeRequired');
        }
        usort($requirements, static fn(array $a, array $b): int => $a['resetmin'] <=> $b['resetmin']);
        $previousMax = -1;
        foreach ($requirements as $requirement) {
            if ($requirement['resetmax'] < $requirement['resetmin'] || $requirement['resetmin'] <= $previousMax) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidResetRange');
            }
            $previousMax = $requirement['resetmax'];
        }

        $account = $this->config->get('account');
        $account['reset']['requirements'] = $requirements;
        $this->config->save('account', $account);
    }

    public function pageAddStats(): array
    {
        $account = $this->config->get('account');
        return ['max' => $account['addstats']['max'] ?? []];
    }

    public function savePageAddStats(array $input): void
    {
        $max = [];
        foreach (self::RESET_STATS as $stat) {
            $max[$stat] = $this->nonNegativeInteger($input[$stat] ?? null, 'admin.settings.errors.invalidStatMaximum');
        }
        $account = $this->config->get('account');
        $account['addstats']['max'] = $max;
        $this->config->save('account', $account);
    }

    public function pageTeleport(): array
    {
        $account = $this->config->get('account');
        $warps = $account['teleport']['warps'] ?? [];
        return ['warps' => is_array($warps) ? array_values($warps) : []];
    }

    public function savePageTeleport(array $warps): void
    {
        $result = [];
        foreach ($warps as $value) {
            if (is_int($value)) {
                $index = $value;
            } elseif (is_string($value) && ctype_digit($value)) {
                $index = (int) $value;
            } else {
                throw new \InvalidArgumentException('admin.settings.errors.invalidWarpIndexes');
            }
            if ($index < 0) {
                throw new \InvalidArgumentException('admin.settings.errors.invalidWarpIndexes');
            }
            if (!in_array($index, $result, true)) {
                $result[] = $index;
            }
        }
        if ($result === []) {
            throw new \InvalidArgumentException('admin.settings.errors.warpIndexRequired');
        }

        $account = $this->config->get('account');
        $account['teleport']['warps'] = $result;
        $this->config->save('account', $account);
    }

    public function cache(): array
    {
        return ['defaultLifetime' => (int) $this->config->get('cache')['defaultLifetime']];
    }

    public function saveCacheDefaultLifetime(int|string $lifetime): void
    {
        $lifetime = $this->nonNegativeInteger($lifetime, 'admin.settings.errors.invalidCacheLifetime');
        $cache = $this->config->get('cache');
        $cache['defaultLifetime'] = $lifetime;
        $this->config->save('cache', $cache);
    }

    public function languages(): array
    {
        $system = $this->config->get('system');
        return [
            'default' => (int) $system['language']['default'],
            'cookieLifetime' => (int) $system['language']['cookieLifetime'],
            'available' => $this->languageCatalog->all(),
        ];
    }

    public function saveLanguages(int|string $code, int|string $cookieLifetime): void
    {
        if (is_string($code) && !ctype_digit($code)) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidLanguage');
        }
        $code = (int) $code;
        $available = array_column($this->languageCatalog->all(), null, 'code');
        if (!isset($available[$code])) {
            throw new \InvalidArgumentException('admin.settings.errors.languageNotInstalled');
        }
        $cookieLifetime = $this->positiveInteger($cookieLifetime, 'admin.settings.errors.invalidCookieLifetime');

        $system = $this->config->get('system');
        $system['language']['default'] = $code;
        $system['language']['cookieLifetime'] = $cookieLifetime;
        $this->config->save('system', $system);
    }

    public function scheduler(): array
    {
        $system = $this->config->get('system');
        return [
            'mode' => (string) $system['scheduler']['mode'],
            'cronCommand' => '* * * * * ' . escapeshellarg($this->phpCliBinary()) . ' ' . escapeshellarg($this->paths->schedulerEntry()) . ' >/dev/null 2>&1',
        ];
    }

    public function saveSchedulerMode(string $mode): void
    {
        $mode = trim($mode);
        if (!in_array($mode, ['request', 'cron'], true)) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidSchedulerMode');
        }
        $system = $this->config->get('system');
        $system['scheduler']['mode'] = $mode;
        $this->config->save('system', $system);
    }

    public function access(): array
    {
        $security = $this->config->get('security');
        return [
            'path' => $this->installation->adminPath(),
            'rateLimit' => $security['rateLimit']['admin'],
        ];
    }

    public function saveAdminRateLimit(int|string $limit, int|string $window): void
    {
        $security = $this->config->get('security');
        $security['rateLimit']['admin'] = [
            'limit' => $this->positiveInteger($limit, 'admin.settings.errors.invalidRateLimit'),
            'window' => $this->positiveInteger($window, 'admin.settings.errors.invalidRateWindow'),
        ];
        $this->config->save('security', $security);
    }

    public function rotateAdminPath(): string
    {
        $runtime = $this->installation->runtime();
        $runtime['admin']['path'] = AdminAccessGenerator::path();
        $this->config->save(self::RUNTIME_CONFIG, $runtime, 0600);
        return $runtime['admin']['path'];
    }

    private function rankingPage(string $kind, string $cacheId): array
    {
        $pages = $this->config->get('pages');
        return [
            'rows' => (int) ($pages['ranking'][$kind]['rows'] ?? 0),
            'cache' => $this->cacheLifetime('page', $cacheId),
        ];
    }

    private function saveRankingPage(string $kind, int|string $rows): void
    {
        $rows = $this->positiveInteger($rows, 'admin.settings.errors.invalidRows');
        $pages = $this->config->get('pages');
        $pages['ranking'][$kind]['rows'] = $rows;
        $this->config->save('pages', $pages);
    }

    private function cacheLifetime(string $scope, string $id): array
    {
        $this->assertCacheId($scope, $id);
        $cache = $this->config->get('cache');
        $key = $scope === 'page' ? 'pageLifetime' : 'blockLifetime';
        $overrides = $cache[$key] ?? [];
        $inherited = !is_array($overrides) || !array_key_exists($id, $overrides);
        return [
            'inherit' => $inherited,
            'lifetime' => $inherited ? (int) $cache['defaultLifetime'] : (int) $overrides[$id],
            'defaultLifetime' => (int) $cache['defaultLifetime'],
        ];
    }

    private function saveCacheLifetime(string $scope, string $id, bool $inherit, int|string $lifetime): void
    {
        $this->assertCacheId($scope, $id);
        $cache = $this->config->get('cache');
        $key = $scope === 'page' ? 'pageLifetime' : 'blockLifetime';
        $cache[$key] = isset($cache[$key]) && is_array($cache[$key]) ? $cache[$key] : [];
        if ($inherit) {
            unset($cache[$key][$id]);
        } else {
            $cache[$key][$id] = $this->nonNegativeInteger($lifetime, 'admin.settings.errors.invalidCacheLifetime');
        }
        if ($cache[$key] === []) {
            unset($cache[$key]);
        }
        $this->config->save('cache', $cache);
    }

    private function assertCacheId(string $scope, string $id): void
    {
        $allowed = $scope === 'page' ? self::PAGE_CACHE_IDS : self::BLOCK_CACHE_IDS;
        if (!in_array($id, $allowed, true)) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidCacheTarget');
        }
    }

    private function lengthRange(array $input, string $minKey, string $maxKey): array
    {
        $min = $this->positiveInteger($input[$minKey] ?? null, 'admin.settings.errors.invalidLengthRange');
        $max = $this->positiveInteger($input[$maxKey] ?? null, 'admin.settings.errors.invalidLengthRange');
        if ($max < $min) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidLengthRange');
        }
        return ['minLength' => $min, 'maxLength' => $max];
    }

    private function positiveInteger(mixed $value, string $error): int
    {
        $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($value === false) {
            throw new \InvalidArgumentException($error);
        }
        return $value;
    }

    private function nonNegativeInteger(mixed $value, string $error): int
    {
        $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($value === false) {
            throw new \InvalidArgumentException($error);
        }
        return $value;
    }

    /** @return list<string> */
    private function resetClassIds(array $requirements): array
    {
        $ids = [];
        foreach ($requirements as $requirement) {
            if (!is_array($requirement) || !is_array($requirement['pointsforclass'] ?? null)) {
                continue;
            }
            foreach (array_keys($requirement['pointsforclass']) as $classId) {
                if (is_string($classId) && $classId !== '') {
                    $ids[$classId] = true;
                }
            }
        }
        return array_keys($ids);
    }

    /** @param list<array{code:int,name:string,html:string}> $languages */
    private function downloadLocalizationForForm(mixed $value, array $languages): array
    {
        $source = is_array($value) ? $value : [];
        $localized = [];
        foreach ($languages as $language) {
            $code = (int) $language['code'];
            $localized[(string) $code] = trim((string) ($source[$code] ?? $source[(string) $code] ?? ''));
        }
        return $localized;
    }

    /** @param list<int> $languageCodes */
    private function normalizeDownloadLocalization(
        mixed $value,
        array $languageCodes,
        int $defaultLanguage,
        int $maxLength,
        bool $requiredDefault,
        string $error
    ): array {
        $source = is_array($value) ? $value : [];
        $localized = [];
        foreach ($languageCodes as $code) {
            $text = trim((string) ($source[$code] ?? $source[(string) $code] ?? ''));
            if (strlen($text) > $maxLength) {
                throw new \InvalidArgumentException($error);
            }
            if ($text !== '') {
                $localized[(string) $code] = $text;
            }
        }
        if ($requiredDefault && !isset($localized[(string) $defaultLanguage])) {
            throw new \InvalidArgumentException($error);
        }
        return $localized;
    }


    private function newsSourceIsBlank(array $row): bool
    {
        return trim((string) ($row['id'] ?? '')) === ''
            && trim((string) ($row['url'] ?? '')) === ''
            && empty($row['enabled']);
    }

    private function newsSourceId(mixed $value, array &$ids): string
    {
        $id = strtolower(trim((string) $value));
        if ($id === '') {
            do {
                $id = bin2hex(random_bytes(8));
            } while (isset($ids[$id]));
        } elseif (preg_match('/^[a-f0-9]{16}$/', $id) !== 1) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidNewsSourceId');
        }
        if (isset($ids[$id])) {
            throw new \InvalidArgumentException('admin.settings.errors.duplicateNewsSourceId');
        }
        $ids[$id] = true;
        return $id;
    }

    private function downloadGroupIsBlank(array $row, array $items): bool
    {
        if (trim((string) ($row['id'] ?? '')) !== '') {
            return false;
        }
        if ($this->downloadLocalizationHasText($row['title'] ?? [])) {
            return false;
        }
        foreach ($items as $item) {
            if (is_array($item) && !$this->downloadItemIsBlank($item)) {
                return false;
            }
        }
        return true;
    }

    private function downloadItemIsBlank(array $row): bool
    {
        if (trim((string) ($row['id'] ?? '')) !== '') {
            return false;
        }
        if ($this->downloadLocalizationHasText($row['name'] ?? []) || $this->downloadLocalizationHasText($row['description'] ?? [])) {
            return false;
        }
        foreach (['version', 'size', 'updatedAt', 'sha256'] as $field) {
            if (trim((string) ($row[$field] ?? '')) !== '') {
                return false;
            }
        }
        foreach (is_array($row['links'] ?? null) ? $row['links'] : [] as $link) {
            if (is_array($link) && (trim((string) ($link['name'] ?? '')) !== '' || trim((string) ($link['url'] ?? '')) !== '')) {
                return false;
            }
        }
        return true;
    }

    private function downloadLocalizationHasText(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $text) {
            if (trim((string) $text) !== '') {
                return true;
            }
        }
        return false;
    }

    private function downloadId(mixed $value, array &$ids): string
    {
        $id = strtolower(trim((string) $value));
        if ($id === '') {
            do {
                $id = bin2hex(random_bytes(8));
            } while (isset($ids[$id]));
        } elseif (preg_match('/^[a-f0-9]{16}$/', $id) !== 1) {
            throw new \InvalidArgumentException('admin.settings.errors.invalidDownloadId');
        }
        if (isset($ids[$id])) {
            throw new \InvalidArgumentException('admin.settings.errors.duplicateDownloadId');
        }
        $ids[$id] = true;
        return $id;
    }

    private function downloadOrder(mixed $value, int $fallback): int
    {
        if ($value === null || trim((string) $value) === '') {
            return $fallback;
        }
        return $this->positiveInteger($value, 'admin.settings.errors.invalidDownloadOrder');
    }

    private function sortDownloadEntries(array &$entries): void
    {
        usort($entries, static fn(array $left, array $right): int => ($left['__order'] <=> $right['__order']) ?: ($left['__sequence'] <=> $right['__sequence']));
        foreach ($entries as &$entry) {
            unset($entry['__order'], $entry['__sequence']);
        }
        unset($entry);
    }

    private function phpCliBinary(): string
    {
        if (PHP_SAPI === 'cli' && is_file(PHP_BINARY)) {
            return PHP_BINARY;
        }
        $candidate = rtrim(PHP_BINDIR, '/\\') . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
        return is_file($candidate) ? $candidate : 'php';
    }

    /** @return list<string> */
    private function templates(): array
    {
        $templates = [];
        $entries = is_dir($this->paths->templates()) ? scandir($this->paths->templates()) : false;
        if (!is_array($entries)) {
            return [];
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $root = $this->paths->activeTemplate($entry);
            if (!is_dir($root) || !is_file($root . 'Body.html') || !is_dir($root . 'Pages') || !is_dir($root . 'Assets')) {
                continue;
            }
            $templates[] = $entry;
        }
        natcasesort($templates);
        return array_values($templates);
    }


}
