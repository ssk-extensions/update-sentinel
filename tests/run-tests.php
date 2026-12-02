<?php

/**
 * Update Sentinel - integration tests against a LOCAL Joomla test site.
 *
 * Requirements (local only, never run this against a live site):
 *   - a Joomla 5/6 test site with Update Sentinel installed and one task of type "updatesentinel.check"
 *   - update sites pointing to a local fake update server (see fake-updates/make.php):
 *       one site for the Joomla core (core.xml), one for the package (pkg_updatesentinel.xml),
 *       one deliberately broken site (unreachable URL)
 *   - Joomla mailer = Sendmail with the path set to tests/sendmail.bat (Windows) or tests/sendmail.sh,
 *     so mails end up as .eml files in tests/mails
 *   - Web Cron of the scheduler enabled (case 5)
 *
 * All settings come from environment variables (defaults in brackets):
 *   US_SITE (C:/laragon/www/us-test), US_SITE_URL (http://localhost/us-test/), US_PHP (PHP_BINARY),
 *   US_DB_HOST (localhost), US_DB_USER (root), US_DB_PASS (empty), US_DB_NAME (us_test), US_DB_PREFIX (jos_),
 *   US_TASK_ID (1), US_CORE_ID (extension_id of files_joomla), US_SITE_CORE / US_SITE_PKG / US_SITE_BROKEN
 *   (update_site_id of the three update sites), US_BROKEN_NAME (name of the broken update site).
 *
 * Usage:  php tests/run-tests.php
 *
 * @package    Update Sentinel
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

declare(strict_types=1);

function env(string $name, string $default): string
{
    $v = getenv($name);

    return $v === false || $v === '' ? $default : $v;
}

define('SITE', env('US_SITE', 'C:/laragon/www/us-test'));
define('SITE_URL', rtrim(env('US_SITE_URL', 'http://localhost/us-test/'), '/') . '/');
define('PHP', env('US_PHP', PHP_BINARY));
define('P', env('US_DB_PREFIX', 'jos_'));
define('TASK_ID', (int) env('US_TASK_ID', '1'));
define('SITE_CORE', (int) env('US_SITE_CORE', '1'));
define('SITE_PKG', (int) env('US_SITE_PKG', '2'));
define('SITE_BROKEN', (int) env('US_SITE_BROKEN', '3'));
define('BROKEN_NAME', env('US_BROKEN_NAME', 'Broken test server'));

$mailDir = env('US_MAIL_DIR', __DIR__ . '/mails');
$logFile = SITE . '/administrator/logs/joomla_scheduler.php';
$db      = new mysqli(env('US_DB_HOST', 'localhost'), env('US_DB_USER', 'root'), env('US_DB_PASS', ''), env('US_DB_NAME', 'us_test'));
$db->set_charset('utf8mb4');

$coreId = (int) env('US_CORE_ID', '0');

if ($coreId === 0) {
    $coreId = (int) $db->query("SELECT extension_id FROM " . P . "extensions WHERE type='file' AND element='joomla'")->fetch_row()[0];
}

define('CORE_ID', $coreId);

$results = [];

function q(string $sql): void
{
    global $db;
    $db->query($sql) or throw new RuntimeException($db->error . ' in ' . $sql);
}

function setXml(string $core, string $pkg): void
{
    exec('"' . PHP . '" "' . __DIR__ . '/fake-updates/make.php" "' . SITE . '/us-fake-updates" ' . $core . ' ' . $pkg);
}

function setParams(array $over): void
{
    global $db;
    $p = array_merge([
        'individual_log'      => false,
        'log_file'            => '',
        'notifications'       => ['success_mail' => '0', 'failure_mail' => '1', 'fatal_failure_mail' => '1', 'orphan_mail' => '1'],
        'recipients'          => 'first@example.invalid, second@example.invalid',
        'excluded_extensions' => [],
        'excluded_versions'   => '',
        'send_when_current'   => 0,
        'subject_prefix'      => '[Test]',
        'site_url'            => SITE_URL,
        'mail_language'       => 'en-GB',
        'high_priority'       => 0,
        'signature'           => '',
    ], $over);
    $json = $db->real_escape_string(json_encode($p, JSON_UNESCAPED_UNICODE));
    q('UPDATE ' . P . "scheduler_tasks SET params='$json', state=1, locked=NULL WHERE id=" . TASK_ID);
}

function mails(): array
{
    global $mailDir;

    return glob($mailDir . '/*.eml') ?: [];
}

function clearMails(): void
{
    foreach (mails() as $f) {
        unlink($f);
    }
}

/** Runs the task via the CLI, returns [output, new log lines, new mails, last_exit_code]. */
function runCli(): array
{
    global $logFile, $db;
    clearstatcache();
    $before = is_file($logFile) ? filesize($logFile) : 0;
    $out    = [];
    $cd     = PHP_OS_FAMILY === 'Windows' ? 'cd /d ' : 'cd ';
    exec($cd . '"' . SITE . '" && "' . PHP . '" cli/joomla.php scheduler:run --id=' . TASK_ID . ' 2>&1', $out);
    clearstatcache();
    $log  = is_file($logFile) ? substr((string) file_get_contents($logFile), $before) : '';
    $code = (int) $db->query('SELECT last_exit_code FROM ' . P . 'scheduler_tasks WHERE id=' . TASK_ID)->fetch_row()[0];

    return [implode("\n", $out), trim($log), mails(), $code];
}

