<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : ProjectFolders.php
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
 * File: manager/src/Support/ProjectFolders.php
 * Purpose: The additional project folders (besides PROJECTS_DIR in .env). They are managed on
 *          the Settings page and stored in data/settings.json as
 *          "projectFolders": [{"name": "D", "path": "D:/projects"}, ...]; sites refer to them as
 *          $projects_dir_<name> (nginx variables written by NginxConfigWriter).
 *          Older installs kept them in .env as PROJECTS_DIR_<NAME> - migrateFromEnv() moves
 *          those once (the variables, and so the sites, stay the same).
 * Used by: Paths::projectRoots(), SettingsController, bootstrap (the one-time move).
 */

declare(strict_types=1);

namespace NginxManager\Support;

final class ProjectFolders
{
    private const KEY = 'projectFolders';

    /** @return array<string, string> NAME => folder (forward slashes, no trailing slash) */
    public static function all(): array
    {
        $data = JsonStore::read(Paths::in('data', 'settings.json'), []);
        $out = [];
        foreach ((array) ($data[self::KEY] ?? []) as $row) {
            $name = strtoupper(trim((string) ($row['name'] ?? '')));
            $path = self::clean((string) ($row['path'] ?? ''));
            if (preg_match('/^[A-Z0-9]{1,20}$/', $name) && $path !== '') {
                $out[$name] = $path;
            }
        }
        return $out;
    }

    /** @param array<string, string> $folders NAME => folder (replaces the whole list) */
    public static function save(Settings $settings, array $folders): void
    {
        $rows = [];
        foreach ($folders as $name => $path) {
            $name = strtoupper(trim((string) $name));
            $path = self::clean((string) $path);
            if (preg_match('/^[A-Z0-9]{1,20}$/', $name) && $path !== '') {
                $rows[] = ['name' => $name, 'path' => $path];
            }
        }
        $settings->update(static function (array &$d) use ($rows): void {
            $d[self::KEY] = $rows;
        });
    }

    /**
     * Moves PROJECTS_DIR_<NAME> entries from .env into the settings (folders already in the
     * settings win) and removes them from .env. @return list<string> the names moved
     */
    public static function migrateFromEnv(Settings $settings, string $envFile): array
    {
        $legacy = [];
        foreach (Env::all() as $key => $value) {
            if (preg_match('/^PROJECTS_DIR_([A-Z0-9]{1,20})$/', $key, $m)) {
                $legacy[$m[1]] = self::clean((string) $value);
            }
        }
        if (!$legacy) {
            return [];
        }
        $current = self::all();
        $moved = [];
        foreach ($legacy as $name => $path) {
            if ($path !== '' && !isset($current[$name])) {
                $current[$name] = $path;
                $moved[] = $name;
            }
        }
        self::save($settings, $current);
        if (is_file($envFile)) {
            EnvFile::set($envFile, array_fill_keys(array_map(static fn($n) => 'PROJECTS_DIR_' . $n, array_keys($legacy)), null));
            Env::load($envFile);
        }
        return $moved;
    }

    private static function clean(string $path): string
    {
        return rtrim(str_replace('\\', '/', trim($path)), '/');
    }
}
