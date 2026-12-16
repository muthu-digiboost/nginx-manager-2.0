<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : SettingsController.php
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
 * File: manager/src/Controllers/SettingsController.php
 * Purpose: Machine settings edited from the browser (stored in .env, never committed).
 * Responsibilities:
 *   GET  /settings   General (time zone), Project folders, PHP (default build, PATH
 *                    folders), Certificates (openssl.exe) and read-only System information
 *   POST /settings   validate -> write .env -> regenerate nginx variables -> reload nginx
 * Used by: routes.php, sidebar "Settings"
 * Notes: project folders become nginx variables ($projects_dir, $projects_dir_<name>);
 *        removing one that sites still use would break them, so that is refused.
 */

declare(strict_types=1);

namespace NginxManager\Controllers;

use InvalidArgumentException;
use NginxManager\App;
use NginxManager\Http\Flash;
use NginxManager\Http\Request;
use NginxManager\Http\Response;
use NginxManager\Nginx\NginxConfigWriter;
use NginxManager\Support\DesktopApp;
use NginxManager\Support\Env;
use NginxManager\Support\EnvFile;
use NginxManager\Support\JsonStore;
use NginxManager\Support\Paths;
use NginxManager\Support\Settings;
use NginxManager\Support\Timezone;
use NginxManager\Support\Transfer;
use NginxManager\Support\Validator;
use NginxManager\Support\View;
use RuntimeException;
use Throwable;

final class SettingsController
{
    public function __construct(private readonly App $app) {}

    public function index(Request $request): Response
    {
        $roots = Paths::projectRoots();
        $folders = [['name' => '', 'var' => 'projects_dir', 'path' => $roots['projects_dir'] ?? '', 'main' => true]];
        foreach ($roots as $var => $path) {
            if ($var !== 'projects_dir') {
                $folders[] = ['name' => strtoupper(substr($var, strlen('projects_dir_'))), 'var' => $var, 'path' => $path, 'main' => false];
            }
        }
        $nginxV = $this->app->shell()->run([\NginxManager\Support\Platform::nginxBinary(), '-v'], Paths::base(), 10)->output;

        $defaultId = (string) $this->app->settings()->get('defaultSite', '');
        $defaultDomain = $defaultId !== '' ? ($this->app->sites()->find($defaultId)?->domain() ?? $defaultId) : null;

        return Response::html(View::render('settings/index', [
            'title'     => 'Settings',
            'folders'   => $folders,
            'lanIps'    => \NginxManager\Support\NetworkInfo::lanAddresses(),
            'httpPort'  => Env::int('NGINX_HTTP_PORT', 80),
            'httpsPort' => Env::int('NGINX_HTTPS_PORT', 443),
            'defaultDomain' => $defaultDomain,
            'usage'     => $this->rootUsage(),
            'extraPath' => array_values(array_filter(explode(';', (string) Env::get('PHP_EXTRA_PATH', '')))),
            'openssl'   => (string) Env::get('OPENSSL_BIN', ''),
            'cliBinDir' => (string) Env::get('CLI_BIN_DIR', ''),
            // is that folder on the PATH a new terminal gets? (null = not set)
            'cliOnPath' => (string) Env::get('CLI_BIN_DIR', '') === '' ? null
                : self::folderOnPath((string) Env::get('CLI_BIN_DIR', ''), $this->terminalPath(), \NginxManager\Support\Platform::isWindows() ? ';' : ':'),
            'exportCounts' => $this->exportCounts(),
            'zoneGroups' => self::zoneGroups(timezone_identifiers_list()),
            // the command names they get: 7.2 -> php72, 8.5.10 -> php8510
            'cliNames'  => array_map(static fn($v) => 'php' . str_replace('.', '', (string) $v['id']), $this->app->phpVersions()->installed()),
            'opensslFound' => $this->detectOpenSsl(),
            'ts'        => Env::get('PHP_THREAD_SAFETY', 'ts') === 'nts' ? 'nts' : 'ts',
            'timezone'  => Timezone::configured(),
            'zones'     => timezone_identifiers_list(),
            // inside the desktop app: its version (the "Desktop app" card with Check for updates)
            'desktopApp' => DesktopApp::versionFromUserAgent($request->server('HTTP_USER_AGENT')),
            'system'    => [
                'Install folder'      => Paths::base(),
                'Manager address'     => 'http://' . Env::get('MANAGER_HOST', '127.0.0.1') . ':' . Env::int('MANAGER_PORT', 8080),
                'nginx'               => trim((string) preg_replace('/^.*?nginx\//s', 'nginx/', $nginxV)) ?: 'not found',
                'nginx ports'         => Env::int('NGINX_HTTP_PORT', 80) . ' (HTTP) · ' . Env::int('NGINX_HTTPS_PORT', 443) . ' (HTTPS)',
                'Manager runs on'     => 'PHP ' . PHP_VERSION . '  (change on PHP Versions > Manager PHP)',                'Server time'         => date('M j, Y H:i') . ' (' . date_default_timezone_get() . ')',
            ],
        ]));
    }

