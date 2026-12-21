<?php

declare(strict_types=1);

namespace App\Core\Security;

final class AdminAccessGenerator
{
    public static function path(): string
    {
        return '/admin/' . bin2hex(random_bytes(16));
    }

    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