/** Decodes a mail file: subject, recipients, raw headers, text and HTML part. */
function parseMail(string $file): array
{
    // Windows popen tends to turn \r\n into \r\r\n - normalise
    $raw = preg_replace("/\r*\n/", "\n", (string) file_get_contents($file));
    [$head, $body] = preg_split("/\r?\n\r?\n/", $raw, 2) + [1 => ''];
    $head = preg_replace("/\r?\n[ \t]+/", ' ', $head);
    preg_match('/^Subject: (.*)$/mi', $head, $s);
    preg_match('/^To: (.*)$/mi', $head, $t);
    preg_match('/boundary="([^"]+)"/i', $raw, $b);
    $parts = [];

    if ($b) {
        foreach (explode('--' . $b[1], $body) as $part) {
            if (!preg_match('/Content-Type: (text\/(plain|html))/i', $part, $ct)) {
                continue;
            }

            [$ph, $pb] = preg_split("/\r?\n\r?\n/", ltrim($part), 2) + [1 => ''];

            if (stripos($ph, 'base64') !== false) {
                $pb = base64_decode($pb);
            } elseif (stripos($ph, 'quoted-printable') !== false) {
                $pb = quoted_printable_decode($pb);
            }

            $parts[strtolower($ct[2])] = $pb;
        }
    }

    return [
        'subject' => iconv_mime_decode($s[1] ?? '', 0, 'UTF-8'),
        'to'      => $t[1] ?? '',
        'head'    => $head,
        'text'    => $parts['plain'] ?? '',
        'html'    => $parts['html'] ?? '',
    ];
}

function check(string $case, bool $ok, string $evidence): void
{
    global $results;
    $results[] = [$case, $ok];
    echo ($ok ? '[OK]   ' : '[FAIL] ') . $case . "\n" . preg_replace('/^/m', '       ', $evidence) . "\n\n";
}

function logLines(string $log): string
{
    // Only the plugin's lines - keep it short
    $lines = array_filter(explode("\n", $log), static fn ($l) => preg_match('/Check finished|Pending:|Excluded:|Warning|Mail |No pending|Error|exit code|Task> /u', $l));

    return implode("\n", array_map(static fn ($l) => preg_replace('/^\S+\s+\S+\s+/', '', $l), $lines));
}

// ---------------------------------------------------------------------------------------------
// Base state: core, package and broken update site enabled, everything else disabled
q('UPDATE ' . P . 'update_sites SET enabled=0');
q('UPDATE ' . P . 'update_sites SET enabled=1, last_check_timestamp=0 WHERE update_site_id IN (' . SITE_CORE . ',' . SITE_PKG . ',' . SITE_BROKEN . ')');
q('DELETE FROM ' . P . 'updates');
clearMails();

// Case 1: updates pending -> mail
setXml('6.2.1', '1.0.1');
setParams([]);
[$out, $log, $m, $code] = runCli();
$mail = $m ? parseMail($m[0]) : null;
check(
    'Case 1: updates pending (Joomla 6.2.0->6.2.1, package 1.0.0->1.0.1, one broken update site) -> 1 mail, no signature, no priority header',
    count($m) === 1 && $code === 0
        && str_contains($mail['text'], '6.2.0 -> 6.2.1') && str_contains($mail['text'], '1.0.0 -> 1.0.1')
        && str_contains($mail['text'], BROKEN_NAME) && str_contains($mail['html'], 'option=com_joomlaupdate')
        && str_contains($mail['html'], 'option=com_installer&amp;view=update')
        && !str_contains($mail['text'], "\n-- \n") && stripos($mail['head'], 'Importance: High') === false,
    "Exit code: $code, mails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}\nTo: {$mail['to']}" : '') . "\nLog:\n" . logLines($log)
);

