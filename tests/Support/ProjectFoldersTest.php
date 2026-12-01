<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : ProjectFoldersTest.php
 *  Date    : 26/11/2026
 *  Author  : Semansys Development Team
 *
 *  Copyright (c) 2026
 *  Tel: +91 97863 37914
 *  Email: dev.digiboost.muthu@gmail.com
 *  All rights reserved, see the LICENSE file for more information.
 *
 ******************************************************************************/

/**
 * File: tests/Support/ProjectFoldersTest.php
 * Purpose: .env keeps only PROJECTS_DIR; additional project folders are managed on the
 *          Settings page and stored in data/settings.json - old PROJECTS_DIR_<X> entries in
 *          .env move there once, sites keep their $projects_dir_<x> variables.
 */

declare(strict_types=1);

use NginxManager\Support\Env;
use NginxManager\Support\JsonStore;
use NginxManager\Support\Paths;
use NginxManager\Support\ProjectFolders;
use NginxManager\Support\Settings;

test('project roots: PROJECTS_DIR from .env, the other folders from the settings', function () {
    $base = tempDir();
    Paths::overrideBase($base);
    Env::fromArray(['PROJECTS_DIR' => 'Q:/src']);
    JsonStore::write("$base/data/settings.json", ['php' => ['versions' => []], 'projectFolders' => [
        ['name' => 'D', 'path' => 'R:\\git\\'],
    ]]);
    assertSame(['projects_dir' => 'Q:/src', 'projects_dir_d' => 'R:/git'], Paths::projectRoots());
    assertSame(['D' => 'R:/git'], ProjectFolders::all());
});

test('old PROJECTS_DIR_<X> entries move from .env into the settings once', function () {
    $base = tempDir();
    Paths::overrideBase($base);
    file_put_contents("$base/.env", "# Projects\nPROJECTS_DIR=Q:/src\nPROJECTS_DIR_D=R:/git\nMANAGER_PORT=8080\n");
    Env::load("$base/.env");
    JsonStore::write("$base/data/settings.json", ['php' => ['versions' => []]]);

    $moved = ProjectFolders::migrateFromEnv(Settings::load(), "$base/.env");
    assertSame(['D'], $moved);
    assertSame("# Projects\nPROJECTS_DIR=Q:/src\nMANAGER_PORT=8080\n", file_get_contents("$base/.env"));
    assertSame(['D' => 'R:/git'], ProjectFolders::all());
    // the sites' variable still resolves
    assertSame(['projects_dir' => 'Q:/src', 'projects_dir_d' => 'R:/git'], Paths::projectRoots());
    // nothing left to move
    assertSame([], ProjectFolders::migrateFromEnv(Settings::load(), "$base/.env"));
});

test('saving the folders keeps names upper-case and paths with forward slashes', function () {
    $base = tempDir();
    Paths::overrideBase($base);
    JsonStore::write("$base/data/settings.json", ['php' => ['versions' => []]]);
    ProjectFolders::save(Settings::load(), ['d' => 'R:\\git\\', 'WORK' => 'S:/work']);
    assertSame(['D' => 'R:/git', 'WORK' => 'S:/work'], ProjectFolders::all());
    $raw = JsonStore::read("$base/data/settings.json", []);
    assertSame([['name' => 'D', 'path' => 'R:/git'], ['name' => 'WORK', 'path' => 'S:/work']], $raw['projectFolders']);
});
