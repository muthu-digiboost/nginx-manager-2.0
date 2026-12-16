<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : SettingsHelpersTest.php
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
 * File: tests/Http/SettingsHelpersTest.php
 * Purpose: The small helpers behind the Settings page feedback: "is the terminal-commands
 *          folder on PATH?", the live folder check, and the time zones grouped by region.
 */

declare(strict_types=1);

use NginxManager\Controllers\SettingsController;

test('a folder is found on PATH whatever the slashes, case or trailing separator', function () {
    $path = 'C:\\Windows;E:\\servers\\bin\\;C:\\Program Files\\Git\\cmd';
    assertTrue(SettingsController::folderOnPath('E:/servers/bin', $path, ';'));
    assertTrue(SettingsController::folderOnPath('e:/Servers/BIN/', $path, ';'));
    assertTrue(!SettingsController::folderOnPath('E:/servers', $path, ';'));
    assertTrue(!SettingsController::folderOnPath('', $path, ';'));
    assertTrue(SettingsController::folderOnPath('/usr/local/bin', '/usr/bin:/usr/local/bin', ':'));
});

test('the live folder check says whether a typed path is usable', function () {
    $dir = tempDir();
    assertSame(['state' => 'ok', 'message' => 'Folder found'], SettingsController::folderStatus($dir));
    assertSame('missing', SettingsController::folderStatus($dir . '/nope')['state']);
    assertSame('invalid', SettingsController::folderStatus('relative/path')['state']);
    assertSame('empty', SettingsController::folderStatus('  ')['state']);
});

test('time zones are grouped by region for the picker', function () {
    $groups = SettingsController::zoneGroups(['Asia/Kolkata', 'Asia/Dubai', 'Europe/London', 'UTC']);
    assertSame(['Asia', 'Europe', 'Other'], array_keys($groups));
    assertSame(['Asia/Kolkata', 'Asia/Dubai'], $groups['Asia']);
    assertSame(['UTC'], $groups['Other']);
});
