<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Service;

use App\Core\Config\ConfigRepository;
use App\Core\Http\ExternalUrl;

final class OpenMuAdminApi
{
    /** @var null|\Closure(string,string,int):array{status:int,body:string}|null */
    private readonly ?\Closure $transport;

    public function __construct(
        private readonly ConfigRepository $config,
        ?callable $transport = null
    ) {
        $this->transport = $transport === null ? null : \Closure::fromCallable($transport);
    }

    public function accountOnline(string $accountName): ?bool
    {
        $accountName = trim($accountName);
        if ($accountName === '') {
            return null;
        }

        $runtime = $this->config->get('runtime');
        $config = $runtime['openmu']['adminApi'] ?? null;
        if (!is_array($config)) {
            return null;
        }

        try {
            $resolved = $this->resolveConfig($config);
        } catch (\InvalidArgumentException) {
            return null;
        }

        $url = $resolved['baseUrl'] . '/api/is-online/' . rawurlencode($accountName);
        $response = $this->perform($url, $resolved['apiKey'], $resolved['timeout']);
        if (($response['status'] ?? 0) !== 200 || !is_string($response['body'] ?? null)) {
            return null;
        }

        try {
            $decoded = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_bool($decoded) ? $decoded : null;
    }

    /** @param array{baseUrl:mixed,apiKey:mixed,timeout:mixed} $config */
    public function testConnection(array $config): void
    {
        $resolved = $this->resolveConfig($config);
        $response = $this->perform($resolved['baseUrl'] . '/api/status', $resolved['apiKey'], $resolved['timeout']);
        if (($response['status'] ?? 0) !== 200 || !is_string($response['body'] ?? null)) {
            throw new OpenMuAdminApiException(OpenMuAdminApiException::REQUEST_FAILED);
        }

        try {
            $decoded = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
            if (is_string($decoded)) {
                $decoded = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
            }
        } catch (\JsonException $exception) {
            throw new OpenMuAdminApiException(OpenMuAdminApiException::INVALID_JSON, $exception);
        }

        if (!is_array($decoded) || !array_key_exists('state', $decoded) || !array_key_exists('players', $decoded)) {
            throw new OpenMuAdminApiException(OpenMuAdminApiException::CONTRACT_MISMATCH);
        }
    }

    /** @return array{baseUrl:string,apiKey:string,timeout:int} */
    private function resolveConfig(array $config): array
    {
        $baseUrl = ExternalUrl::http((string) ($config['baseUrl'] ?? ''));
        $apiKey = trim((string) ($config['apiKey'] ?? ''));
        $timeout = (int) ($config['timeout'] ?? 0);
        if ($baseUrl === null || strlen($apiKey) < 32 || strlen($apiKey) > 512 || preg_match('/[\r\n]/', $apiKey) === 1 || $timeout < 1 || $timeout > 30) {
            throw new \InvalidArgumentException('Invalid OpenMU Admin API configuration.');
        }

        return ['baseUrl' => rtrim($baseUrl, '/'), 'apiKey' => $apiKey, 'timeout' => $timeout];
    }

    /** @return array{status:int,body:string}|null */
    private function perform(string $url, string $apiKey, int $timeout): ?array
    {
        return $this->transport === null
            ? $this->request($url, $apiKey, $timeout)
            : ($this->transport)($url, $apiKey, $timeout);
    }

    /** @return array{status:int,body:string}|null */
    private function request(string $url, string $apiKey, int $timeout): ?array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/json\r\nX-Api-Key: {$apiKey}\r\n",
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return null;
        }

        $status = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', $header, $matches) === 1) {
                $status = (int) $matches[1];
                break;
            }
        }

        return ['status' => $status, 'body' => $body];
    }
}
