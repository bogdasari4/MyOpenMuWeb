<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModulePackage
{
    /** @param array<string, ModulePackageEntry> $entries */
    public function __construct(
        public string $file,
        public ModuleManifest $manifest,
        private array $entries
    ) {
    }

    /** @return list<string> */
    public function paths(): array
    {
        return array_keys($this->entries);
    }

    public function extractTo(string $destination): void
    {
        if (file_exists($destination)) {
            throw new \LogicException('Module staging destination already exists: ' . $destination);
        }
        if (!mkdir($destination, 0775, true) && !is_dir($destination)) {
            throw new \RuntimeException('Unable to create module staging directory: ' . $destination);
        }

        try {
            foreach ($this->entries as $entry) {
                $target = $destination . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, rtrim($entry->path, '/'));
                if ($entry->directory) {
                    if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
                        throw new \RuntimeException('Unable to create module package directory: ' . $entry->path);
                    }
                    continue;
                }

                $parent = dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
                    throw new \RuntimeException('Unable to create module package parent directory: ' . $entry->path);
                }

                $contents = $this->read($entry);
                if (file_put_contents($target, $contents, LOCK_EX) === false) {
                    throw new \RuntimeException('Unable to write staged module package file: ' . $entry->path);
                }
                @chmod($target, 0644);
            }
        } catch (\Throwable $throwable) {
            self::removeTree($destination);
            throw $throwable;
        }
    }

    public function contents(string $path): string
    {
        $entry = $this->entries[$path] ?? null;
        if (!$entry instanceof ModulePackageEntry || $entry->directory) {
            throw new \InvalidArgumentException('Unknown module package file: ' . $path);
        }
        return $this->read($entry);
    }

    private function read(ModulePackageEntry $entry): string
    {
        return self::readEntry($this->file, $entry);
    }

    public static function readEntry(string $packageFile, ModulePackageEntry $entry): string
    {
        $handle = fopen($packageFile, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open module package: ' . $packageFile);
        }

        try {
            if (fseek($handle, $entry->localHeaderOffset) !== 0) {
                throw new \RuntimeException('Unable to seek module package entry: ' . $entry->path);
            }
            $header = self::readExact($handle, 30);
            if (substr($header, 0, 4) !== "PK\x03\x04") {
                throw new \RuntimeException('Invalid local ZIP header for module package entry: ' . $entry->path);
            }

            $fixed = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vuncompressed/vnameLength/vextraLength', substr($header, 4));
            if (!is_array($fixed)) {
                throw new \RuntimeException('Unable to parse local ZIP header: ' . $entry->path);
            }
            $localName = self::readExact($handle, $fixed['nameLength']);
            if ($localName !== $entry->path) {
                throw new \RuntimeException('ZIP local/central path mismatch for module package entry: ' . $entry->path);
            }
            if ($fixed['flags'] !== $entry->flags || $fixed['method'] !== $entry->method) {
                throw new \RuntimeException('ZIP local/central flags or compression mismatch for module package entry: ' . $entry->path);
            }
            if (($fixed['flags'] & 0x0001) !== 0) {
                throw new \RuntimeException('Encrypted local ZIP entry is not allowed: ' . $entry->path);
            }
            if ($fixed['extraLength'] > 0) {
                self::readExact($handle, $fixed['extraLength']);
            }

            $compressed = self::readExact($handle, $entry->compressedSize);
            $contents = match ($entry->method) {
                0 => $compressed,
                8 => gzinflate($compressed, $entry->uncompressedSize + 1),
                default => false,
            };
            if (!is_string($contents)) {
                throw new \RuntimeException('Unable to decompress module package entry: ' . $entry->path);
            }
            if (strlen($contents) !== $entry->uncompressedSize) {
                throw new \RuntimeException('Module package entry size mismatch: ' . $entry->path);
            }

            $actualCrc = strtolower(hash('crc32b', $contents));
            $expectedCrc = sprintf('%08x', $entry->crc32 & 0xffffffff);
            if (!hash_equals($expectedCrc, $actualCrc)) {
                throw new \RuntimeException('Module package entry CRC mismatch: ' . $entry->path);
            }

            return $contents;
        } finally {
            fclose($handle);
        }
    }

    /** @param resource $handle */
    private static function readExact($handle, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        $data = '';
        while (strlen($data) < $length && !feof($handle)) {
            $chunk = fread($handle, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        if (strlen($data) !== $length) {
            throw new \RuntimeException('Unexpected end of module package ZIP data.');
        }
        return $data;
    }

    private static function removeTree(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }
        if (is_file($path) || is_link($path)) {
            if (!@unlink($path)) {
                throw new \RuntimeException('Unable to remove staged module package path: ' . $path);
            }
            return;
        }

        $iterator = new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS);
        foreach ($iterator as $entry) {
            self::removeTree($entry->getPathname());
        }
        if (!@rmdir($path)) {
            throw new \RuntimeException('Unable to remove staged module package directory: ' . $path);
        }
    }
}
