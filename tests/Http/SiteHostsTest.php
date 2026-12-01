<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : SiteHostsTest.php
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
 * File: tests/Http/SiteHostsTest.php
 * Purpose: Domains added to an existing site (e.g. a second name like x.wip.example.net) also
 *          get a hosts file entry - when the site's main domain is in the hosts file.
 */

declare(strict_types=1);

use NginxManager\Controllers\SitesController;

test('names added to a site get hosts entries when its main domain is in the hosts file', function () {
    $old = ['arsad21-local.example.net'];
    $new = ['arsad21-local.example.net', 'arsad21.wip.example.net'];
    assertSame(['arsad21.wip.example.net'], SitesController::hostsToAdd($old, $new, true));
});

test('no hosts entries when the site does not use the hosts file, or nothing was added', function () {
    assertSame([], SitesController::hostsToAdd(['a.test'], ['a.test', 'b.test'], false));
    assertSame([], SitesController::hostsToAdd(['a.test', 'b.test'], ['a.test'], true));     // removed only
    assertSame([], SitesController::hostsToAdd(['a.test'], ['a.test'], true));
});

test('wildcard names are never written to the hosts file', function () {
    assertSame(['b.test'], SitesController::hostsToAdd(['a.test'], ['a.test', '*.a.test', 'b.test'], true));
});
