<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : UiHelpersTest.php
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
 * File: tests/Support/UiHelpersTest.php
 * Purpose: icon() and card_head() - the shared icon set and the icon card header used by the
 *          Dashboard, PHP Versions, PHP Extensions and Settings pages.
 */

declare(strict_types=1);

test('icon() returns an inline svg for a known name and nothing for an unknown one', function () {
    $svg = icon('php', 'x');
    assertTrue(str_starts_with($svg, '<svg class="x" viewBox="0 0 24 24" aria-hidden="true">'));
    assertSame('', icon('no-such-icon'));
});

test('card_head() escapes the title and subtitle and keeps the actions html', function () {
    $html = card_head('php', 'PHP <8>', 'a & b', '<a class="btn" href="/x">Go</a>');
    assertTrue(str_contains($html, '<h2>PHP &lt;8&gt;</h2>'));
    assertTrue(str_contains($html, '<p>a &amp; b</p>'));
    assertTrue(str_contains($html, '<div class="set-head-actions"><a class="btn" href="/x">Go</a></div>'));
    assertTrue(!str_contains(card_head('php', 'T'), 'set-head-actions'));
    assertTrue(!str_contains(card_head('php', 'T'), '<p>'));
});
