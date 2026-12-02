<?php

/**
 * Update Sentinel - package installation script.
 *
 * Install / update:
 *   - enable the plugin "Task - Update Sentinel"
 *   - create the scheduled task "Update Sentinel" if none exists yet:
 *     every day at 07:00 site time (converted to UTC, which is how Joomla stores the time),
 *     recipient = the site's sender address, published
 *   - on a fresh install, explain how to run the Joomla scheduler reliably (web cron or CLI).
 *     The scheduler settings themselves are NOT changed.
 *   An existing task is never modified by an update.
 * Uninstall:
 *   - remove the scheduled tasks of Update Sentinel (and only those)
 *
 * @package    Update Sentinel
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

class Pkg_UpdatesentinelInstallerScript
{
    private const ROUTINE = 'updatesentinel.check';

    private const EXTENSION = 'plg_task_updatesentinel';

    /** Desired run time in the site's local time zone. */
    private const LOCAL_TIME = '07:00';

    public function preflight(string $type, $parent): bool
    {
        if (version_compare(PHP_VERSION, '8.1', '<')) {
            Factory::getApplication()->enqueueMessage(
                $this->msg('PLG_TASK_UPDATESENTINEL_PHP_TOO_OLD', 'Update Sentinel requires PHP 8.1 or newer.'),
                'error'
            );

            return false;
        }

        return true;
    }

    public function postflight(string $type, $parent): bool
    {
        if (!\in_array($type, ['install', 'update', 'discover_install'], true)) {
            return true;
        }

        $app = Factory::getApplication();
        $db  = Factory::getContainer()->get(DatabaseInterface::class);

        $this->loadLanguage();

        // 1. Enable the plugin
        $q = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('task'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('updatesentinel'));
        $db->setQuery($q)->execute();

        // 2. Scheduled task
        try {
            $this->ensureTask($db);
        } catch (\Throwable $e) {
            $app->enqueueMessage($this->msg(
                'PLG_TASK_UPDATESENTINEL_INSTALL_TASK_FAILED',
                'The scheduled task could not be created: %s - please create it manually under System → Scheduled Tasks → New (type "Update Sentinel: check for updates").',
                $e->getMessage()
            ), 'warning');
        }

        // 3. Explain how the scheduler must be triggered (settings are left untouched)
        if ($type !== 'update') {
            $app->enqueueMessage($this->msg(
                'PLG_TASK_UPDATESENTINEL_INSTALL_SCHEDULER_HINT',
                '<strong>Important: Joomla only runs scheduled tasks when its scheduler is triggered.</strong> '
                . 'Set up a server cron job, either via CLI: <code>php /path/to/joomla/cli/joomla.php scheduler:run</code>, '
                . 'or enable the Web Cron under System → Scheduled Tasks → Options and call the URL shown there.'
            ), 'info');
        }

        return true;
    }

    public function uninstall($parent): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $this->loadLanguage();

        try {
            // Only tasks of our own routine are removed
            $q    = $db->createQuery()
                ->select($db->quoteName(['id', 'asset_id']))
                ->from($db->quoteName('#__scheduler_tasks'))
                ->where($db->quoteName('type') . ' = ' . $db->quote(self::ROUTINE));
            $rows = $db->setQuery($q)->loadObjectList();

            foreach ($rows as $row) {
                if ((int) $row->asset_id > 0) {
                    $db->setQuery(
                        $db->createQuery()->delete($db->quoteName('#__assets'))->where($db->quoteName('id') . ' = ' . (int) $row->asset_id)
                    )->execute();
                }

                $db->setQuery(
                    $db->createQuery()->delete($db->quoteName('#__scheduler_tasks'))->where($db->quoteName('id') . ' = ' . (int) $row->id)
                )->execute();
            }
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(
                $this->msg('PLG_TASK_UPDATESENTINEL_UNINSTALL_TASK_FAILED', 'The scheduled task could not be removed: %s', $e->getMessage()),
                'warning'
            );
        }

        Factory::getApplication()->enqueueMessage(
            $this->msg('PLG_TASK_UPDATESENTINEL_UNINSTALL_DONE', 'Update Sentinel and its scheduled task(s) have been removed.'),
            'message'
        );

        return true;
    }

    /**
     * Loads the plugin's .sys language file (installed by the child plugin before the package postflight).
     */
    private function loadLanguage(): void
    {
        try {
            $lang = Factory::getApplication()->getLanguage();
            $lang->load(self::EXTENSION . '.sys', JPATH_ADMINISTRATOR)
                || $lang->load(self::EXTENSION . '.sys', JPATH_PLUGINS . '/task/updatesentinel');
        } catch (\Throwable) {
            // English fallback texts are used
        }
    }

    /**
     * Translated message with an English fallback if the language key is not available.
     */
    private function msg(string $key, string $fallback, ...$args): string
    {
        $text = $fallback;

        try {
            $lang = Factory::getApplication()->getLanguage();

            if ($lang->hasKey($key)) {
                $text = $lang->_($key);
            }
        } catch (\Throwable) {
            // keep the fallback
        }

        return $args ? vsprintf($text, $args) : $text;
    }

    /**
     * 07:00 site time as UTC time "HH:MM" (as of today, i.e. with today's daylight saving state).
     */
    private function utcExecTime(): string
    {
        $tz = (string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC';

        try {
            $local = new \DateTime('today ' . self::LOCAL_TIME, new \DateTimeZone($tz));
        } catch (\Throwable) {
            return self::LOCAL_TIME;
        }

        return $local->setTimezone(new \DateTimeZone('UTC'))->format('H:i');
    }

    private function ensureTask(DatabaseInterface $db): void
    {
        $q = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote(self::ROUTINE))
            ->where($db->quoteName('state') . ' >= 0');

        if ((int) $db->setQuery($q)->loadResult() > 0) {
            return;
        }

        $app = Factory::getApplication();
        $app->getLanguage()->load('com_scheduler', JPATH_ADMINISTRATOR);

        $siteUrl = '';

        try {
            $siteUrl = Uri::root();
        } catch (\Throwable) {
            // stays empty
        }

        if ($siteUrl === '' || str_contains($siteUrl, 'joomla.invalid')) {
            $siteUrl = '';
        }

        $execTime = $this->utcExecTime();

        /** @var \Joomla\Component\Scheduler\Administrator\Model\TaskModel $model */
        $model = $app->bootComponent('com_scheduler')->getMVCFactory()->createModel('Task', 'Administrator', ['ignore_request' => true]);

        $data = [
            'id'              => 0,
            'title'           => 'Update Sentinel',
            'type'            => self::ROUTINE,
            'state'           => 1,
            'execution_rules' => [
                'rule-type'     => 'interval-days',
                'interval-days' => '1',
                'exec-day'      => gmdate('d'),
                'exec-time'     => $execTime,
            ],
            'params'          => [
                'individual_log'      => false,
                'log_file'            => '',
                'notifications'       => [
                    'success_mail'       => '0',
                    'failure_mail'       => '1',
                    'fatal_failure_mail' => '1',
                    'orphan_mail'        => '1',
                ],
                'recipients'          => (string) $app->get('mailfrom', ''),
                'excluded_extensions' => [],
                'excluded_versions'   => '',
                'send_when_current'   => 0,
                'subject_prefix'      => '',
                'site_url'            => $siteUrl,
                'mail_language'       => '',
                'high_priority'       => 0,
                'signature'           => '',
            ],
            'note'            => $this->msg(
                'PLG_TASK_UPDATESENTINEL_INSTALL_TASK_NOTE',
                'Created by Update Sentinel: daily at %1$s site time (= %2$s UTC; the field "Execution time" is in UTC). Sends reminders by e-mail as long as updates are pending.',
                self::LOCAL_TIME,
                $execTime
            ),
        ];

        if (!$model->save($data)) {
            throw new \RuntimeException('TaskModel::save() failed: ' . implode(' ', (array) $model->getErrors()));
        }

        $app->enqueueMessage($this->msg(
            'PLG_TASK_UPDATESENTINEL_INSTALL_TASK_CREATED',
            'Scheduled task "Update Sentinel" created: daily at %1$s site time (%2$s UTC), e-mail to %3$s. It can be changed under System → Scheduled Tasks.',
            self::LOCAL_TIME,
            $execTime,
            (string) $app->get('mailfrom', '') ?: '-'
        ), 'message');
    }
}
