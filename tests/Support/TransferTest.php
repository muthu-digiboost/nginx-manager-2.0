<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : TransferTest.php
 *  Date    : 16/12/2026
 *  Author  : Semansys Development Team
 *
 *  Copyright (c) 2026
 *  Tel: +91 97863 37914
 *  Email: dev.digiboost.muthu@gmail.com
 *  All rights reserved, see the LICENSE file for more information.
 *
 ******************************************************************************/

/**
 * File: tests/Support/TransferTest.php
 * Purpose: The export/import bundle: it carries sites (with enabled state), groups, settings,
 *          the main projects folder and the certificate files, and reads back the same way.
 * Notes: runs against a temp {base}; nginx is faked (FakeNginx, from SiteRepositoryTest).
 */

declare(strict_types=1);

use NginxManager\Nginx\SiteConfigEditor;
use NginxManager\Nginx\SiteRepository;
use NginxManager\Support\Env;
use NginxManager\Support\JsonStore;
use NginxManager\Support\Paths;
use NginxManager\Support\Settings;
use NginxManager\Support\Transfer;

function transferFixture(): array
{
    $base = tempDir();
    Paths::overrideBase($base);
    Env::fromArray(['PROJECTS_DIR' => 'D:/projects']);
    mkdir($base . '/conf/sites', 0777, true);
    mkdir($base . '/data', 0777, true);
    mkdir($base . '/ssl/api.example.test/ssl.crt', 0777, true);

    file_put_contents($base . '/conf/sites/api.example.test.conf', fixture('sites/api.example.test.conf'));
    file_put_contents($base . '/ssl/api.example.test/ssl.crt/server.crt', "CERT-BYTES");
    file_put_contents($base . '/ssl/.gitkeep', '');
    JsonStore::write($base . '/data/settings.json', [
        'php'         => ['versions' => [['id' => '8.3', 'port' => 9083, 'upstream' => 'php83', 'version' => '8.3.1']], 'managerVersion' => '8.3'],
        'projectFolders' => [['name' => 'D', 'path' => 'D:/work']],
        'defaultSite' => 'api.example.test',
    ]);
    JsonStore::write($base . '/data/groups.json', ['groups' => [['id' => 'g1', 'name' => 'Client', 'color' => '#2271b1']], 'assignments' => ['api.example.test' => 'g1']]);

    return [$base, new SiteRepository(new FakeNginx())];
}

test('export carries sites, certificates, groups, settings and the projects folder', function () {
    [$base, $repo] = transferFixture();
    $bundle = Transfer::export(Settings::load(), $repo);

    assertSame('nginx-manager-2.0', $bundle['manifest']['app']);
    assertSame(1, $bundle['manifest']['format']);
    assertSame('D:/projects', $bundle['env']['PROJECTS_DIR']);
    assertSame('api.example.test', $bundle['settings']['defaultSite']);
    assertSame('g1', $bundle['groups']['assignments']['api.example.test']);

    assertSame(1, count($bundle['sites']));
    assertSame('api.example.test', $bundle['sites'][0]['id']);
    assertTrue($bundle['sites'][0]['enabled']);
    assertContains('server_name  api.example.test;', $bundle['sites'][0]['content']);

    assertSame(base64_encode('CERT-BYTES'), $bundle['ssl']['api.example.test/ssl.crt/server.crt']);
    assertTrue(!isset($bundle['ssl']['.gitkeep']));
});

test('a bundle round-trips through parse / siteFiles / writeSslFiles', function () {
    [, $repo] = transferFixture();
    $json = json_encode(Transfer::export(Settings::load(), $repo));

    $bundle = Transfer::parse($json);
    $files = Transfer::siteFiles($bundle);
    assertSame(['api.example.test.conf'], array_keys($files));
    assertContains('server {', $files['api.example.test.conf']);

    // write the certificates into a fresh, empty base
    $fresh = tempDir();
    Paths::overrideBase($fresh);
    assertSame(1, Transfer::writeSslFiles($bundle['ssl']));
    assertSame('CERT-BYTES', file_get_contents($fresh . '/ssl/api.example.test/ssl.crt/server.crt'));
});

