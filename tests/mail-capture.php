<?php

/**
 * Update Sentinel - local "sendmail" replacement for the test site: writes every mail to an .eml file
 * instead of sending it. Called by sendmail.bat / sendmail.sh (Joomla: Mailer = Sendmail, path = that script).
 * Output folder: tests/mails next to this file (can be changed with the environment variable US_MAIL_DIR).
 *
 * @package    Update Sentinel
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

$dir = getenv('US_MAIL_DIR') ?: __DIR__ . '/mails';

if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$raw  = stream_get_contents(STDIN);
$file = $dir . '/' . date('Ymd-His') . '-' . substr(md5((string) $raw . microtime()), 0, 6) . '.eml';
file_put_contents($file, 'X-Captured-Args: ' . implode(' ', array_slice($argv, 1)) . "\r\n" . $raw);

exit(0);
