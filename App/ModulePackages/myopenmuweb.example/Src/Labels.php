<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
final class Labels
{
    public static function english(): array { return ['title'=>'Notices', 'labels'=>['title'=>'Notices','count'=>'Count (cached, up to 30 sec)','empty'=>'No notices','characters'=>'Your characters','wallet'=>'Wallet available','yes'=>'Yes','no'=>'No','limit'=>'Public list limit','save'=>'Save','create'=>'Create','update'=>'Update','delete'=>'Delete','body'=>'Notice text']]; }
    public static function russian(): array { return ['title'=>'Объявления', 'labels'=>['title'=>'Объявления','count'=>'Количество (кеш до 30 сек)','empty'=>'Нет объявлений','characters'=>'Ваши персонажи','wallet'=>'Wallet доступен','yes'=>'Да','no'=>'Нет','limit'=>'Лимит публичного списка','save'=>'Сохранить','create'=>'Создать','update'=>'Обновить','delete'=>'Удалить','body'=>'Текст объявления']]; }
}