if ($mail) {
    copy($m[0], __DIR__ . '/example-mail-case1.eml');
    file_put_contents(__DIR__ . '/example-mail-case1.html', $mail['html']);
    file_put_contents(__DIR__ . '/example-mail-case1.txt', $mail['text']);
}

clearMails();

// Case 1b: signature, German mail language and high priority
setParams(['signature' => "Jane Doe\nWeb team <web@example.invalid>", 'mail_language' => 'de-DE', 'high_priority' => 1]);
[$out, $log, $m, $code] = runCli();
$mail = $m ? parseMail($m[0]) : null;
check(
    'Case 1b: options signature + mail language de-DE + high priority -> German mail with escaped signature and priority headers',
    count($m) === 1 && str_contains($mail['subject'], 'warten auf Installation')
        && str_contains($mail['text'], "Jane Doe\nWeb team <web@example.invalid>")
        && str_contains($mail['html'], 'Jane Doe<br>') && str_contains($mail['html'], '&lt;web@example.invalid&gt;')
        && stripos($mail['head'], 'Importance: High') !== false,
    "Exit code: $code, mails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}" : '') . "\nLog:\n" . logLines($log)
);
clearMails();

// Case 1c: mail language without a translation of this plugin -> English fallback
setParams(['mail_language' => 'fr-FR']);
[$out, $log, $m, $code] = runCli();
$mail = $m ? parseMail($m[0]) : null;
check(
    'Case 1c: mail language fr-FR (no plugin translation) -> English mail',
    count($m) === 1 && str_contains($mail['subject'], 'updates waiting to be installed'),
    "Exit code: $code, mails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}" : '') . "\nLog:\n" . logLines($log)
);
clearMails();

// Case 2: everything excluded -> no mail
setParams(['excluded_extensions' => ['core', 'package:pkg_updatesentinel::0']]);
[$out, $log, $m, $code] = runCli();
check(
    'Case 2a: all updates excluded via "Excluded extensions" -> no mail',
    count($m) === 0 && $code === 0 && str_contains($log, '2 excluded, 0 reported'),
    "Exit code: $code, mails: " . count($m) . "\nLog:\n" . logLines($log)
);
clearMails();

setParams(['excluded_extensions' => ['core'], 'excluded_versions' => "# test note\npkg_updatesentinel:1.0.1"]);
[$out, $log, $m, $code] = runCli();
check(
    'Case 2b: core excluded as extension + package via "identifier:version" -> no mail',
    count($m) === 0 && $code === 0 && str_contains($log, '2 excluded, 0 reported'),
    "Exit code: $code, mails: " . count($m) . "\nLog:\n" . logLines($log)
);
clearMails();

// Case 2c: a version exclusion only applies to exactly that version
setXml('6.2.1', '1.0.2');
[$out, $log, $m, $code] = runCli();
$mail = $m ? parseMail($m[0]) : null;
check(
    'Case 2c: same exclusions, but the package is now 1.0.2 (newer version) -> mail again, package only',
    count($m) === 1 && str_contains($mail['text'], '1.0.0 -> 1.0.2') && !str_contains($mail['text'], '6.2.1'),
    "Exit code: $code, mails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}" : '') . "\nLog:\n" . logLines($log)
);
clearMails();

// Case 3: nothing pending -> no mail
setXml('6.2.0', '1.0.0');
setParams([]);
[$out, $log, $m, $code] = runCli();
check(
    'Case 3a: no updates pending (servers report the installed versions) -> no mail',
    count($m) === 0 && $code === 0 && str_contains($log, 'No pending updates'),
    "Exit code: $code, mails: " . count($m) . "\nLog:\n" . logLines($log)
);
clearMails();

setParams(['send_when_current' => 1, 'high_priority' => 1]);
[$out, $log, $m, $code] = runCli();
$mail = $m ? parseMail($m[0]) : null;
check(
    'Case 3b: no updates, but "Also send e-mail when everything is up to date" = Yes -> 1 mail "All up to date" without priority header',
    count($m) === 1 && str_contains($mail['subject'], 'All up to date') && stripos($mail['head'], 'Importance: High') === false,
    "Exit code: $code, mails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}" : '') . "\nLog:\n" . logLines($log)
);
clearMails();

