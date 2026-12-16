<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : index.php
 *  Date    : 26/11/2026
 *  Author  : Semansys Development Team
 *
 *  Copyright (c) 2026
 *  Tel: +91 97863 37914
 *  Email: dev.digiboost.muthu@gmail.com
 *  All rights reserved, see the LICENSE file for more information.
 *
 ******************************************************************************/

/* View: settings/index | Settings in wp-admin style tabs.
   Tabs: General (time zone, OpenSSL) · Project folders · PHP · Remote access · Backup · System
         (+ Desktop app inside the app). One form: "Save Changes" saves every editable tab; the
         save bar only shows on tabs that have settings. Old links (#certificates, #backup, ...)
         open the tab that holds them. Without JavaScript every tab is shown one below the other.
   Data: $folders (list of {name, var, path, main}), $usage (var => sites), $extraPath (list),
         $openssl, $opensslFound (?string), $ts, $timezone, $zones, $zoneGroups (region => zones),
         $system (label => value), $desktopApp (?string), $lanIps (list<string>), $httpPort,
         $httpsPort (int), $defaultDomain (?string), $cliBinDir, $cliNames, $cliOnPath (?bool),
         $exportCounts (label => int) */
$desktopApp = $desktopApp ?? null;
$lanIps = $lanIps ?? [];
$httpPort = $httpPort ?? 80;
$httpsPort = $httpsPort ?? 443;
$defaultDomain = $defaultDomain ?? null;
$folders = $folders ?? [];
$zoneGroups = $zoneGroups ?? ['' => $zones];
$cliOnPath = $cliOnPath ?? null;
$exportCounts = $exportCounts ?? [];
$exists = static fn(string $p): bool => $p !== '' && is_dir($p);
$isWindows = \NginxManager\Support\Platform::isWindows();

$svg = [
    'general' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
    'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'folder'  => '<path d="M3 7h7l2 2h9v10H3z"/>',
    'php'     => '<path d="M12 2l9 5v10l-9 5-9-5V7z"/><path d="M12 22V12M21 7l-9 5-9-5"/>',
    'lock'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    'system'  => '<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/>',
    'globe'   => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    'backup'  => '<path d="M12 3v12M7 10l5 5 5-5M4 19h16"/>',
    'upload'  => '<path d="M12 15V3M7 8l5-5 5 5M4 19h16"/>',
    'app'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/>',
    'terminal'=> '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9l3 3-3 3M12 15h5"/>',
    'copy'    => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
];
$icon = static fn(string $k, string $cls = ''): string =>
    '<svg class="' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . $svg[$k] . '</svg>';

// tab id => [label, icon, editable?]
$tabs = [
    'general' => ['General', 'general', true],
    'folders' => ['Project folders', 'folder', true],
    'php'     => ['PHP', 'php', $isWindows],
    'remote'  => ['Remote access', 'globe', false],
    'backup'  => ['Backup & transfer', 'backup', false],
    'system'  => ['System', 'system', false],
];
if ($desktopApp !== null) {
    $tabs['desktop-app'] = ['Desktop app', 'app', false];
}
$cardHead = static function (string $iconKey, string $title, string $sub) use ($icon): string {
    return '<header class="set-head"><span class="set-icon">' . $icon($iconKey) . '</span>'
         . '<div><h2>' . e($title) . '</h2><p>' . e($sub) . '</p></div></header>';
};
$state = static function (bool $ok, string $yes = 'Folder found', string $no = 'Folder not found'): string {
    return '<span class="set-state ' . ($ok ? 'is-ok' : 'is-bad') . '" data-folder-state>' . ($ok ? '✓ ' . $yes : '✕ ' . $no) . '</span>';
};
$remoteUrl = static function (string $ip, int $port, bool $https): string {
    return ($https ? 'https' : 'http') . '://' . $ip . ($port === ($https ? 443 : 80) ? '' : ':' . $port);
};
?>
<nav class="set-tabs" role="tablist" aria-label="Settings sections">
    <?php foreach ($tabs as $id => [$label, $ic]): ?>
        <a class="set-tab" role="tab" href="#<?= e($id) ?>" data-tab-link="<?= e($id) ?>" aria-controls="tab-<?= e($id) ?>"><?= $icon($ic) ?><span><?= e($label) ?></span></a>
    <?php endforeach; ?>
