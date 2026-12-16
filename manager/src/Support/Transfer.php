<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : Transfer.php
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
 * File: manager/src/Support/Transfer.php
 * Purpose: Export the whole manager setup to a single portable .json file and read one
 *          back, so a complete setup can be moved to another computer.
 * The bundle carries everything nginx and the UI need:
 *   - settings   data/settings.json (installed PHP versions + ports, Manager PHP,
 *                extra project folders, the default/starred site)
 *   - groups     data/groups.json  (site groups and their assignments)
 *   - env        the main projects folder (PROJECTS_DIR from .env)
 *   - sites      every conf/sites/*.conf[.disabled] with its text and enabled flag
 *   - ssl        the certificate files under ssl/ (base64), so HTTPS sites pass
 *                nginx -t straight after an import
 * Responsibilities: pure helpers only (build the bundle, validate one, turn it into the
 *   files to write). Writing with a safe nginx -t + rollback is done by SettingsController.
 * Used by: SettingsController (export / import)
 * Notes: PHP binaries and the project files themselves are NOT in the bundle - install the
 *   PHP versions and copy the projects on the target machine (the UI says so).
 */

declare(strict_types=1);

namespace NginxManager\Support;

use NginxManager\Nginx\SiteConfigEditor;
use NginxManager\Nginx\SiteRepository;
use NginxManager\Nginx\UnsupportedConfigException;
use RuntimeException;

final class Transfer
{
    /** Bundle format version - bumped only on an incompatible change. */
    public const FORMAT = 1;

    /** Certificate/key files are tiny; anything larger than this under ssl/ is skipped. */
    private const MAX_SSL_FILE = 524288;   // 512 KB

    /** Builds the complete bundle (ready for json_encode). */
    public static function export(Settings $settings, SiteRepository $sites): array
    {
        $siteList = [];
        foreach ($sites->all() as $site) {
            $siteList[] = [
                'id'      => $site->id,
                'enabled' => $site->enabled,
                'content' => $sites->read($site->id),
            ];
        }

        return [
            'manifest' => [
                'app'        => 'nginx-manager-2.0',
                'format'     => self::FORMAT,
                'exportedAt' => date('c'),
                'platform'   => Platform::label(),
            ],
            'settings' => $settings->toArray(),
            'groups'   => JsonStore::read(Paths::in('data', 'groups.json'), ['groups' => [], 'assignments' => []]),
            'env'      => ['PROJECTS_DIR' => (string) Env::get('PROJECTS_DIR', '')],
            'sites'    => $siteList,
            'ssl'      => self::readSslFiles(),
        ];
    }

    /**
     * Decodes and checks an uploaded bundle. Throws RuntimeException with a message meant
     * for the user when the file is not a bundle this manager wrote.
     */
    public static function parse(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new RuntimeException('This is not a valid backup file (could not read the JSON).');
        }
        $app = $data['manifest']['app'] ?? null;
        if ($app !== 'nginx-manager-2.0') {
            throw new RuntimeException('This file was not exported by Nginx Manager, so it cannot be imported.');
        }
        $format = (int) ($data['manifest']['format'] ?? 0);
        if ($format > self::FORMAT) {
            throw new RuntimeException('This backup was made by a newer version of Nginx Manager - update first, then import.');
        }
        if (!is_array($data['sites'] ?? null)) {
            throw new RuntimeException('The backup file has no sites section.');
        }
        return $data;
    }

    /**
     * The conf/sites files a bundle becomes: file name (with the right extension) => text.
     * Invalid site ids are refused so nothing can write outside conf/sites. A site id can
     * appear only ONCE on disk (either enabled or disabled, never both), so a bundle that
     * lists the same id more than once collapses to a single file - the last entry wins -
     * instead of writing a duplicate enabled + disabled pair for one site.
     *
     * @return array<string, string>
     */
    public static function siteFiles(array $bundle): array
    {
        $byId = [];
        foreach ($bundle['sites'] ?? [] as $site) {
            $id = (string) ($site['id'] ?? '');
            if (!Validator::siteId($id)) {
                throw new RuntimeException("The backup contains an invalid site name: \"$id\".");
            }
            $content = (string) ($site['content'] ?? '');
            if (trim($content) === '') {
                continue;
            }
            $byId[$id] = [
                'enabled' => (bool) ($site['enabled'] ?? true),
                'content' => str_replace("\r\n", "\n", $content),
            ];
        }
        $files = [];
        foreach ($byId as $id => $s) {
            $files[$id . ($s['enabled'] ? '.conf' : '.conf.disabled')] = $s['content'];
        }
        return $files;
    }

    /**
     * Makes sure the "default site" flag is on exactly ONE of the files (the backup's default
     * site), stripped from all the others - so an imported bundle can never leave two
     * default servers on a port, which nginx refuses. $defaultId is settings.defaultSite.
     *
     * @param array<string, string> $siteFiles  file name => text (from siteFiles())
     * @return array<string, string>
     */
    public static function normalizeDefault(array $siteFiles, ?string $defaultId): array
    {
        $out = [];
        foreach ($siteFiles as $name => $content) {
            $id = preg_match('/^(.+)\.conf(\.disabled)?$/', $name, $m) ? $m[1] : null;
            $on = $defaultId !== null && $defaultId !== '' && $id === $defaultId;
            try {
                $out[$name] = SiteConfigEditor::setDefaultServer($content, $on);
            } catch (UnsupportedConfigException) {
                $out[$name] = $content;   // default site has no listen line - leave it, don't fail the import
            }
        }
        return $out;
    }

    /** Writes the certificate files from a bundle back under ssl/. @return int files written */
    public static function writeSslFiles(array $sslMap): int
    {
        $written = 0;
        foreach ($sslMap as $rel => $base64) {
            if (!is_string($rel) || !is_string($base64) || !self::safeRelPath($rel)) {
                continue;
            }
            $bytes = base64_decode($base64, true);
            if ($bytes === false) {
                continue;
            }
            $path = Paths::in('ssl', $rel);
            $dir = dirname($path);
            if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new RuntimeException("Cannot create folder for ssl/$rel");
            }
            if (file_put_contents($path, $bytes) === false) {
                throw new RuntimeException("Cannot write ssl/$rel");
            }
            $written++;
        }
        return $written;
    }

    /** @return array<string, string> relative path under ssl/ => base64 of the file */
    private static function readSslFiles(): array
    {
        $base = Paths::in('ssl');
        if (!is_dir($base)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile() || $file->getSize() > self::MAX_SSL_FILE) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($base))), '/');
            if ($rel === '.gitkeep' || !self::safeRelPath($rel)) {
                continue;
            }
            $out[$rel] = base64_encode((string) file_get_contents($file->getPathname()));
        }
        ksort($out);
        return $out;
    }

    /** A relative path that stays inside ssl/ (no absolute path, no "..", no drive letter). */
    private static function safeRelPath(string $rel): bool
    {
        $rel = str_replace('\\', '/', $rel);
        return $rel !== ''
            && !str_contains($rel, '..')
            && $rel[0] !== '/'
            && !preg_match('~^[A-Za-z]:~', $rel)
            && !preg_match('/[:*?"<>|]/', basename($rel));
    }
}
