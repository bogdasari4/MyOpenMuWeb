<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Component;

trait Validations
{
    private function requireStringFields(array $data, array $required): ?array
    {
        $keys = array_keys($data);
        sort($keys);
        $expected = $required;
        sort($expected);

        if ($keys !== $expected) {
            return null;
        }

        $result = [];
        foreach ($required as $key) {
            if (!array_key_exists($key, $data) || !is_string($data[$key])) {
                return null;
            }
            $result[$key] = (string) $data[$key];
        }

        return $result;
    }

    private function validateRegularExpression(string $string): bool
    {
        return preg_match('/^[A-Za-z0-9]+$/', $string) === 1;
    }

    private function validateStringLength(string $value, int $min, int $max): bool
    {
        $length = strlen($value);
        return $length >= $min && $length <= $max;
    }

    private function validateEmail(string $email): bool
    {
        $email = trim($email);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $domain = substr(strrchr($email, '@') ?: '', 1);
        return $domain !== '' && (checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A'));
    }
}
