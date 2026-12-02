<?php

/**
 * Update Sentinel - task plugin for Joomla's scheduled tasks (com_scheduler).
 *
 * On every run:
 *   1. query all enabled update sites freshly (no cache); errors of single sites are caught
 *   2. read the pending updates from #__updates (joined with #__extensions), Joomla core included
 *   3. remove the excluded extensions / versions
 *   4. send a mail as long as something is pending (nothing otherwise - unless "send when current" is on)
 *
 * @package    Update Sentinel
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

namespace SskExtensions\Plugin\Task\Updatesentinel\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\CMS\Mail\MailerFactoryAwareTrait;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Updater\Updater;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Updatesentinel extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;
    use TaskPluginTrait;
    use MailerFactoryAwareTrait;

    /**
     * Language factory for the mail language. Joomla 5.4 has no LanguageFactoryAwareTrait (only Joomla 6),
     * so the factory is kept here; the interface itself exists since Joomla 4.
     */
    private ?LanguageFactoryInterface $languageFactory = null;

    public function setLanguageFactory(LanguageFactoryInterface $factory): void
    {
        $this->languageFactory = $factory;
    }

    private function getLanguageFactory(): LanguageFactoryInterface
    {
        return $this->languageFactory ?? Factory::getContainer()->get(LanguageFactoryInterface::class);
    }

    /** Key for "Joomla core" in the exclusion list. */
    public const CORE_KEY = 'core';

    /** Name of the plugin's language file. */
    private const EXTENSION = 'plg_task_updatesentinel';

    /** Language used when the chosen mail language has no language file of this plugin. */
    private const FALLBACK_LANGUAGE = 'en-GB';

    private const TASKS_MAP = [
        'updatesentinel.check' => [
            'langConstPrefix' => 'PLG_TASK_UPDATESENTINEL_CHECK',
            'method'          => 'checkUpdates',
            'form'            => 'updatesentinel',
        ],
    ];

    protected $autoloadLanguage = true;

    /** Language object used for the mail. */
    private ?Language $mailLang = null;

    /** Language tag actually used for the mail. */
    private string $mailTag = self::FALLBACK_LANGUAGE;

    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Stable identifier of an extension (independent of the extension_id).
     */
    public static function extensionKey(string $type, string $element, ?string $folder, int $clientId): string
    {
        if ($type === 'file' && $element === 'joomla') {
            return self::CORE_KEY;
        }

        return strtolower($type . ':' . $element . ':' . (string) $folder . ':' . $clientId);
    }

    /**
     * Human readable type name (from the plugin's language file).
     */
    public static function typeLabel(string $type, ?Language $lang = null): string
    {
        $key = 'PLG_TASK_UPDATESENTINEL_TYPE_' . strtoupper($type);

        $text = $lang ? $lang->_($key) : Text::_($key);

        return $text === $key ? $type : $text;
    }

    /**
     * Loads the .sys language file of an extension so that its name can be shown translated.
     */
    public static function loadExtensionLanguage(Language $lang, object $row): void
    {
        $element  = (string) $row->element;
        $folder   = (string) ($row->folder ?? '');
        $clientId = (int) ($row->client_id ?? 1);
        $base     = $clientId === 0 ? JPATH_SITE : JPATH_ADMINISTRATOR;

        switch ($row->type) {
            case 'component':
                $lang->load($element . '.sys', JPATH_ADMINISTRATOR) || $lang->load($element . '.sys', JPATH_ADMINISTRATOR . '/components/' . $element);
                break;
            case 'plugin':
                $ext = 'plg_' . $folder . '_' . $element;
                $lang->load($ext . '.sys', JPATH_ADMINISTRATOR) || $lang->load($ext . '.sys', JPATH_PLUGINS . '/' . $folder . '/' . $element);
                break;
            case 'module':
                $lang->load($element . '.sys', $base) || $lang->load($element . '.sys', $base . '/modules/' . $element);
                break;
            case 'template':
                $lang->load('tpl_' . $element . '.sys', $base) || $lang->load('tpl_' . $element . '.sys', $base . '/templates/' . $element);
                break;
            case 'package':
                $lang->load($element . '.sys', JPATH_SITE);
                break;
            case 'library':
                $lang->load('lib_' . $element . '.sys', JPATH_SITE);
                break;
            case 'file':
                $lang->load('files_' . $element . '.sys', JPATH_SITE);
                break;
        }
    }

    /**
     * The routine "Update Sentinel: check for updates".
     */
    private function checkUpdates(ExecuteTaskEvent $event): int
    {
        $params = new Registry($event->getArgument('params') ?? []);

        try {
            $recipients = $this->getRecipients((string) $params->get('recipients', ''));

            if (!$recipients) {
                $this->logTask('No valid e-mail recipient configured (and no sender address in the Global Configuration) - aborting.', 'error');

                return Status::KNOCKOUT;
            }

            // 1. Query the update sites freshly
            $warnings = $this->refreshUpdateInformation();

            // 2. Read the pending updates
            $pending = $this->getPendingUpdates();

            // 3. Exclusions
            $excludedExtensions = array_map('strtolower', array_map('trim', (array) $params->get('excluded_extensions', [])));
            $excludedVersions   = $this->parseExcludedVersions((string) $params->get('excluded_versions', ''));
            $updates            = [];
            $skipped            = [];

            foreach ($pending as $u) {
                if (\in_array($u['key'], $excludedExtensions, true)
                    || isset($excludedVersions[strtolower($u['element']) . ':' . strtolower($u['newVersion'])])
                ) {
                    $skipped[] = $u;
                    continue;
                }

                $updates[] = $u;
            }

            $this->logTask(\sprintf(
                'Check finished: %d pending update(s), %d excluded, %d reported. Warnings: %d.',
                \count($pending),
                \count($skipped),
                \count($updates),
                \count($warnings)
            ));

            foreach ($updates as $u) {
                $this->logTask(\sprintf('Pending: %s (%s) %s -> %s', $u['name'], $u['type'], $u['installedVersion'], $u['newVersion']));
            }

            foreach ($skipped as $u) {
                $this->logTask(\sprintf('Excluded: %s (%s) %s -> %s', $u['name'], $u['type'], $u['installedVersion'], $u['newVersion']));
            }

            foreach ($warnings as $w) {
                $this->logTask('Warning: ' . $w, 'warning');
            }

            // 4. Mail - only if something is pending (or explicitly requested)
            if (!$updates && !(int) $params->get('send_when_current', 0)) {
                $this->logTask('No pending updates - no mail sent.');

                return Status::OK;
            }

            $this->sendMail($recipients, $updates, $skipped, $warnings, $params);

            $this->logTask('Mail (' . $this->mailTag . ') sent to: ' . implode(', ', $recipients));

            return Status::OK;
        } catch (MailDisabledException $e) {
            $this->logTask('Mail could not be sent - mail delivery is disabled in the Global Configuration: ' . $e->getMessage(), 'error');

            return Status::KNOCKOUT;
        } catch (\Throwable $e) {
            $this->logTask('Error: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'error');

            return Status::KNOCKOUT;
        }
    }

    /**
     * Recipients from the comma separated list; empty = the site's sender address.
     *
     * @return string[]
     */
    private function getRecipients(string $raw): array
    {
        $list = [];

        foreach (preg_split('/[,;\s]+/', $raw) ?: [] as $addr) {
            $addr = trim($addr);

            if ($addr !== '' && MailHelper::isEmailAddress($addr)) {
                $list[strtolower($addr)] = $addr;
            } elseif ($addr !== '') {
                $this->logTask('Invalid e-mail address skipped: ' . $addr, 'warning');
            }
        }

        if (!$list) {
            $from = (string) $this->getApplication()->get('mailfrom', '');

            if ($from !== '' && MailHelper::isEmailAddress($from)) {
                $list[strtolower($from)] = $from;
            }
        }

        return array_values($list);
    }

    /**
     * One "element:version" per line.
     *
     * @return array<string, true>
     */
    private function parseExcludedVersions(string $raw): array
    {
        $out = [];

        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, ':')) {
                continue;
            }

            [$element, $version] = array_map('trim', explode(':', $line, 2));

            if ($element !== '' && $version !== '') {
                $out[strtolower($element) . ':' . strtolower($version)] = true;
            }
        }

        return $out;
    }

    /**
     * Queries every enabled update site without cache. Errors of single sites do not abort the run,
     * they are collected as warnings.
     *
     * @return string[]  Warnings
     */
    private function refreshUpdateInformation(): array
    {
        $db       = $this->getDatabase();
        $app      = $this->getApplication();
        $warnings = [];

        // Collect the update sites' error messages translated (on the command line lib_joomla is not loaded otherwise)
        try {
            $app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR)
                || $app->getLanguage()->load('lib_joomla', JPATH_SITE);
        } catch (\Throwable) {
            // fall back to the language keys
        }

        $coreId = (int) (ExtensionHelper::getExtensionRecord('joomla', 'file')->extension_id ?? 0);

        // Minimum stability as configured in Joomla (extensions: com_installer, core: com_joomlaupdate)
        $extStability  = (int) ComponentHelper::getParams('com_installer')->get('minimum_stability', Updater::STABILITY_STABLE);
        $coreStability = (int) ComponentHelper::getParams('com_joomlaupdate')->get('minimum_stability', Updater::STABILITY_STABLE);

        // One related extension per enabled update site - so every site is queried on its own
        $sites = $db->setQuery(
            $db->createQuery()
                ->select([
                    $db->quoteName('s.update_site_id'),
                    $db->quoteName('s.name'),
                    'MIN(' . $db->quoteName('m.extension_id') . ') AS ' . $db->quoteName('eid'),
                ])
                ->from($db->quoteName('#__update_sites', 's'))
                ->join('INNER', $db->quoteName('#__update_sites_extensions', 'm'), $db->quoteName('m.update_site_id') . ' = ' . $db->quoteName('s.update_site_id'))
                ->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('m.extension_id'))
                ->where($db->quoteName('s.enabled') . ' = 1')
                ->group([$db->quoteName('s.update_site_id'), $db->quoteName('s.name')])
        )->loadObjectList();

        $done    = [];
        $updater = Updater::getInstance();

        foreach ($sites as $site) {
            $eid = (int) $site->eid;

            if (isset($done[$eid])) {
                continue;
            }

            $done[$eid] = true;
            $before     = $this->flatMessages();

            try {
                $updater->findUpdates([$eid], 0, $eid === $coreId ? $coreStability : $extStability);
            } catch (\Throwable $e) {
                $warnings[] = \sprintf('Update site "%s" could not be checked: %s', $site->name, $e->getMessage());
            }

            foreach (\array_slice($this->flatMessages(), \count($before)) as $msg) {
                if (\in_array($msg['type'], ['warning', 'error'], true)) {
                    $warnings[] = trim(html_entity_decode(strip_tags($msg['message']), ENT_QUOTES, 'UTF-8'));
                }
            }
        }

        // Do not pass the messages collected while querying on to a later administrator session
        if (method_exists($app, 'getMessageQueue')) {
            try {
                $app->getMessageQueue(true);
            } catch (\Throwable) {
                // ignore
            }
        }

        return array_values(array_unique($warnings));
    }

    /**
     * Message queue in a uniform shape (web applications and the console store it differently).
     *
     * @return array<int, array{type: string, message: string}>
     */
    private function flatMessages(): array
    {
        try {
            $queue = $this->getApplication()->getMessageQueue();
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ((array) $queue as $k => $v) {
            if (\is_array($v) && isset($v['message'])) {
                $out[] = ['type' => (string) ($v['type'] ?? 'message'), 'message' => (string) $v['message']];
            } elseif (\is_array($v)) {
                foreach ($v as $m) {
                    $out[] = ['type' => (string) $k, 'message' => (string) $m];
                }
            }
        }

        return $out;
    }

    /**
     * Pending updates from #__updates, joined with #__extensions. Only real newer versions,
     * the highest one per extension.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getPendingUpdates(): array
    {
        $db = $this->getDatabase();

        $rows = $db->setQuery(
            $db->createQuery()
                ->select([
                    $db->quoteName('u.update_id'),
                    $db->quoteName('u.extension_id'),
                    $db->quoteName('u.name', 'update_name'),
                    $db->quoteName('u.version', 'new_version'),
                    $db->quoteName('u.infourl'),
                    $db->quoteName('e.name'),
                    $db->quoteName('e.type'),
                    $db->quoteName('e.element'),
                    $db->quoteName('e.folder'),
                    $db->quoteName('e.client_id'),
                    $db->quoteName('e.manifest_cache'),
                ])
                ->from($db->quoteName('#__updates', 'u'))
                ->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('u.extension_id'))
                ->where($db->quoteName('u.extension_id') . ' > 0')
        )->loadObjectList();

        $lang   = $this->getApplication()->getLanguage();
        $result = [];

        foreach ($rows as $row) {
            $key    = self::extensionKey((string) $row->type, (string) $row->element, (string) $row->folder, (int) $row->client_id);
            $isCore = $key === self::CORE_KEY;

            if ($isCore) {
                $installed = JVERSION;
            } else {
                $manifest  = json_decode((string) $row->manifest_cache, true) ?: [];
                $installed = (string) ($manifest['version'] ?? '');
            }

            $new = trim((string) $row->new_version);

            // com_joomlaupdate also stores the installed version itself (for "Reinstall") - that is not an update
            if ($new === '' || ($installed !== '' && version_compare($new, $installed, '<='))) {
                continue;
            }

            $eid = (int) $row->extension_id;

            if (isset($result[$eid]) && version_compare($result[$eid]['newVersion'], $new, '>=')) {
                continue;
            }

            if ($isCore) {
                $name = 'Joomla CMS';
            } else {
                self::loadExtensionLanguage($lang, $row);
                $name = trim((string) $row->update_name) !== '' ? (string) $row->update_name : Text::_((string) $row->name);
            }

            $result[$eid] = [
                'extensionId'      => $eid,
                'key'              => $key,
                'isCore'           => $isCore,
                'name'             => $name,
                'type'             => $isCore ? 'core' : (string) $row->type,
                'element'          => (string) $row->element,
                'installedVersion' => $installed !== '' ? $installed : '?',
                'newVersion'       => $new,
                'infoUrl'          => (string) $row->infourl,
            ];
        }

        // Joomla core first, then alphabetically
        usort($result, static function ($a, $b) {
            return [$a['isCore'] ? 0 : 1, strtolower($a['name'])] <=> [$b['isCore'] ? 0 : 1, strtolower($b['name'])];
        });

        return array_values($result);
    }

    /**
     * Address of the site (home page), with a trailing slash.
     */
    private function getSiteUrl(Registry $params): string
    {
        $url = trim((string) $params->get('site_url', ''));

        if ($url === '') {
            $url = trim((string) $this->getApplication()->get('live_site', ''));
        }

        if ($url === '') {
            try {
                $url = Uri::root();
            } catch (\Throwable) {
                $url = '';
            }
        }

        if ($url === '' || str_contains($url, 'joomla.invalid')) {
            return '';
        }

        // When called from the administrator, never point to /administrator/
        $url = preg_replace('#/administrator/?$#', '/', $url);

        return rtrim($url, '/') . '/';
    }

    private function adminLink(string $siteUrl, string $query): string
    {
        $base = $siteUrl !== '' ? $siteUrl : '/';
        $uri  = new Uri($base . 'administrator/index.php?' . $query);

        // Like Joomla itself: administrator protection plugins may append secret parameters
        try {
            $this->getApplication()->triggerEvent('onBuildAdministratorLoginURL', [&$uri]);
        } catch (\Throwable) {
            // continue without them
        }

        return $uri->toString();
    }

    /**
     * Language tag for the mail: the task option, otherwise the site's default language.
     */
    private function resolveMailLanguage(Registry $params): string
    {
        $tag = trim((string) $params->get('mail_language', ''));

        if ($tag === '') {
            try {
                $tag = (string) ComponentHelper::getParams('com_languages')->get('site', self::FALLBACK_LANGUAGE);
            } catch (\Throwable) {
                $tag = self::FALLBACK_LANGUAGE;
            }
        }

        return preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $tag) ? $tag : self::FALLBACK_LANGUAGE;
    }

    /**
     * Creates the mail language object. Falls back to en-GB when this plugin has no language file for the tag.
     */
    private function initMailLanguage(string $tag): void
    {
        $this->mailLang = null;

        foreach (array_unique([$tag, self::FALLBACK_LANGUAGE]) as $candidate) {
            try {
                $lang = $this->getLanguageFactory()->createLanguage($candidate, false);
            } catch (\Throwable) {
                continue;
            }

            $loaded = $lang->load(self::EXTENSION, JPATH_PLUGINS . '/task/updatesentinel', $candidate, true, false)
                || $lang->load(self::EXTENSION, JPATH_ADMINISTRATOR, $candidate, true, false);

            if ($loaded || $candidate === self::FALLBACK_LANGUAGE) {
                $this->mailLang = $lang;
                $this->mailTag  = $candidate;

                return;
            }
        }

        // Last resort: the application language (keys may show untranslated)
        $this->mailLang = $this->getApplication()->getLanguage();
        $this->mailTag  = $this->mailLang->getTag();
    }

    private function t(string $key, ...$args): string
    {
        if ($this->mailLang === null) {
            $this->initMailLanguage(self::FALLBACK_LANGUAGE);
        }

        $text = $this->mailLang->_($key);

        return $args ? vsprintf($text, $args) : $text;
    }

    /**
     * Builds and sends the mail (HTML + plain text).
     *
     * @param string[] $recipients
     */
    private function sendMail(array $recipients, array $updates, array $skipped, array $warnings, Registry $params): void
    {
        $this->initMailLanguage($this->resolveMailLanguage($params));

        $app       = $this->getApplication();
        $siteName  = (string) $app->get('sitename', '');
        $siteUrl   = $this->getSiteUrl($params);
        $count     = \count($updates);
        $hasCore   = (bool) array_filter($updates, static fn ($u) => $u['isCore']);
        $signature = trim(str_replace(["\r\n", "\r"], "\n", (string) $params->get('signature', '')));

        $linkInstaller = $this->adminLink($siteUrl, 'option=com_installer&view=update');
        $linkCore      = $this->adminLink($siteUrl, 'option=com_joomlaupdate');
        $linkTasks     = $this->adminLink($siteUrl, 'option=com_scheduler&view=tasks');

        $prefix = trim((string) $params->get('subject_prefix', ''));
        $prefix = $prefix !== '' ? $prefix : '[' . $siteName . ']';

        if ($count === 0) {
            $subject = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_SUBJECT_NONE');
        } elseif ($count === 1) {
            $subject = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_SUBJECT_1');
        } else {
            $subject = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_SUBJECT_N', $count);
        }

        $subject = trim($prefix . ' ' . $subject);

        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        // ---------- Plain text ----------
        $txt   = [];
        $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_HELLO');
        $txt[] = '';
        $txt[] = $count
            ? $this->t('PLG_TASK_UPDATESENTINEL_MAIL_INTRO', $siteName, $siteUrl ?: '-')
            : $this->t('PLG_TASK_UPDATESENTINEL_MAIL_INTRO_NONE', $siteName, $siteUrl ?: '-');
        $txt[] = '';

        foreach ($updates as $u) {
            $txt[] = \sprintf(
                '- %s (%s): %s -> %s   [%s: %s]',
                $u['name'],
                self::typeLabel($u['type'], $this->mailLang),
                $u['installedVersion'],
                $u['newVersion'],
                $this->t('PLG_TASK_UPDATESENTINEL_MAIL_ID'),
                $u['element'] . ':' . $u['newVersion']
            );
        }

        if ($count) {
            $txt[] = '';
            $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_HOWTO');
            $txt[] = '  ' . $this->t('PLG_TASK_UPDATESENTINEL_MAIL_LINK_INSTALLER') . ': ' . $linkInstaller;

            if ($hasCore) {
                $txt[] = '  ' . $this->t('PLG_TASK_UPDATESENTINEL_MAIL_LINK_CORE') . ': ' . $linkCore;
            }

            $txt[] = '';
            $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_REPEAT');
        }

        if ($warnings) {
            $txt[] = '';
            $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_WARNINGS');

            foreach ($warnings as $w) {
                $txt[] = '- ' . $w;
            }
        }

        if ($skipped) {
            $txt[] = '';
            $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_SKIPPED', \count($skipped));
        }

        $txt[] = '';
        $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_EXCLUDE_HINT');
        $txt[] = '  ' . $linkTasks;
        $txt[] = '';
        $txt[] = $this->t('PLG_TASK_UPDATESENTINEL_MAIL_FOOTER', $siteName);

        // Optional signature (task option, plain text)
        if ($signature !== '') {
            $txt[] = '';
            $txt[] = '-- ';
            $txt[] = $signature;
        }

        $text = implode("\n", $txt);

        // ---------- HTML ----------
        $htmlLang = strtolower(substr($this->mailTag, 0, (int) strpos($this->mailTag . '-', '-')));

        $h   = [];
        $h[] = '<!DOCTYPE html><html lang="' . $e($htmlLang) . '"><head><meta charset="utf-8"><title>' . $e($subject) . '</title></head>';
        $h[] = '<body style="margin:0;padding:16px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#222;">';
        $h[] = '<div style="max-width:680px;margin:0 auto;background:#fff;border:1px solid #d8dce3;border-radius:6px;padding:20px 24px;">';
        $h[] = '<h1 style="margin:0 0 12px;font-size:20px;color:#1d3c5c;">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_TITLE')) . '</h1>';
        $h[] = '<p>' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_HELLO')) . '</p>';

        $siteLink = $siteUrl !== '' ? '<a href="' . $e($siteUrl) . '">' . $e($siteUrl) . '</a>' : '-';
        $introKey = $count ? 'PLG_TASK_UPDATESENTINEL_MAIL_INTRO' : 'PLG_TASK_UPDATESENTINEL_MAIL_INTRO_NONE';
        $h[]      = '<p>' . \sprintf($e($this->t($introKey, '%s', '%s')), '<strong>' . $e($siteName) . '</strong>', $siteLink) . '</p>';

        if ($count) {
            $h[] = '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;font-size:14px;">';
            $h[] = '<tr style="background:#1d3c5c;color:#fff;text-align:left;">'
                . '<th>' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_COL_NAME')) . '</th>'
                . '<th>' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_COL_TYPE')) . '</th>'
                . '<th>' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_COL_VERSION')) . '</th></tr>';

            foreach ($updates as $i => $u) {
                $bg   = $i % 2 ? '#f7f8fa' : '#ffffff';
                $name = $e($u['name']);

                if ($u['isCore']) {
                    $name = '<strong>' . $name . '</strong>';
                }

                $h[] = '<tr style="background:' . $bg . ';border-bottom:1px solid #eee;">'
                    . '<td>' . $name . '<br><span style="color:#888;font-size:12px;">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_ID')) . ': '
                    . $e($u['element'] . ':' . $u['newVersion']) . '</span></td>'
                    . '<td>' . $e(self::typeLabel($u['type'], $this->mailLang)) . '</td>'
                    . '<td style="white-space:nowrap;">' . $e($u['installedVersion']) . ' &rarr; <strong>' . $e($u['newVersion']) . '</strong></td></tr>';
            }

            $h[] = '</table>';
            $h[] = '<p style="margin-top:16px;">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_HOWTO')) . '</p><ul>';
            $h[] = '<li><a href="' . $e($linkInstaller) . '">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_LINK_INSTALLER')) . '</a></li>';

            if ($hasCore) {
                $h[] = '<li><a href="' . $e($linkCore) . '">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_LINK_CORE')) . '</a></li>';
            }

            $h[] = '</ul>';
            $h[] = '<p>' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_REPEAT')) . '</p>';
        }

        if ($warnings) {
            $h[] = '<div style="background:#fff6e0;border-left:4px solid #d99a00;padding:8px 12px;margin:12px 0;">';
            $h[] = '<p style="margin:0 0 6px;"><strong>' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_WARNINGS')) . '</strong></p><ul style="margin:0;">';

            foreach ($warnings as $w) {
                $h[] = '<li>' . $e($w) . '</li>';
            }

            $h[] = '</ul></div>';
        }

        if ($skipped) {
            $h[] = '<p style="color:#666;">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_SKIPPED', \count($skipped))) . '</p>';
        }

        $h[] = '<p style="color:#666;font-size:13px;border-top:1px solid #eee;padding-top:10px;">'
            . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_EXCLUDE_HINT'))
            . ' <a href="' . $e($linkTasks) . '">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_LINK_TASKS')) . '</a></p>';
        $h[] = '<p style="color:#999;font-size:12px;">' . $e($this->t('PLG_TASK_UPDATESENTINEL_MAIL_FOOTER', $siteName)) . '</p>';

        // Optional signature (task option, plain text, escaped)
        if ($signature !== '') {
            $h[] = '<p style="margin-top:18px;border-top:1px solid #eee;padding-top:10px;">' . nl2br($e($signature), false) . '</p>';
        }

        $h[] = '</div></body></html>';

        $html = implode("\n", $h);

        // ---------- Send ----------
        $mailer = $this->getMailerFactory()->createMailer();
        $mailer->CharSet = 'UTF-8';
        $mailer->addRecipient($recipients);
        $mailer->setSubject($subject);
        $mailer->isHtml(true);
        $mailer->setBody($html);
        $mailer->AltBody = $text;

        // Optionally flag the mail as urgent while updates are pending
        if ($count && (int) $params->get('high_priority', 0)) {
            $mailer->Priority = 1;
            $mailer->addCustomHeader('Importance', 'High');
            $mailer->addCustomHeader('X-MSMail-Priority', 'High');
        }

        if ($mailer->Send() !== true) {
            throw new \RuntimeException('Sending the mail failed: ' . ($mailer->ErrorInfo ?: 'unknown error'));
        }
    }
}
