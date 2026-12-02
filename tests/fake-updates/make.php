<?php

/**
 * Update Sentinel - writes the update XML files of the local fake update server used by the tests.
 * Usage: php make.php <target folder> <joomla version> <package version>
 *   e.g. php make.php /var/www/us-test/us-fake-updates 6.2.1 1.0.1   (updates available)
 *        php make.php /var/www/us-test/us-fake-updates 6.2.0 1.0.0   (everything up to date)
 * The download URLs point to a non-existing file on purpose - nothing is ever installed.
 *
 * @package    Update Sentinel
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

[$self, $dir, $coreVersion, $pkgVersion] = $argv + [null, null, '6.2.1', '1.0.1'];

if (!$dir) {
    fwrite(STDERR, "Target folder missing\n");
    exit(1);
}

$baseUrl = getenv('US_FAKE_UPDATES_URL') ?: 'http://localhost/us-test/us-fake-updates/';

@mkdir($dir, 0777, true);

$core = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
	<update>
		<name>Joomla! 6.2</name>
		<description>Joomla! 6.2 CMS (local test)</description>
		<element>joomla</element>
		<type>file</type>
		<client>site</client>
		<version>{$coreVersion}</version>
		<infourl title="Joomla!">https://www.joomla.org/</infourl>
		<downloads>
			<downloadurl type="full" format="zip">{$baseUrl}does-not-exist.zip</downloadurl>
		</downloads>
		<targetplatform name="joomla" version="6.[0123456789]" />
		<php_minimum>8.3.0</php_minimum>
		<maintainer>Local test</maintainer>
		<maintainerurl>http://localhost/</maintainerurl>
		<section>STS</section>
		<tags><tag>stable</tag></tags>
	</update>
</updates>
XML;

$pkg = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
	<update>
		<name>Update Sentinel</name>
		<description>Update Sentinel (local test)</description>
		<element>pkg_updatesentinel</element>
		<type>package</type>
		<client>site</client>
		<version>{$pkgVersion}</version>
		<infourl title="Update Sentinel">http://localhost/</infourl>
		<downloads>
			<downloadurl type="full" format="zip">{$baseUrl}does-not-exist.zip</downloadurl>
		</downloads>
		<tags><tag>stable</tag></tags>
		<targetplatform name="joomla" version="(5|6)\..*" />
	</update>
</updates>
XML;

file_put_contents($dir . '/core.xml', $core);
file_put_contents($dir . '/pkg_updatesentinel.xml', $pkg);

echo "core.xml = {$coreVersion}, pkg_updatesentinel.xml = {$pkgVersion}\n";
