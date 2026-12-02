<?php

/**
 * Update Sentinel - builds the installable package dist/pkg_updatesentinel-<version>.zip
 * Usage:  php build.php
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

$root = __DIR__;
$src  = $root . '/src';
$dist = $root . '/dist';

if (!is_dir($dist)) {
    mkdir($dist, 0777, true);
}

$xml     = simplexml_load_file($src . '/pkg_updatesentinel.xml');
$version = (string) $xml->version;

function zipDir(string $dir, string $target): void
{
    @unlink($target);
    $zip = new ZipArchive();

    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot create ' . $target);
    }

    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    foreach ($it as $file) {
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
        $zip->addFile($file->getPathname(), $rel);
    }

    $zip->close();
}

$tmp = $dist . '/_build';
@mkdir($tmp, 0777, true);

zipDir($src . '/plg_task_updatesentinel', $tmp . '/plg_task_updatesentinel.zip');
copy($src . '/pkg_updatesentinel.xml', $tmp . '/pkg_updatesentinel.xml');
copy($src . '/script.php', $tmp . '/script.php');
copy($root . '/LICENSE.txt', $tmp . '/LICENSE.txt');

$out = $dist . '/pkg_updatesentinel-' . $version . '.zip';
zipDir($tmp, $out);

foreach (glob($tmp . '/*') as $f) {
    unlink($f);
}

rmdir($tmp);

echo 'Package built: ' . $out . ' (' . number_format(filesize($out) / 1024, 1) . " KB)\n";
