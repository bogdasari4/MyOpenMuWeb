<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

namespace App;

use App\Core\Translation\Translator;

final class Alert extends \Exception
{
    public function __construct(
        private int $hexcode,
        private string $type = '',
        private string $redirect = '',
        ?\Throwable $previous = null
    ) {
        parent::__construct('', 0, $previous);
    }

    /** @return array{message:string,style:string} */
    public function view(Translator $translator): array
    {
        $style = match ($this->type) {
            'info' => 'color: #055160; background-color: #cff4fc; border-left: 0.25rem solid #9eeaf9;',
            'success' => 'color: #0a3622; background-color: #d1e7dd; border-left: 0.25rem solid #a3cfbb;',
            'warning' => 'color: #664d03; background-color: #fff3cd; border-left: 0.25rem solid #ffe69c;',
            'danger' => 'color: #58151c; background-color: #f8d7da; border-left: 0.25rem solid #f1aeb5;',
            default => 'color: inherit; background-color: #f8f9fa; border-left: 0.25rem solid #dee2e6;'
        };

        return [
            'message' => $translator->alert($this->hexcode),
            'style' => $style,
        ];
    }

    public function codeValue(): int
    {
        return $this->hexcode;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function getRawCode(): string
    {
        return dechex($this->hexcode);
    }

    public function redirect(): string
    {
        return $this->redirect;
    }
}