</nav>

<form method="post" action="/settings" class="set-form" id="nm-settings-form" novalidate>
    <?= csrf_field() ?>

    <!-- General ------------------------------------------------------------------------------------ -->
    <div class="set-panel-tab" id="tab-general" data-tab="general" data-editable role="tabpanel">
        <section class="card set-card" id="general">
            <?= $cardHead('clock', 'Date and time', 'how dates are shown in the manager') ?>
            <div class="set-row">
                <div class="set-label"><label for="timezone">Time zone</label><p>Used for every date and time in the manager (logs, jobs, backups).</p></div>
                <div class="set-control">
                    <select id="timezone" name="timezone" class="set-input" data-zone-select>
                        <?php foreach ($zoneGroups as $region => $list): ?>
                            <?php if ($region !== ''): ?><optgroup label="<?= e($region) ?>"><?php endif; ?>
                            <?php foreach ($list as $z): ?>
                                <option value="<?= e($z) ?>" <?= $z === $timezone ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $z)) ?></option>
                            <?php endforeach; ?>
                            <?php if ($region !== ''): ?></optgroup><?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <p class="description" data-zone-now></p>
                </div>
            </div>
        </section>

        <section class="card set-card" id="certificates">
            <?= $cardHead('lock', 'Certificates', 'the OpenSSL program used to create HTTPS certificates') ?>
            <div class="set-row">
                <div class="set-label"><label for="openssl_bin">OpenSSL</label><p>Leave empty to find it automatically. Fill it in only if certificates can't be created.</p></div>
                <div class="set-control">
                    <input type="text" class="set-input" id="openssl_bin" name="openssl_bin" value="<?= e($openssl) ?>" placeholder="Found automatically" spellcheck="false">
                    <p class="description set-status-line">
                        <?php if ($opensslFound): ?><span class="set-state is-ok">✓ In use</span> <code><?= e($opensslFound) ?></code>
                        <?php else: ?><span class="set-state is-bad">✕ Not found</span> <?= $isWindows ? 'Install Git for Windows' : 'Run <code>brew install openssl@3</code>' ?>, or enter the full path of openssl.<?php endif; ?>
                    </p>
                </div>
            </div>
        </section>
    </div>

    <!-- Project folders ---------------------------------------------------------------------------- -->
    <div class="set-panel-tab" id="tab-folders" data-tab="folders" data-editable role="tabpanel">
        <section class="card set-card" id="folders">
            <?= $cardHead('folder', 'Project folders', 'every site points to a folder inside one of these') ?>
            <div class="set-intro">
                Sites store their folder as <code>$projects_dir/…</code>, so moving your projects to another drive only means changing the folder here.
            </div>
            <div class="set-folders" id="folder-rows">
                <?php foreach ($folders as $f): $used = (int) ($usage[$f['var']] ?? 0); ?>
                    <div class="set-folder">
                        <?php if (!$f['main']): ?>
                            <!-- the name is kept so sites using $projects_dir_<name> keep working -->
                            <input type="hidden" name="extra_name[]" value="<?= e($f['name']) ?>">
                        <?php endif; ?>
                        <div class="set-folder-main">
                            <div class="set-folder-meta">
                                <?php if ($f['main']): ?><span class="tag tag-info">Main folder</span><?php endif; ?>
                                <code class="set-var">$<?= e($f['var']) ?></code>
                                <span class="set-count"><?= $used ?> site<?= $used === 1 ? '' : 's' ?></span>
                            </div>
                            <input type="text" class="set-input" data-folder-check name="<?= $f['main'] ? 'projects_dir' : 'extra_folder[]' ?>" value="<?= e($f['path']) ?>" placeholder="<?= $f['main'] ? 'E:/projects' : 'D:/projects' ?>" aria-label="Folder path" spellcheck="false">
                            <div class="set-folder-status"><?php if ($f['path'] !== ''): ?><?= $state($exists($f['path'])) ?><?php else: ?><span class="set-state" data-folder-state></span><?php endif; ?></div>
                        </div>
                        <div class="set-folder-side">
                            <?php if (!$f['main'] && $used === 0): ?>
                                <button type="button" class="btn btn-sm btn-link-danger" data-remove-folder>Remove</button>
                            <?php elseif (!$f['main']): ?>
                                <span class="muted small" title="Move its sites to another folder first">In use</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <template id="folder-template">
                <div class="set-folder is-new">
                    <input type="hidden" name="extra_name[]" value="">
                    <div class="set-folder-main">
                        <div class="set-folder-meta"><span class="tag">New</span><span class="muted small">its <code>$projects_dir_…</code> name is chosen when you save</span></div>
                        <input type="text" class="set-input" data-folder-check name="extra_folder[]" placeholder="D:/projects" aria-label="Folder path" spellcheck="false">
                        <div class="set-folder-status"><span class="set-state" data-folder-state></span></div>
                    </div>
                    <div class="set-folder-side"><button type="button" class="btn btn-sm btn-link-danger" data-remove-folder>Remove</button></div>
                </div>
            </template>
            <div class="set-foot">
                <button type="button" class="btn btn-ghost btn-sm" data-add-row="#folder-template" data-target="#folder-rows">+ Add folder</button>
                <span class="muted small">A folder that sites still use can't be removed.</span>
            </div>
        </section>
    </div>

    <!-- PHP ------------------------------------------------------------------------------------------ -->
    <div class="set-panel-tab" id="tab-php" data-tab="php" <?= $isWindows ? 'data-editable' : '' ?> role="tabpanel">
        <?php if (!$isWindows): ?>
            <section class="card set-card" id="php">
                <?= $cardHead('php', 'PHP', 'Homebrew') ?>
                <p class="set-intro">PHP versions come from Homebrew; add and update them on <a href="/php">PHP Versions</a>.
                    The manager's own PHP is chosen there too (Manager PHP).</p>
            </section>
        <?php else: ?>
            <section class="card set-card" id="php">
                <?= $cardHead('php', 'PHP builds', 'how new PHP versions are downloaded and run') ?>
                <div class="set-row">
                    <div class="set-label"><span class="set-title">Default build</span><p>Used when you install a new version. Thread safe is the usual choice; some extensions only exist as NTS.</p></div>
                    <div class="set-control set-choices">
                        <label class="choice <?= $ts === 'ts' ? 'on' : '' ?>"><input type="radio" name="php_ts" value="ts" <?= $ts === 'ts' ? 'checked' : '' ?>> <span><strong>Thread safe</strong> <span class="muted">TS · recommended</span></span></label>
                        <label class="choice <?= $ts === 'nts' ? 'on' : '' ?>"><input type="radio" name="php_ts" value="nts" <?= $ts === 'nts' ? 'checked' : '' ?>> <span><strong>Non thread safe</strong> <span class="muted">NTS</span></span></label>
                    </div>
                </div>
                <div class="set-row">
                    <div class="set-label"><span class="set-title">Extra folders on PATH</span><p>Folders with DLLs some extensions need, e.g. the Oracle Instant Client for oci8. Added to PATH for every PHP.</p></div>
                    <div class="set-control">
                        <div id="path-rows" class="stack">
                            <?php foreach ($extraPath ?: [''] as $p): ?>
                                <div class="set-line">
                                    <input type="text" class="set-input" data-folder-check name="php_path[]" value="<?= e($p) ?>" placeholder="Folder with extra DLLs" aria-label="Folder" spellcheck="false">
                                    <button type="button" class="icon-btn" data-remove-row title="Remove">✕</button>
                                    <div class="set-line-status"><?php if ($p !== ''): ?><?= $state($exists($p)) ?><?php else: ?><span class="set-state" data-folder-state></span><?php endif; ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <template id="path-template">
                            <div class="set-line">
                                <input type="text" class="set-input" data-folder-check name="php_path[]" placeholder="Folder" aria-label="Folder" spellcheck="false">
                                <button type="button" class="icon-btn" data-remove-row title="Remove">✕</button>
                                <div class="set-line-status"><span class="set-state" data-folder-state></span></div>
                            </div>
                        </template>
                        <button type="button" class="btn btn-ghost btn-sm" data-add-row="#path-template" data-target="#path-rows">+ Add folder</button>
                    </div>
                </div>
            </section>

            <section class="card set-card" id="terminal">
                <?= $cardHead('terminal', 'Terminal commands', 'run any installed PHP from cmd, PowerShell or Git Bash') ?>
                <div class="set-row">
                    <div class="set-label"><label for="cli_bin_dir">Commands folder</label><p>The manager writes one small command per PHP version into this folder. Leave empty to turn it off.</p></div>
                    <div class="set-control">
                        <input type="text" class="set-input" id="cli_bin_dir" name="cli_bin_dir" value="<?= e($cliBinDir ?? '') ?>" placeholder="e.g. E:/servers/bin" spellcheck="false">
                        <?php if ($cliOnPath === true): ?>
                            <p class="description set-status-line"><span class="set-state is-ok">✓ On your PATH</span> new terminals find the commands.</p>
                        <?php elseif ($cliOnPath === false): ?>
                            <p class="description set-status-line"><span class="set-state is-warn">! Not on your PATH</span> add this folder to PATH (Windows: <em>Edit environment variables for your account</em>), then open a new terminal.</p>
                        <?php endif; ?>
                        <div class="set-commands">
                            <?php if (!empty($cliNames)): ?>
                                <?php foreach ($cliNames as $n): ?><code><?= e($n) ?></code><?php endforeach; ?>
                            <?php else: ?><span class="muted small">No PHP versions installed yet.</span><?php endif; ?>
                        </div>
                        <p class="description">
                            Try <code><?= e(!empty($cliNames) ? end($cliNames) : 'php85') ?> -v</code>.
                            Written again on every start and after a PHP install; files of your own with the same name are never overwritten.
                        </p>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <!-- Remote access ------------------------------------------------------------------------------ -->
    <div class="set-panel-tab" id="tab-remote" data-tab="remote" role="tabpanel">
        <section class="card set-card" id="remote">
            <?= $cardHead('globe', 'On your network', 'open a site from a phone or another computer on the same Wi-Fi') ?>
            <div class="set-sub">
                <?php if (!empty($lanIps)): ?>
                    <div class="set-addresses">
                        <?php foreach ($lanIps as $ip): $url = $remoteUrl($ip, $httpPort, false); ?>
                            <div class="set-address">
                                <div class="set-address-text">
                                    <a class="mono" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($url) ?></a>
                                    <span class="mono muted small"><?= e($remoteUrl($ip, $httpsPort, true)) ?></span>
                                </div>
                                <button type="button" class="icon-btn set-copy" data-copy="<?= e($url) ?>" title="Copy address" aria-label="Copy <?= e($url) ?>"><?= $icon('copy') ?></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="description">No network address found - connect to a network, or read it with <span class="mono">ipconfig</span> / <span class="mono">ip addr</span>.</p>
                <?php endif; ?>
                <p class="set-callout">
                    <?= $icon('globe', 'inline-globe') ?>
                    <span>
                    <?php if (!empty($defaultDomain)): ?>
                        These addresses open your default site <strong><?= e($defaultDomain) ?></strong>. Change it with the globe button on the <a href="/sites">Sites</a> page.
                    <?php else: ?>
                        <strong>No default site yet.</strong> Click the globe button of a site on the <a href="/sites">Sites</a> page to choose which site these addresses open.
                    <?php endif; ?>
                    </span>
                </p>
            </div>
        </section>

        <section class="card set-card">
            <?= $cardHead('globe', 'From the internet', 'port forwarding - set up in your Wi-Fi router, not here') ?>
            <div class="set-sub">
                <ol class="set-steps">
                    <li><strong>Fixed local IP.</strong> Reserve this computer's address in the router (DHCP reservation), so it doesn't change.</li>
                    <li><strong>Port forward.</strong> External port <span class="mono"><?= (int) $httpPort ?></span><?php if ($httpsPort): ?> and <span class="mono"><?= (int) $httpsPort ?></span> (HTTPS)<?php endif; ?> → this computer's local IP, same port.</li>
                    <li><strong>Test from outside.</strong> Open <span class="mono">http://&lt;your public IP&gt;<?= $httpPort === 80 ? '' : ':' . (int) $httpPort ?></span> on mobile data. If the public IP changes, set up a <strong>DDNS</strong> name in the router.</li>
                    <li><strong>Keep it running.</strong> This computer must stay on with nginx started.</li>
                </ol>
                <details class="set-details">
                    <summary>Several sites at once</summary>
                    <p class="description">Give each site its own <strong>Port</strong> on its site page and forward each port separately (<span class="mono">8081</span> → <span class="mono">8081</span>, <span class="mono">8082</span> → <span class="mono">8082</span>, …). Each port then serves exactly that site, even when reached by IP.</p>
                </details>
                <p class="remote-warn"><strong>Security:</strong> this is an Administrator-level development server, and sites send <span class="mono">Access-Control-Allow-Origin: *</span>. Exposing it to the public internet is risky - prefer a VPN, or open the ports only for short tests. The manager's own admin pages are never exposed (they listen on <span class="mono">127.0.0.1</span> only).</p>
            </div>
        </section>
    </div>

    <!-- Backup & transfer ---------------------------------------------------------------------------- -->
    <div class="set-panel-tab" id="tab-backup" data-tab="backup" role="tabpanel">
        <section class="card set-card" id="backup">
            <?= $cardHead('backup', 'Backup & transfer', 'move your whole setup to another computer, or keep a copy') ?>
            <div class="backup-grid">
                <div class="set-box">
                    <div class="set-box-head"><span class="set-icon set-icon-sm"><?= $icon('backup') ?></span><h3>Export</h3></div>
                    <p class="description">Downloads one <code>.xml</code> file with everything below. Keep it safe - it contains your certificate private keys.</p>
                    <?php if ($exportCounts): ?>
                        <ul class="set-includes">
                            <?php foreach ($exportCounts as $label => $n): ?><li><strong><?= (int) $n ?></strong> <?= e($label) ?></li><?php endforeach; ?>
                            <li>groups, project folders and settings</li>
                        </ul>
                    <?php endif; ?>
                    <a class="btn" href="/settings/export" download>Export everything</a>
                </div>
                <div class="set-box set-box-danger">
                    <div class="set-box-head"><span class="set-icon set-icon-sm set-icon-danger"><?= $icon('upload') ?></span><h3>Import</h3></div>
                    <p class="description"><strong>Replaces all current sites, groups and settings</strong> with a backup (<code>.xml</code>; older <code>.json</code> backups work too). nginx tests it first - a bad file changes nothing.</p>
                    <label class="set-field-label" for="import_bundle">1. Backup file</label>
                    <label class="set-drop" for="import_bundle">
                        <input type="file" id="import_bundle" name="bundle" accept=".xml,application/xml,text/xml,.json,application/json" form="nm-import-form" required data-import-file>
                        <span data-import-name>Choose a backup file…</span>
                    </label>
                    <label class="set-field-label" for="import_projects_dir">2. Main projects folder on this computer <span class="muted">(optional)</span></label>
                    <input type="text" class="set-input" id="import_projects_dir" name="import_projects_dir" placeholder="e.g. <?= e(($folders[0]['path'] ?? '') ?: 'D:/projects') ?> - empty keeps the backup's" form="nm-import-form" spellcheck="false">
                    <button type="submit" class="btn btn-danger" form="nm-import-form" data-import-button disabled>Import &amp; replace</button>
                    <p class="description">Afterwards, install the PHP versions on <a href="/php">PHP Versions</a> and make sure the project folders exist on this computer.</p>
                </div>
            </div>
        </section>
    </div>

    <!-- System (read-only) ---------------------------------------------------------------------------- -->
    <div class="set-panel-tab" id="tab-system" data-tab="system" role="tabpanel">
        <section class="card set-card" id="system">
            <?= $cardHead('system', 'System', 'read only - where things are and what is running') ?>
            <dl class="set-facts">
                <?php foreach ($system as $label => $value): ?>
                    <div><dt><?= e($label) ?></dt><dd class="mono"><?= e($value) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>

    <?php if ($desktopApp !== null): ?>
    <!-- Desktop app (only inside the app: its links are handled by the app) ------------------------- -->
    <div class="set-panel-tab" id="tab-desktop-app" data-tab="desktop-app" role="tabpanel">
        <section class="card set-card" id="desktop-app">
            <?= $cardHead('app', 'Desktop app', 'updates come from GitHub releases') ?>
            <div class="set-row">
                <div class="set-label"><span class="set-title">Version</span><p>Sites, certificates and settings are kept on update.</p></div>
                <div class="set-control">
                    <span class="mono set-version"><?= e($desktopApp) ?></span>
                    <div class="set-actions">
                        <a class="btn" href="<?= e(\NginxManager\Support\DesktopApp::CHECK_UPDATES_URL) ?>">Check for updates</a>
                        <a class="btn btn-secondary" href="<?= e(\NginxManager\Support\DesktopApp::SETTINGS_URL) ?>">App settings</a>
                    </div>
                    <p class="description">Opens the app's Settings window and checks for a new version; <b>Update now</b> installs it.</p>
                </div>
            </div>
        </section>
    </div>
    <?php endif; ?>

    <div class="savebar" data-savebar>
        <span class="savebar-note" data-dirty-note role="status">Changes apply to nginx right after saving.</span>
        <span class="savebar-actions">
            <button type="button" class="btn btn-secondary" data-discard hidden>Discard</button>
            <button type="submit" class="btn" title="Save (Ctrl+S)">Save Changes</button>
        </span>
    </div>
