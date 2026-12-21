<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModulePackageValidator
{
    public const DEFAULT_MAX_ARCHIVE_BYTES = 25 * 1024 * 1024;
    public const DEFAULT_MAX_FILES = 1000;
    public const DEFAULT_MAX_FILE_BYTES = 10 * 1024 * 1024;
    public const DEFAULT_MAX_UNCOMPRESSED_BYTES = 50 * 1024 * 1024;
    public const DEFAULT_MAX_PATH_BYTES = 240;

    public function __construct(
        private int $coreApi,
        private int $maxArchiveBytes = self::DEFAULT_MAX_ARCHIVE_BYTES,
        private int $maxFiles = self::DEFAULT_MAX_FILES,
        private int $maxFileBytes = self::DEFAULT_MAX_FILE_BYTES,
        private int $maxUncompressedBytes = self::DEFAULT_MAX_UNCOMPRESSED_BYTES
    ) {
        if ($this->coreApi < 1 || $this->maxArchiveBytes < 1 || $this->maxFiles < 1 || $this->maxFileBytes < 1 || $this->maxUncompressedBytes < 1) {
            throw new \InvalidArgumentException('Module package validator limits must be positive.');
        }
    }

    public function validate(string $packageFile): ModulePackage
    {
        if (!is_file($packageFile)) {
            throw new \InvalidArgumentException('Module package does not exist: ' . $packageFile);
        }
        $archiveSize = filesize($packageFile);
        if ($archiveSize === false || $archiveSize < 22) {
            throw new \InvalidArgumentException('Module package is empty or not a valid ZIP archive.');
        }
        if ($archiveSize > $this->maxArchiveBytes) {
            throw new \InvalidArgumentException('Module package exceeds the compressed-size limit.');
        }

        $entries = $this->readCentralDirectory($packageFile, $archiveSize);

        $manifestEntry = $entries['module.json'] ?? null;
        if (!$manifestEntry instanceof ModulePackageEntry || $manifestEntry->directory) {
            throw new \InvalidArgumentException('Module package must contain module.json at the archive root.');
        }

        $manifest = $this->manifestFromJson(ModulePackage::readEntry($packageFile, $manifestEntry));
        $this->validateLayout($manifest, $entries);

        return new ModulePackage($packageFile, $manifest, $entries);
    }

    /** @return array<string, ModulePackageEntry> */
    private function readCentralDirectory(string $packageFile, int $archiveSize): array
    {
        $handle = fopen($packageFile, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open module package ZIP.');
        }

        try {
            $tailSize = min($archiveSize, 65557);
            if (fseek($handle, $archiveSize - $tailSize) !== 0) {
                throw new \RuntimeException('Unable to seek module package ZIP end record.');
            }
            $tail = $this->readExact($handle, $tailSize);
            [$eocdRelative, $eocd] = $this->findEndRecord($tail);
            $eocdOffset = $archiveSize - $tailSize + $eocdRelative;
            if ($eocd['disk'] !== 0 || $eocd['centralDisk'] !== 0 || $eocd['entriesDisk'] !== $eocd['entries']) {
                throw new \InvalidArgumentException('Multi-disk module package ZIP archives are not supported.');
            }
            if ($eocd['entries'] === 0xffff || $eocd['centralSize'] === 0xffffffff || $eocd['centralOffset'] === 0xffffffff) {
                throw new \InvalidArgumentException('ZIP64 module packages are not supported.');
            }
            if ($eocd['entries'] < 1 || $eocd['entries'] > $this->maxFiles) {
                throw new \InvalidArgumentException('Module package ZIP file-count limit exceeded or archive is empty.');
            }
            if ($eocdOffset + 22 + $eocd['commentLength'] !== $archiveSize) {
                throw new \InvalidArgumentException('Unexpected trailing data after module package ZIP end record.');
            }
            if ($eocd['centralOffset'] + $eocd['centralSize'] !== $eocdOffset) {
                throw new \InvalidArgumentException('Module package ZIP central-directory bounds are invalid.');
            }

            if (fseek($handle, $eocd['centralOffset']) !== 0) {
                throw new \RuntimeException('Unable to seek module package ZIP central directory.');
            }

            $entries = [];
            $caseInsensitive = [];
            $localOffsets = [];
            $totalUncompressed = 0;
            for ($index = 0; $index < $eocd['entries']; $index++) {
                $header = $this->readExact($handle, 46);
                if (substr($header, 0, 4) !== "PK\x01\x02") {
                    throw new \InvalidArgumentException('Invalid module package ZIP central-directory entry.');
                }
                $fixed = unpack(
                    'vversionMade/vversionNeeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vuncompressed/vnameLength/vextraLength/vcommentLength/vdiskStart/vinternal/Vexternal/VlocalOffset',
                    substr($header, 4)
                );
                if (!is_array($fixed)) {
                    throw new \InvalidArgumentException('Unable to parse module package ZIP central-directory entry.');
                }
                if ($fixed['diskStart'] !== 0) {
                    throw new \InvalidArgumentException('Multi-disk module package ZIP entries are not supported.');
                }
                if (($fixed['flags'] & 0x0001) !== 0) {
                    throw new \InvalidArgumentException('Encrypted module package ZIP entries are not supported.');
                }
                if (!in_array($fixed['method'], [0, 8], true)) {
                    throw new \InvalidArgumentException('Unsupported module package ZIP compression method.');
                }
                if ($fixed['compressed'] === 0xffffffff || $fixed['uncompressed'] === 0xffffffff || $fixed['localOffset'] === 0xffffffff) {
                    throw new \InvalidArgumentException('ZIP64 module package entries are not supported.');
                }

                $name = $this->readExact($handle, $fixed['nameLength']);
                if ($fixed['extraLength'] > 0) {
                    $this->readExact($handle, $fixed['extraLength']);
                }
                if ($fixed['commentLength'] > 0) {
                    $this->readExact($handle, $fixed['commentLength']);
                }

                $path = $this->validatePath($name);
                $directory = str_ends_with($path, '/');
                $mode = ($fixed['versionMade'] >> 8) === 3 ? (($fixed['external'] >> 16) & 0xffff) : 0;
                $fileType = $mode & 0170000;
                if ($fileType === 0120000) {
                    throw new \InvalidArgumentException('Symbolic links are not allowed in module packages: ' . $path);
                }
                if ($fileType !== 0 && !in_array($fileType, [0040000, 0100000], true)) {
                    throw new \InvalidArgumentException('Special filesystem entries are not allowed in module packages: ' . $path);
                }
                if ($fixed['method'] === 0 && $fixed['compressed'] !== $fixed['uncompressed']) {
                    throw new \InvalidArgumentException('Stored module package ZIP entry has inconsistent sizes: ' . $path);
                }
                if ($directory && ($fixed['compressed'] !== 0 || $fixed['uncompressed'] !== 0)) {
                    throw new \InvalidArgumentException('Module package directory entry contains data: ' . $path);
                }
                if ($fixed['uncompressed'] > $this->maxFileBytes) {
                    throw new \InvalidArgumentException('Module package file exceeds per-file size limit: ' . $path);
                }

                $totalUncompressed += $fixed['uncompressed'];
                if ($totalUncompressed > $this->maxUncompressedBytes) {
                    throw new \InvalidArgumentException('Module package exceeds the total uncompressed-size limit.');
                }
                if ($fixed['localOffset'] >= $eocd['centralOffset']) {
                    throw new \InvalidArgumentException('Module package ZIP local-header offset is invalid: ' . $path);
                }

                $folded = strtolower(rtrim($path, '/'));
                if (isset($caseInsensitive[$folded])) {
                    throw new \InvalidArgumentException('Duplicate or case-colliding module package path: ' . $path);
                }
                if (isset($localOffsets[$fixed['localOffset']])) {
                    throw new \InvalidArgumentException('Multiple module package entries share a local-header offset.');
                }
                $caseInsensitive[$folded] = true;
                $localOffsets[$fixed['localOffset']] = true;

                $entries[$path] = new ModulePackageEntry(
                    $path,
                    $fixed['flags'],
                    $fixed['method'],
                    $fixed['crc'],
                    $fixed['compressed'],
                    $fixed['uncompressed'],
                    $fixed['localOffset'],
                    $directory
                );
            }

            $centralEnd = $eocd['centralOffset'] + $eocd['centralSize'];
            if (ftell($handle) !== $centralEnd) {
                throw new \InvalidArgumentException('Module package ZIP central-directory size does not match its entries.');
            }

            $this->validateLocalHeaders($packageFile, $entries, $eocd['centralOffset']);
            return $entries;
        } finally {
            fclose($handle);
        }
    }

    /** @return array{0:int,1:array} */
    private function findEndRecord(string $tail): array
    {
        $searchOffset = strlen($tail);
        while ($searchOffset >= 0) {
            $prefix = substr($tail, 0, $searchOffset);
            $position = strrpos($prefix, "PK\x05\x06");
            if ($position === false) {
                break;
            }
            if (strlen($tail) - $position >= 22) {
                $record = unpack(
                    'vdisk/vcentralDisk/ventriesDisk/ventries/VcentralSize/VcentralOffset/vcommentLength',
                    substr($tail, $position + 4, 18)
                );
                if (is_array($record) && $position + 22 + $record['commentLength'] === strlen($tail)) {
                    return [$position, $record];
                }
            }
            $searchOffset = $position;
        }

        throw new \InvalidArgumentException('Module package ZIP end record is missing or invalid.');
    }

    /** @param array<string, ModulePackageEntry> $entries */
    private function validateLocalHeaders(string $packageFile, array $entries, int $centralOffset): void
    {
        $handle = fopen($packageFile, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open module package ZIP for local-header validation.');
        }

        $ranges = [];
        try {
            foreach ($entries as $entry) {
                if (fseek($handle, $entry->localHeaderOffset) !== 0) {
                    throw new \InvalidArgumentException('Unable to seek module package local ZIP header: ' . $entry->path);
                }
                $header = $this->readExact($handle, 30);
                if (substr($header, 0, 4) !== "PK\x03\x04") {
                    throw new \InvalidArgumentException('Invalid local ZIP header for module package entry: ' . $entry->path);
                }
                $fixed = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vuncompressed/vnameLength/vextraLength', substr($header, 4));
                if (!is_array($fixed)) {
                    throw new \InvalidArgumentException('Unable to parse local ZIP header: ' . $entry->path);
                }
                if ($fixed['flags'] !== $entry->flags || $fixed['method'] !== $entry->method) {
                    throw new \InvalidArgumentException('ZIP local/central flags or compression mismatch: ' . $entry->path);
                }
                if (($fixed['flags'] & 0x0001) !== 0) {
                    throw new \InvalidArgumentException('Encrypted local ZIP entry is not allowed: ' . $entry->path);
                }

                $localName = $this->readExact($handle, $fixed['nameLength']);
                if ($localName !== $entry->path) {
                    throw new \InvalidArgumentException('ZIP local/central path mismatch: ' . $entry->path);
                }
                if ($fixed['extraLength'] > 0) {
                    $this->readExact($handle, $fixed['extraLength']);
                }

                $usesDescriptor = ($entry->flags & 0x0008) !== 0;
                if (!$usesDescriptor && (
                    $fixed['crc'] !== $entry->crc32
                    || $fixed['compressed'] !== $entry->compressedSize
                    || $fixed['uncompressed'] !== $entry->uncompressedSize
                )) {
                    throw new \InvalidArgumentException('ZIP local/central size or CRC mismatch: ' . $entry->path);
                }

                $dataStart = ftell($handle);
                if (!is_int($dataStart)) {
                    throw new \RuntimeException('Unable to resolve module package data offset: ' . $entry->path);
                }
                $dataEnd = $dataStart + $entry->compressedSize;
                if ($dataEnd > $centralOffset) {
                    throw new \InvalidArgumentException('Module package entry data overlaps the central directory: ' . $entry->path);
                }
                $ranges[] = [$entry->localHeaderOffset, $dataEnd, $entry->path];
            }
        } finally {
            fclose($handle);
        }

        usort($ranges, static fn(array $left, array $right): int => $left[0] <=> $right[0]);
        $previousEnd = -1;
        foreach ($ranges as [$start, $end, $path]) {
            if ($start < $previousEnd) {
                throw new \InvalidArgumentException('Module package ZIP entries overlap: ' . $path);
            }
            $previousEnd = $end;
        }
    }

    private function manifestFromJson(string $contents): ModuleManifest
    {
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Invalid module manifest JSON in package: ' . $exception->getMessage(), 0, $exception);
        }
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Module package manifest must contain a JSON object.');
        }
        return ModuleManifest::fromArray($decoded);
    }

    /** @param array<string, ModulePackageEntry> $entries */
    private function validateLayout(ModuleManifest $manifest, array $entries): void
    {
        $autoloadRoot = rtrim(str_replace('\\', '/', $manifest->autoloadPath), '/') . '/';
        $hasAutoloadRoot = false;
        foreach ($entries as $path => $entry) {
            if ($path === rtrim($autoloadRoot, '/') . '/' || str_starts_with($path, $autoloadRoot)) {
                $hasAutoloadRoot = true;
                break;
            }
        }
        if (!$hasAutoloadRoot) {
            throw new \InvalidArgumentException('Module package autoload path is missing: ' . $manifest->autoloadPath);
        }
        if (!str_starts_with($manifest->entryClass . '\\', $manifest->autoloadNamespace)) {
            throw new \InvalidArgumentException('Module entry class must belong to the declared autoload namespace.');
        }

        $entryFile = $this->classFile($manifest, $manifest->entryClass, $autoloadRoot);
        $entry = $entries[$entryFile] ?? null;
        if (!$entry instanceof ModulePackageEntry || $entry->directory) {
            throw new \InvalidArgumentException('Module entry PHP file is missing from package: ' . $entryFile);
        }

        foreach ($manifest->migrations as $migrationId => $class) {
            $migrationFile = $this->classFile($manifest, $class, $autoloadRoot);
            $migrationEntry = $entries[$migrationFile] ?? null;
            if (!$migrationEntry instanceof ModulePackageEntry || $migrationEntry->directory) {
                throw new \InvalidArgumentException(sprintf(
                    'Module migration PHP file is missing from package (%s): %s',
                    $migrationId,
                    $migrationFile
                ));
            }
        }
    }

    private function classFile(ModuleManifest $manifest, string $class, string $autoloadRoot): string
    {
        if (!str_starts_with($class . '\\', $manifest->autoloadNamespace)) {
            throw new \InvalidArgumentException('Module class must belong to the declared autoload namespace: ' . $class);
        }
        $relativeClass = substr($class, strlen($manifest->autoloadNamespace));
        return $autoloadRoot . str_replace('\\', '/', $relativeClass) . '.php';
    }

    private function validatePath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            throw new \InvalidArgumentException('Module package contains an invalid ZIP path.');
        }
        if (preg_match('//u', $path) !== 1) {
            throw new \InvalidArgumentException('Module package path must be valid UTF-8.');
        }
        if (strlen($path) > self::DEFAULT_MAX_PATH_BYTES || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\//', $path) === 1) {
            throw new \InvalidArgumentException('Module package contains an absolute or oversized ZIP path: ' . $path);
        }

        $directory = str_ends_with($path, '/');
        $trimmed = $directory ? substr($path, 0, -1) : $path;
        if ($trimmed === '') {
            throw new \InvalidArgumentException('Module package cannot contain an archive-root directory entry.');
        }

        if (strcasecmp($trimmed, '.core-operation.json') === 0) {
            throw new \InvalidArgumentException('Module package contains a Core-reserved operation marker path.');
        }

        foreach (explode('/', $trimmed) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || rtrim($segment, ". ") !== $segment) {
                throw new \InvalidArgumentException('Module package contains an unsafe ZIP path segment: ' . $path);
            }
            $base = strtoupper(explode('.', $segment, 2)[0]);
            if (in_array($base, ['CON', 'PRN', 'AUX', 'NUL'], true) || preg_match('/^(COM|LPT)[1-9]$/', $base) === 1) {
                throw new \InvalidArgumentException('Module package contains a reserved filesystem path segment: ' . $path);
            }
        }

        return $path;
    }

    /** @param resource $handle */
    private function readExact($handle, int $length): string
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
            throw new \InvalidArgumentException('Unexpected end of module package ZIP data.');
        }
        return $data;
    }
}
