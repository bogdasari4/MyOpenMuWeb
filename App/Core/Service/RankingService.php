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
use App\Core\Repository\RankingRepository;

final class RankingService
{
    public function __construct(
        private readonly RankingRepository $rankings,
        private readonly ConfigRepository $config
    ) {
    }

    public function characters(?array $config = null): array
    {
        if ($config === null) {
            $config = $this->config->get('pages')['ranking']['character'];
        }

        $definitions = $this->config->get('openmu.attribute_definition');
        $rows = $this->rankings->characters($definitions['resets'], $definitions['level'], (int) $config['rows']);

        $result = [];
        $rank = 1;
        foreach ($rows as $character) {
            $result[] = [
                'rank' => $rank++,
                'name' => $character['name'],
                'class' => [
                    'name' => (string) $character['class_name'],
                    'id' => (int) $character['class_number'],
                ],
                'level' => $character['level'],
                'reset' => $character['resets'],
            ];
        }

        return $result;
    }

    public function guilds(?array $config = null): array
    {
        if ($config === null) {
            $config = $this->config->get('pages')['ranking']['guild'];
        }

        $rows = $this->rankings->guilds((int) $config['rows']);
        $result = [];
        $rank = 1;

        foreach ($rows as $guild) {
            $result[] = [
                'rank' => $rank++,
                'name' => $guild['name'],
                'logo' => (string) $guild['logo'],
                'score' => $guild['score'],
                'guildmember' => $guild['member_count'],
            ];
        }

        return $result;
    }

}
