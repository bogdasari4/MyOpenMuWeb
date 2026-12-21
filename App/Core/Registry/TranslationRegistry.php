<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

final class TranslationRegistry
{
    /** @var array<string, array<int, array>> */
    private array $translations = [];
    /** @var array<string, string> */
    private array $owners = [];

    public function register(string $owner, string $namespace, int $languageCode, array $messages): void
    {
        RegistryOwner::assert($owner);
        $namespace = trim($namespace);
        if ($namespace === '') {
            throw new \InvalidArgumentException('Translation namespace cannot be empty.');
        }
        if ($languageCode <= 0) {
            throw new \InvalidArgumentException('Language code must be positive.');
        }
        if (isset($this->owners[$namespace]) && $this->owners[$namespace] !== $owner) {
            throw new \LogicException(sprintf(
                'Translation namespace %s is owned by %s.',
                $namespace,
                $this->owners[$namespace]
            ));
        }
        if (isset($this->translations[$namespace][$languageCode])) {
            throw new \LogicException(sprintf('Duplicate translation catalog: %s/%d', $namespace, $languageCode));
        }

        $this->owners[$namespace] = $owner;
        $this->translations[$namespace][$languageCode] = $messages;
    }

    public function get(string $namespace, int $languageCode, string $path, mixed $default = null): mixed
    {
        $value = $this->translations[$namespace][$languageCode] ?? null;
        if (!is_array($value)) {
            return $default;
        }

        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function ownerOf(string $namespace): ?string
    {
        return $this->owners[$namespace] ?? null;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $namespace => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->owners[$namespace], $this->translations[$namespace]);
            }
        }
    }
}
