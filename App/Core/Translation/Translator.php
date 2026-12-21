<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Translation;

use App\Core\Config\ConfigRepository;
use App\Core\Paths;
use App\Core\Registry\TranslationRegistry;

final class Translator
{
    private int $languageCode;
    private array $main = [];
    private ?array $alerts = null;
    private readonly LanguageCatalog $languages;

    public function __construct(
        private readonly Paths $paths,
        private readonly ConfigRepository $config,
        private readonly TranslationRegistry $moduleTranslations,
        mixed $requestedLanguageCode = null,
        ?LanguageCatalog $languages = null
    ) {
        $this->languages = $languages ?? new LanguageCatalog($paths);
        $this->languageCode = $this->normalizeLanguageCode($requestedLanguageCode);
        $this->main = $this->loadLanguageFile('Main');
    }

    public function languageCode(): int
    {
        return $this->languageCode;
    }

    public function defaultLanguageCode(): int
    {
        return (int) $this->config->get('system')['language']['default'];
    }

    public function cookieLifetime(): int
    {
        return (int) $this->config->get('system')['language']['cookieLifetime'];
    }

    public function htmlLanguage(): string
    {
        $html = strtolower(trim((string) ($this->main['html'] ?? '')));
        return preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $html) === 1 ? $html : 'en';
    }

    public function normalizeLanguageCode(mixed $code): int
    {
        $default = $this->defaultLanguageCode();
        if (!is_int($code) && !(is_string($code) && ctype_digit($code))) {
            return $default;
        }

        $code = (int) $code;
        return $this->languages->has($code) ? $code : $default;
    }

    public function get(string $path, mixed $default = null, string $namespace = 'core'): mixed
    {
        if ($namespace !== 'core') {
            $value = $this->moduleTranslations->get($namespace, $this->languageCode, $path, null);
            if ($value !== null) {
                return $value;
            }

            $fallback = $this->defaultLanguageCode();
            return $fallback === $this->languageCode
                ? $default
                : $this->moduleTranslations->get($namespace, $fallback, $path, $default);
        }

        $value = $this->main;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }


    /** @return list<array{code:int,name:string,html:string}> */
    public function languages(): array
    {
        return $this->languages->all();
    }

    public function format(string $path, array $parameters = [], mixed $default = null, string $namespace = 'core'): string
    {
        $value = $this->get($path, $default, $namespace);
        $text = is_string($value) ? $value : (is_string($default) ? $default : $path);
        if ($parameters === []) {
            return $text;
        }

        $replace = [];
        foreach ($parameters as $name => $parameter) {
            $replace['{' . $name . '}'] = (string) $parameter;
        }
        return strtr($text, $replace);
    }

    public function alert(int|string $hexCode): string
    {
        $this->alerts ??= $this->loadLanguageFile('Alert');
        $key = is_int($hexCode) ? dechex($hexCode) : strtolower($hexCode);
        return isset($this->alerts[$key]) && is_string($this->alerts[$key]) ? $this->alerts[$key] : $key;
    }

    private function loadLanguageFile(string $name): array
    {
        $file = $this->paths->languageFile($this->languageCode, $name);
        $loaded = $this->decodeFile($file);
        if ($loaded !== null) {
            return $loaded;
        }

        $fallback = $this->defaultLanguageCode();
        if ($fallback !== $this->languageCode) {
            $loaded = $this->decodeFile($this->paths->languageFile($fallback, $name));
            if ($loaded !== null) {
                return $loaded;
            }
        }

        return [];
    }

    private function decodeFile(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        $contents = file_get_contents($file);
        if ($contents === false || trim($contents) === '') {
            return null;
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }
}
