<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Api;

use App\Core\ApplicationContext;
use App\Core\Http\Response;

final class GuildMark implements ApiHandler
{
    private const DEFAULT_DATA = '\\x0044450004445550441551554515515655555566551551660551166000566600';

    /** @var array<string, string> */
    private const PALETTE = [
        '0' => '#111111',
        '1' => '#000000',
        '2' => '#808080',
        '3' => '#ffffff',
        '4' => '#fe0000',
        '5' => '#ff7f00',
        '6' => '#ffff00',
        '7' => '#80ff00',
        '8' => '#00ff01',
        '9' => '#00fe81',
        'A' => '#00ffff',
        'B' => '#0080ff',
        'C' => '#0000fe',
        'D' => '#7f00ff',
        'E' => '#ff00fe',
        'F' => '#ff0080',
    ];

    public function handle(ApplicationContext $app): Response
    {
        $data = $app->request->queryString('data', self::DEFAULT_DATA);
        $pixels = preg_match('/^\\\\x[0-9a-fA-F]{64}$/D', $data) === 1
            ? strtoupper(substr($data, 2))
            : substr(self::DEFAULT_DATA, 2);

        $rectangles = [];
        for ($index = 0; $index < 64; ++$index) {
            $color = $pixels[$index];
            if ($color === '0') {
                continue;
            }

            $x = $index % 8;
            $y = intdiv($index, 8);
            $rectangles[] = sprintf(
                '<rect x="%d" y="%d" width="1" height="1" fill="%s"/>',
                $x,
                $y,
                self::PALETTE[$color]
            );
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8" shape-rendering="crispEdges">'
            . implode('', $rectangles)
            . '<path d="M0 0H8V8H0Z" fill="none" stroke="#000" stroke-width="1" vector-effect="non-scaling-stroke"/>'
            . '</svg>';

        return (new Response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }
}
