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

/* View: settings/index | Settings with a section menu on the left and a sticky Save bar.
   Data: $folders (list of {name, var, path, main}), $usage (var => sites), $extraPath (list),
         $openssl (setting), $opensslFound (?string), $ts, $timezone, $zones, $system (label => value),
         $desktopApp (?string: the app's version when shown inside the desktop app),
         $lanIps (list<string>), $httpPort, $httpsPort (int), $defaultDomain (?string) - Remote access
   Layout: every section is a card with an icon header; settings are rows of
           "label + help" on the left and the control on the right (.set-row). */
$desktopApp = $desktopApp ?? null;
$lanIps = $lanIps ?? [];
$httpPort = $httpPort ?? 80;
$httpsPort = $httpsPort ?? 443;
$defaultDomain = $defaultDomain ?? null;
$folders = $folders ?? [];
$exists = static fn(string $p): bool => $p !== '' && is_dir($p);
$isWindows = \NginxManager\Support\Platform::isWindows();

// section id => [menu label, subtitle, svg icon]
$icons = [
    'general'      => ['General', 'time zone', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
    'folders'      => ['Project folders', 'sites point to a folder inside one of these', '<path d="M3 7h7l2 2h9v10H3z"/>'],
    'php'          => ['PHP', $isWindows ? 'builds, DLL folders and terminal commands' : 'Homebrew', '<path d="M12 2l9 5v10l-9 5-9-5V7z"/><path d="M12 22V12M21 7l-9 5-9-5"/>'],
    'certificates' => ['Certificates', 'OpenSSL used to create HTTPS certificates', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>'],
    'system'       => ['System', 'read only', '<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/>'],
    'remote'       => ['Remote access', 'reach a site from another device', '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>'],
    'backup'       => ['Backup & transfer', 'move your whole setup to another computer', '<path d="M12 3v12M7 10l5 5 5-5M4 19h16"/>'],
];
if ($desktopApp !== null) {
    $icons['desktop-app'] = ['Desktop app', 'updates come from GitHub releases', '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M7 6.5h.01M10 6.5h.01"/>'];
}
$head = static function (string $id) use ($icons): string {
    [$label, $sub, $svg] = $icons[$id];
    return '<header class="set-head"><span class="set-icon"><svg viewBox="0 0 24 24" aria-hidden="true">' . $svg . '</svg></span>'
         . '<div><h2>' . e($label) . '</h2><p>' . e($sub) . '</p></div></header>';
};
$status = static fn(bool $ok, string $yes = 'Found', string $no = 'Not found'): string =>
    '<span class="pill ' . ($ok ? 'pill-ok' : 'pill-bad') . '">' . ($ok ? '✓ ' . $yes : '✕ ' . $no) . '</span>';
$remoteUrl = static function (string $ip, int $port, bool $https): string {
    return ($https ? 'https' : 'http') . '://' . $ip . ($port === ($https ? 443 : 80) ? '' : ':' . $port);
};
$globe = '<svg class="inline-globe" viewBox="0 0 24 24" aria-hidden="true">' . $icons['remote'][2] . '</svg>';
?>
<form method="post" action="/settings" class="settings-layout" id="nm-settings-form">
    <?= csrf_field() ?>
    <nav class="settings-nav" aria-label="Settings sections">
        <?php foreach ($icons as $id => [$label, , $svg]): ?>
            <a href="#<?= e($id) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><?= $svg ?></svg><span><?= e($label) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <div class="settings-sections">
        <!-- General ------------------------------------------------------------ -->
        <section class="card set-card" id="general">
            <?= $head('general') ?>
            <div class="set-row">
                <div class="set-label"><label for="timezone">Time zone</label><p>Used for dates and times shown in the manager.</p></div>
                <div class="set-control">
                    <select id="timezone" name="timezone" class="set-input">
                        <?php foreach ($zones as $z): ?>
                            <option value="<?= e($z) ?>" <?= $z === $timezone ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $z)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </section>

        <!-- Project folders ----------------------------------------------------- -->
        <section class="card set-card" id="folders">
            <?= $head('folders') ?>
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
                                <span class="mono muted">$<?= e($f['var']) ?></span>
                            </div>
                            <input type="text" class="set-input" name="<?= $f['main'] ? 'projects_dir' : 'extra_folder[]' ?>" value="<?= e($f['path']) ?>" placeholder="<?= $f['main'] ? 'E:/projects' : 'D:/projects' ?>" aria-label="Folder path">
                        </div>
                        <div class="set-folder-side">
                            <?php if ($f['path'] !== ''): ?><?= $status($exists($f['path'])) ?><?php endif; ?>
                            <span class="set-count" title="Sites using this folder"><?= $used ?> site<?= $used === 1 ? '' : 's' ?></span>
                            <?php if (!$f['main'] && $used === 0): ?>
                                <button type="button" class="icon-btn" data-remove-row title="Remove folder">✕</button>
                            <?php elseif (!$f['main']): ?>
                                <span class="icon-btn-spacer" title="In use - move its sites first"></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <template id="folder-template">
                <div class="set-folder">
                    <input type="hidden" name="extra_name[]" value="">
                    <div class="set-folder-main">
                        <div class="set-folder-meta"><span class="muted small">New folder - its name is set when you save</span></div>
                        <input type="text" class="set-input" name="extra_folder[]" placeholder="D:/projects" aria-label="Folder path">
                    </div>
                    <div class="set-folder-side"><button type="button" class="icon-btn" data-remove-row title="Remove folder">✕</button></div>
                </div>
            </template>
            <div class="set-foot">
                <button type="button" class="btn btn-ghost btn-sm" data-add-row="#folder-template" data-target="#folder-rows">+ Add folder</button>
                <span class="muted small">A folder that sites still use can't be removed.</span>
            </div>
        </section>

        <!-- PHP --------------------------------------------------------------------- -->
        <section class="card set-card" id="php">
            <?= $head('php') ?>
            <?php if (!$isWindows): ?>
                <p class="set-note">PHP versions come from Homebrew; add and update them on <a href="/php">PHP Versions</a>.
                    The manager's own PHP is chosen there too (Manager PHP).</p>
            <?php else: ?>
                <div class="set-row">
                    <div class="set-label"><span class="set-title">Default build</span><p>Used when you install a new PHP version.</p></div>
                    <div class="set-control row">
                        <label class="choice <?= $ts === 'ts' ? 'on' : '' ?>"><input type="radio" name="php_ts" value="ts" <?= $ts === 'ts' ? 'checked' : '' ?>> <strong>Thread safe</strong> <span class="muted">TS</span></label>
                        <label class="choice <?= $ts === 'nts' ? 'on' : '' ?>"><input type="radio" name="php_ts" value="nts" <?= $ts === 'nts' ? 'checked' : '' ?>> <strong>Non thread safe</strong> <span class="muted">NTS</span></label>
                    </div>
                </div>
                <div class="set-row">
                    <div class="set-label"><span class="set-title">Extra folders on PATH</span><p>DLL folders some extensions need, e.g. the Oracle Instant Client for oci8.</p></div>
                    <div class="set-control">
                        <div id="path-rows" class="stack">
                            <?php foreach ($extraPath ?: [''] as $p): ?>
                                <div class="row set-line">
                                    <input type="text" class="set-input" name="php_path[]" value="<?= e($p) ?>" placeholder="Folder with extra DLLs" aria-label="Folder">
                                    <?php if ($p !== ''): ?><?= $status($exists($p)) ?><?php endif; ?>
                                    <button type="button" class="icon-btn" data-remove-row title="Remove">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <template id="path-template">
                            <div class="row set-line">
                                <input type="text" class="set-input" name="php_path[]" placeholder="Folder" aria-label="Folder">
                                <button type="button" class="icon-btn" data-remove-row title="Remove">✕</button>
                            </div>
                        </template>
                        <button type="button" class="btn btn-ghost btn-sm" data-add-row="#path-template" data-target="#path-rows" style="margin-top: 8px">+ Add folder</button>
                    </div>
                </div>
                <div class="set-row">
                    <div class="set-label"><label for="cli_bin_dir">Terminal commands</label><p>One command per installed PHP for cmd, PowerShell and Git Bash. Empty = off.</p></div>
                    <div class="set-control">
                        <input type="text" class="set-input" id="cli_bin_dir" name="cli_bin_dir" value="<?= e($cliBinDir ?? '') ?>" placeholder="Folder on your PATH, e.g. E:/servers/bin">
                        <p class="description">
                            Commands: <?php if (!empty($cliNames)): ?><?= implode(' ', array_map(static fn($n) => '<code>' . e($n) . '</code>', $cliNames)) ?><?php else: ?>none yet<?php endif; ?>
                            (e.g. <code><?= e(!empty($cliNames) ? end($cliNames) : 'php85') ?> -v</code>).
                            Written again on every start and after a PHP install; files of your own with the same name are never overwritten.
                        </p>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- Certificates ------------------------------------------------------------- -->
        <section class="card set-card" id="certificates">
            <?= $head('certificates') ?>
            <div class="set-row">
                <div class="set-label"><label for="openssl_bin">OpenSSL</label><p>Leave empty to detect it automatically.</p></div>
                <div class="set-control">
                    <input type="text" class="set-input" id="openssl_bin" name="openssl_bin" value="<?= e($openssl) ?>" placeholder="Detected automatically">
                    <p class="description">
                        <?php if ($opensslFound): ?><?= $status(true, 'In use') ?> <code><?= e($opensslFound) ?></code>
                        <?php else: ?><?= $status(false) ?> <?= $isWindows ? 'Install Git for Windows' : 'Run <code>brew install openssl@3</code>' ?> or enter the path.<?php endif; ?>
                    </p>
                </div>
            </div>
        </section>

        <!-- System (read-only) -------------------------------------------------------- -->
        <section class="card set-card" id="system">
            <?= $head('system') ?>
            <dl class="set-facts">
                <?php foreach ($system as $label => $value): ?>
                    <div><dt><?= e($label) ?></dt><dd class="mono"><?= e($value) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>

        <!-- Remote access ------------------------------------------------------------- -->
        <section class="card set-card" id="remote">
            <?= $head('remote') ?>
            <div class="set-sub">
                <h3>On the same Wi-Fi / network</h3>
                <?php if (!empty($lanIps)): ?>
                    <p class="description">Open one of these addresses from a phone or another PC:</p>
                    <div class="set-addresses">
                        <?php foreach ($lanIps as $ip): ?>
                            <div class="set-address">
                                <a class="mono" href="<?= e($remoteUrl($ip, $httpPort, false)) ?>" target="_blank" rel="noopener"><?= e($remoteUrl($ip, $httpPort, false)) ?></a>
                                <span class="mono muted small"><?= e($remoteUrl($ip, $httpsPort, true)) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="description">No network address detected - connect to a network, or read it with <span class="mono">ipconfig</span> / <span class="mono">ip addr</span>.</p>
                <?php endif; ?>
                <p class="set-callout">
                    <?= $globe ?>
                    <?php if (!empty($defaultDomain)): ?>
                        Requests by IP address are answered by your default site <strong><?= e($defaultDomain) ?></strong>. Change it with the globe button on the <a href="/sites">Sites</a> page.
                    <?php else: ?>
                        No default site yet: click the globe button of a site on the <a href="/sites">Sites</a> page to choose which one answers requests by IP address.
                    <?php endif; ?>
                </p>
            </div>

            <div class="set-sub">
                <h3>From anywhere on the internet <span class="muted small">(set up in your router)</span></h3>
                <ol class="set-steps">
                    <li><strong>Fixed local IP</strong> for this computer (a DHCP reservation in the router), so the address above doesn't change.</li>
                    <li><strong>Port forward</strong> external port <span class="mono"><?= (int) $httpPort ?></span><?php if ($httpsPort): ?> and <span class="mono"><?= (int) $httpsPort ?></span> (HTTPS)<?php endif; ?> → this computer's local IP, same port.</li>
                    <li><strong>Open</strong> <span class="mono">http://&lt;your public IP&gt;<?= $httpPort === 80 ? '' : ':' . (int) $httpPort ?></span> from outside. If the public IP changes, set up a <strong>DDNS</strong> name in the router.</li>
                    <li><strong>Keep</strong> this computer on and nginx running.</li>
                </ol>
                <p class="description">Several sites at once: give each its own <strong>Port</strong> on its site page and forward each port separately (<span class="mono">8081</span> → <span class="mono">8081</span>, <span class="mono">8082</span> → <span class="mono">8082</span>, …). Each port then serves exactly that site.</p>
                <p class="remote-warn"><strong>Security:</strong> this is an Administrator-level development server, and sites send <span class="mono">Access-Control-Allow-Origin: *</span>. Exposing it to the public internet is risky - prefer a VPN, or open the ports only for short tests. The manager's own admin pages are never exposed (they listen on <span class="mono">127.0.0.1</span> only).</p>
            </div>
        </section>

        <!-- Backup & transfer -------------------------------------------------------- -->
        <section class="card set-card" id="backup">
            <?= $head('backup') ?>
            <div class="backup-grid">
                <div class="set-panel">
                    <h3>Export</h3>
                    <p class="description">One <code>.xml</code> file with <strong>every site, group, PHP version, project folder and certificate</strong>. Keep it safe - it contains your certificate private keys.</p>
                    <a class="btn" href="/settings/export" download>Export everything</a>
                </div>
                <div class="set-panel set-panel-danger">
                    <h3>Import</h3>
                    <p class="description">Makes this computer match a backup (<code>.xml</code>; older <code>.json</code> backups work too). nginx is tested first, so a bad file changes nothing.</p>
                    <label class="set-field-label" for="import_projects_dir">Main projects folder on this computer <span class="muted">(optional)</span></label>
                    <input type="text" class="set-input" id="import_projects_dir" name="import_projects_dir" placeholder="e.g. <?= e(($folders[0]['path'] ?? '') ?: 'D:/projects') ?> - empty keeps the backup's" form="nm-import-form">
                    <label class="set-field-label" for="import_bundle">Backup file</label>
                    <input type="file" class="set-file" id="import_bundle" name="bundle" accept=".xml,application/xml,text/xml,.json,application/json" form="nm-import-form" required>
                    <div class="set-panel-actions">
                        <button type="submit" class="btn btn-danger" form="nm-import-form">Import &amp; replace</button>
                    </div>
                    <p class="description"><strong>Replaces all current sites, groups and settings.</strong> Afterwards, install the PHP versions on <a href="/php">PHP Versions</a> and make sure the project folders exist on this computer.</p>
                </div>
            </div>
        </section>

        <?php if ($desktopApp !== null): ?>
        <!-- Desktop app (only inside the app: its links are handled by the app) --------------- -->
        <section class="card set-card" id="desktop-app">
            <?= $head('desktop-app') ?>
            <div class="set-row">
                <div class="set-label"><span class="set-title">Version</span><p>Sites, certificates and settings are kept on update.</p></div>
                <div class="set-control">
                    <span class="mono set-version"><?= e($desktopApp) ?></span>
                    <div class="row" style="margin-top: 8px">
                        <a class="btn" href="<?= e(\NginxManager\Support\DesktopApp::CHECK_UPDATES_URL) ?>">Check for updates</a>
                        <a class="btn btn-secondary" href="<?= e(\NginxManager\Support\DesktopApp::SETTINGS_URL) ?>">App settings</a>
                    </div>
                    <p class="description">Opens the app's Settings window and checks for a new version; <b>Update now</b> installs it.</p>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </div>

    <div class="savebar">
        <span class="savebar-note" data-dirty-note>Changes apply to nginx immediately after saving.</span>
        <button type="submit" class="btn">Save Changes</button>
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
    function markDirty(ev) {
        // fields of the import form live in this page too; they don't count as settings changes
        if (ev && ev.target && ev.target.getAttribute && ev.target.getAttribute('form') === 'nm-import-form') { return; }
        form.classList.add('is-dirty');
        note.textContent = 'You have unsaved changes.';
    }
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    document.addEventListener('click', function (ev) {
        var add = ev.target.closest('[data-add-row]');
        if (add) {
            var tpl = document.querySelector(add.dataset.addRow);
            var target = document.querySelector(add.dataset.target);
            target.appendChild(tpl.content.cloneNode(true));
            var inputs = target.querySelectorAll('input[type=text]');
            if (inputs.length) { inputs[inputs.length - 1].focus(); }
            markDirty();
        }
        var rm = ev.target.closest('[data-remove-row]');
        if (rm) {
            var row = rm.closest('.set-folder') || rm.closest('.row');
            row.parentNode.removeChild(row);
            markDirty();
        }
    });
    document.querySelectorAll('.choice input').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('.choice').forEach(function (c) { c.classList.toggle('on', c.querySelector('input').checked); });
        });
    });
    // Highlight the section in view in the left menu.
    var links = document.querySelectorAll('.settings-nav a');
    var obs = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
            if (en.isIntersecting) {
                links.forEach(function (a) { a.classList.toggle('current', a.getAttribute('href') === '#' + en.target.id); });
            }
        });
    }, { rootMargin: '-40% 0px -55% 0px' });
    document.querySelectorAll('.settings-sections > section').forEach(function (s) { obs.observe(s); });
})();
</script>
