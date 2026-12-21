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
use App\Core\Repository\GuildRepository;
use App\Core\Translation\Translator;

final class GuildService
{
    public function __construct(
        private readonly GuildRepository $guilds,
        private readonly ConfigRepository $config,
        private readonly Translator $translator
    ) {
    }

    public function fullGuildInformation(string $name): array
    {
        $definitions = $this->config->get('openmu.attribute_definition');
        $rows = $this->guilds->byName($name, $definitions['level'], $definitions['resets']);
        if ($rows === []) {
            return [];
        }

        $result = [
            'name' => $rows[0]['guild_name'],
            'logo' => (string) $rows[0]['logo_text'],
            'score' => $rows[0]['score'],
            'members' => [],
        ];

        $rank = 1;
        foreach ($rows as $member) {
            if ($rank === 1) {
                $result['master'] = $member['character_name'];
            }

            $result['members'][] = [
                'rank' => $rank++,
                'name' => $member['character_name'],
                'class' => [
                    'id' => (int) $member['class_number'],
                    'name' => (string) $member['class_name'],
                ],
                'stats' => [
                    'level' => $member['level'],
                    'resets' => $member['resets'],
                ],
                'status' => $this->translator->get('body.page.guild.status.' . $member['status'], ''),
            ];
        }

        return $result;
    }

}