    public function save(Request $request): Response
    {
        try {
            $changes = [];

            // -- General
            $tz = $request->postString('timezone');
            if (!in_array($tz, timezone_identifiers_list(), true)) {
                throw new InvalidArgumentException('Choose a time zone from the list.');
            }
            $changes['APP_TIMEZONE'] = $tz;

            // -- Project folders: the first row is the main folder; the rest are NAME + folder.
            // Only the main folder lives in .env; the others go to data/settings.json.
            $changes['PROJECTS_DIR'] = $this->folder($request->postString('projects_dir'), 'Main projects folder', true);
            foreach (array_keys(Env::all()) as $key) {
                if (str_starts_with($key, 'PROJECTS_DIR_')) {
                    $changes[$key] = null;   // left-overs of older versions
                }
            }
            $extraFolders = [];
            // Extra folders: existing rows keep their name (sites use $projects_dir_<name>);
            // new rows get one derived from the folder (see autoName()).
            $names = $request->postList('extra_name');
            $paths = $request->postList('extra_folder');
            $used = [];
            foreach ($names as $name) {
                if (preg_match('/^[A-Z0-9]{1,20}$/', strtoupper(trim($name)))) {
                    $used[] = strtoupper(trim($name));
                }
            }
            foreach ($paths as $i => $path) {
                $path = trim($path);
                if ($path === '') {
                    continue;
                }
                $folder = $this->folder($path, 'Projects folder', false);
                $name = strtoupper(trim($names[$i] ?? ''));
                if (!preg_match('/^[A-Z0-9]{1,20}$/', $name)) {
                    $name = self::autoName($folder, $used);
                    $used[] = $name;
                }
                $extraFolders[$name] = $folder;
            }
            foreach ($this->rootUsage() as $var => $count) {
                $gone = $var === 'projects_dir'
                    ? $changes['PROJECTS_DIR'] === ''
                    : !isset($extraFolders[strtoupper(substr($var, strlen('projects_dir_')))]);
                if ($count > 0 && $gone) {
                    throw new InvalidArgumentException("$count site(s) still use the folder \$$var - move them to another folder first.");
                }
            }

            // -- PHP (Windows only: build flavour and DLL folders; macOS uses Homebrew)
            if (\NginxManager\Support\Platform::isWindows()) {
                $extra = array_values(array_filter(array_map('trim', $request->postList('php_path'))));
                foreach ($extra as $p) {
                    $this->folder($p, 'Extra PATH folder', false);
                }
                $changes['PHP_EXTRA_PATH'] = implode(';', array_map(static fn($p) => rtrim(str_replace('\\', '/', $p), '/'), $extra));
                $changes['PHP_THREAD_SAFETY'] = $request->postString('php_ts') === 'nts' ? 'nts' : 'ts';
                // terminal commands php72, php85, ... (empty = off)
                $cli = rtrim(str_replace('\\', '/', trim($request->postString('cli_bin_dir'))), '/');
                if ($cli !== '' && !Validator::absolutePath($cli)) {
                    throw new InvalidArgumentException('Terminal commands: enter the full path of a folder (e.g. E:/servers/bin), or leave it empty.');
                }
                $changes['CLI_BIN_DIR'] = $cli;
            }

            // -- Certificates
            $openssl = str_replace('\\', '/', $request->postString('openssl_bin'));
            if ($openssl !== '' && (!Validator::absolutePath($openssl) || !is_file($openssl))) {
                throw new InvalidArgumentException('OpenSSL: enter the full path of an existing file, or leave it empty to detect it.');
            }
            $changes['OPENSSL_BIN'] = $openssl;

            EnvFile::set(Paths::in('.env'), $changes);
            \NginxManager\Support\ProjectFolders::save($this->app->settings(), $extraFolders);
        } catch (InvalidArgumentException $e) {
            Flash::add('error', $e->getMessage());
            return Response::redirect('/settings');
        }

        Env::load(Paths::in('.env'));
        NginxConfigWriter::writeAll($this->app->settings());
        $r = $this->app->nginx()->reload();
        $r->ok() ? Flash::add('success', 'Settings saved.')
                 : Flash::add('warn', 'Settings saved, but nginx was not reloaded:', $r->output);
        if (\NginxManager\Support\Platform::isWindows() && (string) Env::get('CLI_BIN_DIR', '') !== '') {
            $c = $this->app->shell()->run(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass',
                '-File', Paths::in('scripts', 'write-cli-commands.ps1')], Paths::base(), 60);
            Flash::add($c->ok() ? 'info' : 'warn', trim($c->output));
        }
        return Response::redirect('/settings');
    }

    // -- Backup & transfer ----------------------------------------------------------------

    /** Downloads the whole setup (sites, groups, PHP versions, folders, certificates) as one .xml file. */
    public function export(Request $request): Response
    {
        $xml = Transfer::toXml(Transfer::export($this->app->settings(), $this->app->sites()));
        $name = 'nginx-manager-backup-' . date('Ymd-His') . '.xml';
        return new Response($xml, 200, [
            'Content-Type'        => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Content-Length'      => (string) strlen($xml),
            'Cache-Control'       => 'no-store',
        ]);
    }

    /**
     * Replaces this machine's setup with the contents of an uploaded backup file. A safe write:
     * the current sites, settings and groups are snapshotted first and put back if nginx rejects
     * the imported configuration, so a bad file can never leave nginx broken.
     */
    public function import(Request $request): Response
    {
        try {
            $bundle = Transfer::parse($this->uploadedBundle());
            // Optional: the main projects folder on THIS computer. Sites keep their
            // "$projects_dir/..." roots, so pointing the variable at the right folder is all
            // it takes to make them work here; empty keeps the one from the backup.
            $override = $this->importProjectsDir($request);
        } catch (InvalidArgumentException|RuntimeException $e) {
            Flash::add('error', $e->getMessage());
            return Response::redirect('/settings#backup');
        }

        // Snapshot everything the import overwrites, so a rejected import rolls back cleanly.
        $sites = $this->app->sites();
        $snapSites = $sites->rawFiles();
        $settingsFile = Paths::in('data', 'settings.json');
        $groupsFile = Paths::in('data', 'groups.json');
        $snapSettings = is_file($settingsFile) ? (string) file_get_contents($settingsFile) : null;
        $snapGroups = is_file($groupsFile) ? (string) file_get_contents($groupsFile) : null;
        $snapProjects = (string) Env::get('PROJECTS_DIR', '');

        $restore = function () use ($sites, $snapSites, $settingsFile, $snapSettings, $groupsFile, $snapGroups, $snapProjects): void {
            $sites->replaceFiles($snapSites);
            $snapSettings === null ? @unlink($settingsFile) : file_put_contents($settingsFile, $snapSettings);
            $snapGroups === null ? @unlink($groupsFile) : file_put_contents($groupsFile, $snapGroups);
            EnvFile::set(Paths::in('.env'), ['PROJECTS_DIR' => $snapProjects]);
            Env::load(Paths::in('.env'));
            NginxConfigWriter::writeAll(Settings::load());
        };

        try {
            $siteFiles = Transfer::siteFiles($bundle);
            // Keep the default-site flag on exactly the backup's default site (and nowhere else),
            // so an import can never leave two default servers - nginx refuses that.
            $defaultSite = $bundle['settings']['defaultSite'] ?? null;
            $siteFiles = Transfer::normalizeDefault($siteFiles, is_string($defaultSite) ? $defaultSite : null);
            Transfer::writeSslFiles($bundle['ssl'] ?? []);
            if (is_array($bundle['settings'] ?? null)) {
                JsonStore::write($settingsFile, $bundle['settings']);
            }
            if (is_array($bundle['groups'] ?? null)) {
                JsonStore::write($groupsFile, $bundle['groups']);
            }
            $projects = $override !== '' ? $override : ($bundle['env']['PROJECTS_DIR'] ?? null);
            if (is_string($projects)) {
                EnvFile::set(Paths::in('.env'), ['PROJECTS_DIR' => $projects]);
                Env::load(Paths::in('.env'));
            }
            $sites->replaceFiles($siteFiles);
            NginxConfigWriter::writeAll(Settings::load());

            $test = $this->app->nginx()->test();
            if (!$test->ok()) {
                $restore();
                Flash::add('error', 'The backup was not imported: nginx rejected its configuration, so your setup was left unchanged.', $test->output);
                return Response::redirect('/settings#backup');
            }
        } catch (Throwable $e) {
            $restore();
            Flash::add('error', 'The backup could not be imported, so your setup was left unchanged: ' . $e->getMessage());
            return Response::redirect('/settings#backup');
        }

        $this->warnOnMissingFolders();
        $r = $this->app->nginx()->reload();
        $summary = count($siteFiles) . ' site' . (count($siteFiles) === 1 ? '' : 's') . ' imported';
        $r->ok() ? Flash::add('success', $summary . ' and nginx reloaded. Install the PHP versions and make sure the project folders exist, then the sites are ready.')
                 : Flash::add('warn', $summary . ', but nginx was not reloaded:', $r->output);
        return Response::redirect('/settings#backup');
    }

    /**
     * The "Main projects folder on this computer" entered on the import form: '' to keep the
     * backup's value, or a validated absolute folder that exists here. Throws for a bad value.
     */
    private function importProjectsDir(Request $request): string
    {
        $value = rtrim(str_replace('\\', '/', $request->postString('import_projects_dir')), '/');
        if ($value === '') {
            return '';
        }
        if (!Validator::absolutePath($value) || !Validator::nginxSafePath($value)) {
            throw new InvalidArgumentException('Main projects folder: enter a full folder path such as D:/projects, or leave it empty.');
        }
        if (!is_dir($value)) {
            throw new InvalidArgumentException("Main projects folder: $value does not exist on this computer. Create it first, or leave the field empty.");
        }
        return $value;
    }

    /** The uploaded backup file's text, or throws a RuntimeException with a message for the user. */
    private function uploadedBundle(): string
    {
        $file = $_FILES['bundle'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Choose a backup file to import.');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('The file could not be uploaded (it may be too large).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('The upload failed - try again.');
        }
        $text = file_get_contents($tmp);
        if ($text === false || $text === '') {
            throw new RuntimeException('The backup file is empty.');
        }
        return $text;
    }

    /** After an import, point out project folders that are not on this machine (sites 404 until they exist). */
    private function warnOnMissingFolders(): void
    {
        foreach (Paths::projectRoots() as $var => $path) {
            if ($path !== '' && !is_dir($path)) {
                Flash::add('warn', "The project folder \$$var ($path) does not exist on this computer yet - create it or change it under Project folders above.");
            }
        }
    }

    /** GET /settings/check-folder?path=... - the live "folder found?" hint while typing a path. */
    public function checkFolder(Request $request): Response
    {
        return Response::json(self::folderStatus((string) $request->query('path', '')));
    }

    /** @return array{state: string, message: string} state: ok | missing | invalid | empty */
    public static function folderStatus(string $value): array
    {
        $value = rtrim(str_replace('\\', '/', trim($value)), '/');
        return match (true) {
            $value === '' => ['state' => 'empty', 'message' => ''],
            !Validator::absolutePath($value) || !Validator::nginxSafePath($value)
                => ['state' => 'invalid', 'message' => 'Enter a full folder path, e.g. D:/projects'],
            !is_dir($value) => ['state' => 'missing', 'message' => 'Folder not found'],
            default => ['state' => 'ok', 'message' => 'Folder found'],
        };
    }

    /** Is $folder one of the entries of a PATH value? (slashes, case and a trailing separator ignored) */
    public static function folderOnPath(string $folder, string $path, string $separator = PATH_SEPARATOR): bool
    {
        $norm = static fn(string $p): string => strtolower(rtrim(str_replace('\\', '/', trim($p, " \t\"")), '/'));
        $want = $norm($folder);
        if ($want === '') {
            return false;
        }
        foreach (explode($separator, $path) as $entry) {
            if ($norm($entry) === $want) {
                return true;
            }
        }
        return false;
    }

    /**
     * Time zones grouped by region (the part before the first "/"); zones without a region
     * (UTC, ...) go to "Other", last. @param list<string> $zones @return array<string, list<string>>
     */
    public static function zoneGroups(array $zones): array
    {
        $groups = [];
        $other = [];
        foreach ($zones as $z) {
            $pos = strpos($z, '/');
            if ($pos === false) {
                $other[] = $z;
            } else {
                $groups[substr($z, 0, $pos)][] = $z;
            }
        }
        if ($other) {
            $groups['Other'] = $other;
        }
        return $groups;
    }

    /**
     * The PATH a NEW terminal gets: on Windows the user + machine values from the registry (the
     * manager's own process may have started before the user changed PATH); elsewhere $PATH.
     */
    private function terminalPath(): string
    {
        if (!\NginxManager\Support\Platform::isWindows()) {
            return (string) getenv('PATH');
        }
        $out = '';
        foreach (['HKCU\\Environment', 'HKLM\\SYSTEM\\CurrentControlSet\\Control\\Session Manager\\Environment'] as $key) {
            $r = $this->app->shell()->run(['reg', 'query', $key, '/v', 'Path'], Paths::base(), 5);
            if ($r->ok() && preg_match('/^\s*Path\s+REG_(?:EXPAND_)?SZ\s+(.*)$/mi', $r->output, $m)) {
                $out .= ';' . trim($m[1]);
            }
        }
        return $out !== '' ? $out : (string) getenv('PATH');
    }

    /** What an export would contain right now (shown next to the Export button). @return array<string, int> */
    private function exportCounts(): array
    {
        $certs = 0;
        foreach (glob(Paths::in('ssl') . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $certs++;
        }
        return [
            'sites'        => count($this->app->sites()->all()),
            'certificates' => $certs,
            'PHP versions' => count($this->app->phpVersions()->installed()),
        ];
    }

    /**
     * Name for a new extra project folder: the drive letter ("D:/projects" -> D); when taken,
     * drive + folder name ("D:/work" -> D_WORK -> DWORK); then a number.
     * @param list<string> $used
     */
    public static function autoName(string $folder, array $used): string
    {
        $drive = strtoupper(substr($folder, 0, 1));
        $leaf = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', basename($folder)));
        foreach ([$drive, substr($drive . $leaf, 0, 20)] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, $used, true)) {
                return $candidate;
            }
        }
        for ($n = 2; ; $n++) {
            if (!in_array($drive . $n, $used, true)) {
                return $drive . $n;
            }
        }
    }

    /** @return array<string, int> project variable => number of sites using it */
    private function rootUsage(): array
    {
        $usage = [];
        foreach ($this->app->sites()->all() as $site) {
            if (preg_match('/^\$(projects_dir(?:_[a-z0-9]+)?)/', (string) $site->parsed->root, $m)) {
                $usage[$m[1]] = ($usage[$m[1]] ?? 0) + 1;
            }
        }
        return $usage;
    }

    /** Same search as the certificate service (setting, usual install places, PATH). */
    private function detectOpenSsl(): ?string
    {
        return $this->app->certificates()->opensslPath();
    }

    private function folder(string $value, string $label, bool $allowEmpty): string
    {
        $value = rtrim(str_replace('\\', '/', trim($value)), '/');
        if ($value === '') {
            if ($allowEmpty) {
                return '';
            }
            throw new InvalidArgumentException("$label: enter a folder.");
        }
        if (!Validator::absolutePath($value) || !Validator::nginxSafePath($value)) {
            throw new InvalidArgumentException("$label: enter a full folder path such as D:/projects.");
        }
        if (!is_dir($value)) {
            throw new InvalidArgumentException("$label: the folder $value does not exist.");
        }
        return $value;
    }
}