test('the export file is XML and reads back exactly (types, lists, CRLF, odd keys)', function () {
    [, $repo] = transferFixture();
    $bundle = Transfer::export(Settings::load(), $repo);
    $bundle['settings']['extra'] = ['flag' => false, 'n' => 3, 'f' => 1.5, 'none' => null, 'empty' => [], 'ver' => '8.5',
        'text' => "a\r\nb <c> & \"d\" ]]>", '7' => 'numeric key', 'entry' => 'literal key'];
    $xml = Transfer::toXml($bundle);

    assertTrue(str_starts_with($xml, '<?xml'));
    assertContains('<nginx-manager-backup', $xml);
    assertSame($bundle, Transfer::parse($xml));
});

test('the XML keeps text that XML itself cannot hold (control bytes, invalid UTF-8)', function () {
    $bundle = ['manifest' => ['app' => 'nginx-manager-2.0', 'format' => 1], 'sites' => [], 'odd' => "x\x01y", 'bin' => "\xff\xfe"];
    assertSame($bundle, Transfer::parse(Transfer::toXml($bundle)));
});

test('parse refuses XML with a DOCTYPE (no entity tricks)', function () {
    $evil = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///c:/windows/win.ini">]>'
          . '<nginx-manager-backup type="map"><manifest type="map"><app>&e;</app></manifest></nginx-manager-backup>';
    assertThrows(RuntimeException::class, fn() => Transfer::parse($evil), 'not a valid backup');
    assertThrows(RuntimeException::class, fn() => Transfer::parse('<broken'), 'not a valid backup');
});

test('older .json backups can still be imported', function () {
    [, $repo] = transferFixture();
    $bundle = Transfer::export(Settings::load(), $repo);
    assertSame($bundle['sites'], Transfer::parse((string) json_encode($bundle))['sites']);
});

test('disabled sites keep their state and get the .conf.disabled name', function () {
    assertSame(['s.example.test.conf.disabled'], array_keys(Transfer::siteFiles([
        'sites' => [['id' => 's.example.test', 'enabled' => false, 'content' => "server { listen 80; }\n"]],
    ])));
});

test('parse rejects files this manager did not write', function () {
    assertThrows(RuntimeException::class, fn() => Transfer::parse('not json'), 'not a valid backup');
    assertThrows(RuntimeException::class, fn() => Transfer::parse('{"manifest":{"app":"other"}}'), 'not exported by');
    assertThrows(RuntimeException::class, fn() => Transfer::parse('{"manifest":{"app":"nginx-manager-2.0","format":999},"sites":[]}'), 'newer version');
    assertThrows(RuntimeException::class, fn() => Transfer::parse('{"manifest":{"app":"nginx-manager-2.0"}}'), 'no sites');
});

test('siteFiles writes one file per id even if the bundle lists it twice', function () {
    $files = Transfer::siteFiles(['sites' => [
        ['id' => 'dup.example.test', 'enabled' => true,  'content' => "server { listen 80; }\n"],
        ['id' => 'dup.example.test', 'enabled' => false, 'content' => "server { listen 80; } # newer\n"],
    ]]);
    assertSame(['dup.example.test.conf.disabled'], array_keys($files));   // last entry wins, no .conf + .conf.disabled pair
    assertContains('# newer', $files['dup.example.test.conf.disabled']);
});

test('normalizeDefault keeps the default flag on exactly one site', function () {
    // Two files that BOTH already carry default_server (a tampered / merged bundle).
    $a = SiteConfigEditor::setDefaultServer("server { listen 80; server_name a.test; root x; }\n", true);
    $b = SiteConfigEditor::setDefaultServer("server { listen 80; server_name b.test; root y; }\n", true);
    $out = Transfer::normalizeDefault(['a.test.conf' => $a, 'b.test.conf' => $b], 'b.test');

    assertNotContains('default_server', $out['a.test.conf']);
    assertContains('default_server', $out['b.test.conf']);
    // no default at all when the backup had none
    $none = Transfer::normalizeDefault(['a.test.conf' => $a, 'b.test.conf' => $b], null);
    assertNotContains('default_server', $none['a.test.conf']);
    assertNotContains('default_server', $none['b.test.conf']);
});

test('siteFiles refuses an id that would escape conf/sites', function () {
    assertThrows(RuntimeException::class, fn() => Transfer::siteFiles([
        'sites' => [['id' => '../../evil', 'content' => 'x']],
    ]), 'invalid site name');
});