// Case 4: core detection directly from #__updates (as com_joomlaupdate stores it), core update site disabled
// - a row with the installed version 6.2.0 (created by com_joomlaupdate for "Reinstall") must NOT be reported
// - a row with 6.3.0 must be reported
setParams([]);
q('UPDATE ' . P . 'update_sites SET enabled=0 WHERE update_site_id=' . SITE_CORE);
q('DELETE FROM ' . P . 'updates');
q('INSERT INTO ' . P . "updates (update_site_id, extension_id, name, description, element, type, folder, client_id, version, data, detailsurl, infourl, changelogurl, extra_query)
   VALUES (" . SITE_CORE . ", " . CORE_ID . ", 'Joomla', '', 'joomla', 'file', '', 0, '6.2.0', '', 'https://update.joomla.org/cms/', '', NULL, '')");
[$out, $log, $m, $code] = runCli();
check(
    'Case 4a: core row with the installed version (6.2.0, "Reinstall" entry) -> no update, no mail',
    count($m) === 0 && str_contains($log, 'No pending updates'),
    "Exit code: $code, mails: " . count($m) . "\nLog:\n" . logLines($log)
);
clearMails();

q('INSERT INTO ' . P . "updates (update_site_id, extension_id, name, description, element, type, folder, client_id, version, data, detailsurl, infourl, changelogurl, extra_query)
   VALUES (" . SITE_CORE . ", " . CORE_ID . ", 'Joomla', '', 'joomla', 'file', '', 0, '6.3.0', '', 'https://update.joomla.org/cms/', 'https://www.joomla.org/', NULL, '')");
[$out, $log, $m, $code] = runCli();
$mail = $m ? parseMail($m[0]) : null;
check(
    'Case 4b: core row 6.3.0 in #__updates (extension_id = files_joomla) -> mail with Joomla 6.2.0 -> 6.3.0 and link to com_joomlaupdate',
    count($m) === 1 && str_contains($mail['text'], 'Joomla CMS (Joomla itself)') && str_contains($mail['text'], '6.2.0 -> 6.3.0')
        && str_contains($mail['text'], 'option=com_joomlaupdate') && substr_count($mail['text'], ' -> ') === 1,
    "Exit code: $code, mails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}" : '') . "\nLog:\n" . logLines($log)
);
clearMails();
q('UPDATE ' . P . 'update_sites SET enabled=1 WHERE update_site_id=' . SITE_CORE);
q('DELETE FROM ' . P . 'updates');

// Case 5: run via the web cron, task made due
setXml('6.2.1', '1.0.1');
setParams(['site_url' => '']);
q('UPDATE ' . P . 'scheduler_tasks SET next_execution = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=' . TASK_ID);
q('UPDATE ' . P . 'scheduler_tasks SET next_execution = UTC_TIMESTAMP() + INTERVAL 30 DAY WHERE id<>' . TASK_ID);
$params = json_decode((string) $db->query('SELECT params FROM ' . P . "extensions WHERE element='com_scheduler'")->fetch_row()[0], true);
$key    = $params['webcron']['key'] ?? '';
clearstatcache();
$before = filesize($logFile);
$resp   = (string) @file_get_contents(SITE_URL . 'index.php?option=com_ajax&plugin=RunSchedulerWebcron&group=system&format=json&hash=' . rawurlencode($key));
clearstatcache();
$log  = substr((string) file_get_contents($logFile), $before);
$m    = mails();
$mail = $m ? parseMail($m[0]) : null;
$row  = $db->query('SELECT last_exit_code, next_execution, last_execution FROM ' . P . 'scheduler_tasks WHERE id=' . TASK_ID)->fetch_assoc();
check(
    'Case 5: web cron call (com_ajax RunSchedulerWebcron) starts the due task -> mail, links built from the real site address',
    count($m) === 1 && str_contains($mail['text'], SITE_URL . 'administrator/index.php?option=com_installer&view=update'),
    'Response: ' . substr($resp, 0, 120) . "\nMails: " . count($m) . ($mail ? "\nSubject: {$mail['subject']}" : '')
        . "\nnext run (UTC): {$row['next_execution']}, last: {$row['last_execution']}, exit code: {$row['last_exit_code']}\nLog:\n" . logLines($log)
);
clearMails();

// Clean up: fake updates back to "up to date", test parameters reset
setXml('6.2.0', '1.0.0');
setParams([]);
q('DELETE FROM ' . P . 'updates');

$ok = count(array_filter($results, static fn ($r) => $r[1]));
echo "Result: $ok of " . count($results) . " cases OK\n";
exit($ok === count($results) ? 0 : 1);
