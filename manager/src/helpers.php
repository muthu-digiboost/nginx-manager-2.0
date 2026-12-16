<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : helpers.php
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
 * File: manager/src/helpers.php
 * Purpose: Small global functions used by views and controllers.
 * Responsibilities:
 *   - e()          HTML-escape every value printed in a view (ENT_QUOTES, UTF-8)
 *   - url()        build an app URL; path segments are rawurlencoded by the caller
 *   - csrf_field() hidden input carrying the session CSRF token
 *   - active()     "active" CSS class for the sidebar link of the current section
 *   - tail_file()  last N lines of a (possibly huge) log file without reading it all
 * Used by: views/*, controllers
 */

declare(strict_types=1);

use NginxManager\Http\Csrf;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function url(string $path = '/', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    return $query ? $path . '?' . http_build_query($query) : $path;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/** Returns "active" when the current request path is $prefix or below it. */
function active(string $prefix): string
{
    $path = $GLOBALS['__requestPath'] ?? '/';
    if ($prefix === '/') {
        return $path === '/' ? 'active' : '';
    }
    return ($path === $prefix || str_starts_with($path, $prefix . '/')) ? 'active' : '';
}

/**
 * Last $lines lines of a text file, reading backwards in 8 KB chunks so a 2 GB
 * access.log costs the same as a small one. Returns '' for missing/unreadable files.
 */
function tail_file(string $path, int $lines = 200): string
{
    if (!is_file($path) || !is_readable($path)) {
        return '';
    }
    $fh = fopen($path, 'rb');
    if ($fh === false) {
        return '';
    }
    $size = (int) fstat($fh)['size'];
    $chunk = 8192;
    $buffer = '';
    $pos = $size;
    while ($pos > 0 && substr_count($buffer, "\n") <= $lines) {
        $read = min($chunk, $pos);
        $pos -= $read;
        fseek($fh, $pos);
        $buffer = fread($fh, $read) . $buffer;
    }
    fclose($fh);
    $all = preg_split("/\r?\n/", rtrim($buffer, "\r\n")) ?: [];
    return implode("\n", array_slice($all, -$lines));
}

/**
 * URL of a file in manager/public with its modification time appended, so browsers
 * fetch the new CSS/JS right after an update instead of a stale cached copy.
 */
function asset(string $path): string
{
    $path = '/' . ltrim($path, '/');
    $file = \NginxManager\Support\Paths::in('manager', 'public', $path);
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/**
 * The shared line-icon set (24x24, stroke) used in card headers, tabs and buttons.
 * Unknown names return '' so a typo never breaks a page.
 */
function icon(string $name, string $class = ''): string
{
    static $paths = [
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'folder'   => '<path d="M3 7h7l2 2h9v10H3z"/>',
        'php'      => '<path d="M12 2l9 5v10l-9 5-9-5V7z"/><path d="M12 22V12M21 7l-9 5-9-5"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'system'   => '<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/>',
        'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5M4 19h16"/>',
        'upload'   => '<path d="M12 15V3M7 8l5-5 5 5M4 19h16"/>',
        'refresh'  => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5"/>',
        'puzzle'   => '<path d="M9 3h6v4h4v6h-4v4H9v-4H5V7h4z"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'server'   => '<rect x="3" y="4" width="18" height="7" rx="1"/><rect x="3" y="13" width="18" height="7" rx="1"/><path d="M7 7.5h.01M7 16.5h.01"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'pin'      => '<path d="M9 3h6l-1 6 4 3v2h-5v7l-1 1-1-1v-7H6v-2l4-3z"/>',
        'rocket'   => '<path d="M5 15c-1 2-1 4-1 4s2 0 4-1M14 4c3 0 6 3 6 6l-6 6-6-6 6-6zM9 14l-3 1 2-4M10 15l-1 3 4-2"/>',
        'check'    => '<path d="M5 12l5 5 9-10"/>',
        'terminal' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9l3 3-3 3M12 15h5"/>',
    ];
    if (!isset($paths[$name])) {
        return '';
    }
    return '<svg' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}

/** Card header with an icon tile, title, optional subtitle and optional actions (trusted HTML). */
function card_head(string $icon, string $title, string $subtitle = '', string $actions = ''): string
{
    return '<header class="set-head"><span class="set-icon">' . icon($icon) . '</span>'
        . '<div class="set-head-text"><h2>' . e($title) . '</h2>' . ($subtitle !== '' ? '<p>' . e($subtitle) . '</p>' : '') . '</div>'
        . ($actions !== '' ? '<div class="set-head-actions">' . $actions . '</div>' : '')
        . '</header>';
}
