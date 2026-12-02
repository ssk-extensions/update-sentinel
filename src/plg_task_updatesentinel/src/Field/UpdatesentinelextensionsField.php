<?php

/**
 * Update Sentinel - selection list of the installed extensions for the exclusions.
 *
 * For every extension a stable identifier (type:element:folder:client) is stored instead of the
 * extension_id. This way the setting still matches after a reinstall and between a staging and a
 * live site (where the IDs differ).
 *
 * @package    Update Sentinel
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

namespace SskExtensions\Plugin\Task\Updatesentinel\Field;

use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use SskExtensions\Plugin\Task\Updatesentinel\Extension\Updatesentinel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class UpdatesentinelextensionsField extends ListField
{
    protected $type = 'Updatesentinelextensions';

    protected function getOptions()
    {
        $options = [HTMLHelper::_('select.option', Updatesentinel::CORE_KEY, Text::_('PLG_TASK_UPDATESENTINEL_CORE_OPTION'))];

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);

            // Always offer extensions that currently have an update entry (core extensions included).
            $withUpdate = $db->setQuery(
                $db->createQuery()
                    ->select('DISTINCT ' . $db->quoteName('extension_id'))
                    ->from($db->quoteName('#__updates'))
                    ->where($db->quoteName('extension_id') . ' > 0')
            )->loadColumn();
            $withUpdate = array_map('intval', $withUpdate ?: []);

            $rows = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['extension_id', 'name', 'type', 'element', 'folder', 'client_id']))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('state') . ' = 0')
                    ->order($db->quoteName('type') . ', ' . $db->quoteName('name'))
            )->loadObjectList();
        } catch (\Throwable) {
            return array_merge(parent::getOptions(), $options);
        }

        $lang = Factory::getApplication()->getLanguage();
        $list = [];

        foreach ($rows as $row) {
            $key = Updatesentinel::extensionKey($row->type, $row->element, $row->folder, (int) $row->client_id);

            if ($key === Updatesentinel::CORE_KEY) {
                continue;
            }

            $isCore = ExtensionHelper::checkIfCoreExtension($row->type, $row->element, (int) $row->client_id, (string) $row->folder);

            if ($isCore && !\in_array((int) $row->extension_id, $withUpdate, true)) {
                continue;
            }

            Updatesentinel::loadExtensionLanguage($lang, $row);

            $list[] = HTMLHelper::_(
                'select.option',
                $key,
                Text::_($row->name) . ' (' . Updatesentinel::typeLabel($row->type) . ')'
            );
        }

        usort($list, static fn ($a, $b) => strcasecmp($a->text, $b->text));

        return array_merge(parent::getOptions(), $options, $list);
    }
}