</form>

<!-- Import is its own form (file upload + replace) so it is never sent with "Save Changes". -->
<form id="nm-import-form" method="post" action="/settings/import" enctype="multipart/form-data" hidden
      data-confirm-dialog="Import this backup?"
      data-confirm-text="This replaces ALL current sites, groups, PHP versions and settings on this computer with the ones in the backup. Your current setup is restored automatically only if nginx rejects the import."
      data-confirm-button="Import & replace">
    <?= csrf_field() ?>
</form>
<script>
(function () {
    'use strict';
    var form = document.getElementById('nm-settings-form');
    var note = form.querySelector('[data-dirty-note]');
    var discard = form.querySelector('[data-discard]');
    var savebar = form.querySelector('[data-savebar]');
    var dirty = false;
    var store = {
        get: function (k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.sessionStorage.setItem(k, v); } catch (e) { /* private mode */ } }
    };

    // -- tabs ------------------------------------------------------------------------------------
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-tab]'));
    var links = Array.prototype.slice.call(document.querySelectorAll('[data-tab-link]'));
    document.documentElement.classList.add('set-js');
    function show(id, focusTarget) {
        var target = id ? document.getElementById(id) : null;
        var panel = target ? target.closest('[data-tab]') : null;
        if (!panel) { panel = panels[0]; }
        var name = panel.getAttribute('data-tab');
        panels.forEach(function (p) { p.hidden = p !== panel; });
        links.forEach(function (a) {
            var on = a.getAttribute('data-tab-link') === name;
            a.classList.toggle('is-active', on);
            a.setAttribute('aria-selected', on ? 'true' : 'false');
            a.tabIndex = on ? 0 : -1;
        });
        savebar.hidden = !panel.hasAttribute('data-editable') && !dirty;
        store.set('nm-settings-tab', name);
        if (target && target !== panel && target.id !== name) { target.scrollIntoView({ block: 'start' }); }
        else { window.scrollTo(0, 0); }
        if (focusTarget) { focusTarget.focus(); }
    }
    links.forEach(function (a, i) {
        a.addEventListener('click', function (ev) {
            ev.preventDefault();
            history.replaceState(null, '', '#' + a.getAttribute('data-tab-link'));
            show(a.getAttribute('data-tab-link'));
        });
        a.addEventListener('keydown', function (ev) {   // arrow keys move between tabs
            var d = ev.key === 'ArrowRight' ? 1 : ev.key === 'ArrowLeft' ? -1 : 0;
            if (!d) { return; }
            ev.preventDefault();
            var next = links[(i + d + links.length) % links.length];
            history.replaceState(null, '', '#' + next.getAttribute('data-tab-link'));
            show(next.getAttribute('data-tab-link'), next);
        });
    });
    window.addEventListener('hashchange', function () { show(location.hash.slice(1)); });
    show(location.hash.slice(1) || store.get('nm-settings-tab') || 'general');

    // -- unsaved changes ---------------------------------------------------------------------------
    function markDirty(ev) {
        if (ev && ev.target && ev.target.getAttribute && ev.target.getAttribute('form') === 'nm-import-form') { return; }
        if (dirty) { return; }
        dirty = true;
        form.classList.add('is-dirty');
        note.textContent = 'You have unsaved changes.';
        discard.hidden = false;
        savebar.hidden = false;
    }
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (ev) { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });
    discard.addEventListener('click', function () { dirty = false; location.reload(); });
    document.addEventListener('keydown', function (ev) {   // Ctrl+S / Cmd+S saves
        if ((ev.ctrlKey || ev.metaKey) && (ev.key === 's' || ev.key === 'S')) {
            ev.preventDefault();
            dirty = false;
            form.requestSubmit ? form.requestSubmit() : form.submit();
        }
    });

    // -- rows: add, remove (folders can be undone until saved) -------------------------------------
    document.addEventListener('click', function (ev) {
        var add = ev.target.closest('[data-add-row]');
        if (add) {
            var target = document.querySelector(add.dataset.target);
            target.appendChild(document.querySelector(add.dataset.addRow).content.cloneNode(true));
            var inputs = target.querySelectorAll('input[type=text]');
            if (inputs.length) { inputs[inputs.length - 1].focus(); }
            markDirty();
            return;
        }
        var rm = ev.target.closest('[data-remove-row]');
        if (rm) { rm.closest('.set-line').remove(); markDirty(); return; }
        var rf = ev.target.closest('[data-remove-folder]');
        if (rf) {
            var row = rf.closest('.set-folder');
            if (row.classList.contains('is-new')) { row.remove(); markDirty(); return; }
            var removing = !row.classList.contains('is-removed');
            row.classList.toggle('is-removed', removing);
            // disabled fields are not sent, so the folder is removed when you save
            row.querySelectorAll('input').forEach(function (i) { i.disabled = removing; });
            rf.textContent = removing ? 'Undo' : 'Remove';
            markDirty();
            return;
        }
        var copy = ev.target.closest('[data-copy]');
        if (copy) {
            var text = copy.getAttribute('data-copy');
            var done = function () { copy.classList.add('is-copied'); copy.title = 'Copied'; setTimeout(function () { copy.classList.remove('is-copied'); copy.title = 'Copy address'; }, 1500); };
            if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, function () {}); }
        }
    });
    document.querySelectorAll('.choice input').forEach(function (r) {
        r.addEventListener('change', function () {
            r.closest('.set-choices').querySelectorAll('.choice').forEach(function (c) { c.classList.toggle('on', c.querySelector('input').checked); });
        });
    });

    // -- live "folder found?" while typing ------------------------------------------------------------
    var timers = new WeakMap();
    form.addEventListener('input', function (ev) {
        var input = ev.target.closest('[data-folder-check]');
        if (!input) { return; }
        var box = input.closest('.set-folder, .set-line');
        var badge = box && box.querySelector('[data-folder-state]');
        if (!badge) { return; }
        clearTimeout(timers.get(input));
        timers.set(input, setTimeout(function () {
            fetch('/settings/check-folder?path=' + encodeURIComponent(input.value), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (s) {
                    badge.className = 'set-state' + (s.state === 'ok' ? ' is-ok' : s.state === 'empty' ? '' : s.state === 'missing' ? ' is-bad' : ' is-warn');
                    badge.textContent = s.state === 'empty' ? '' : (s.state === 'ok' ? '✓ ' : s.state === 'missing' ? '✕ ' : '! ') + s.message;
                })
                .catch(function () {});
        }, 350));
    });

    // -- time zone: show the current time in the chosen zone ------------------------------------------
    var zone = document.querySelector('[data-zone-select]');
    var zoneNow = document.querySelector('[data-zone-now]');
    function zoneTime() {
        try {
            zoneNow.textContent = 'Now in this zone: ' + new Intl.DateTimeFormat(undefined, { timeZone: zone.value, dateStyle: 'medium', timeStyle: 'short' }).format(new Date());
        } catch (e) { zoneNow.textContent = ''; }
    }
    if (zone && zoneNow) { zone.addEventListener('change', zoneTime); zoneTime(); }

    // -- import: name + size of the chosen file; the button waits for a file ---------------------------
    var file = document.querySelector('[data-import-file]');
    if (file) {
        file.addEventListener('change', function () {
            var f = file.files && file.files[0];
            document.querySelector('[data-import-name]').textContent = f ? f.name + ' · ' + (f.size / 1024).toFixed(f.size < 10240 ? 1 : 0) + ' KB' : 'Choose a backup file…';
            file.closest('.set-drop').classList.toggle('has-file', !!f);
            document.querySelector('[data-import-button]').disabled = !f;
        });
    }
})();
</script>
