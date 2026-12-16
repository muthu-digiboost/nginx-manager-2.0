<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : NetworkInfoTest.php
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
 * File: tests/Support/NetworkInfoTest.php
 * Purpose: LAN address detection for the Remote access helper: keep usable IPv4 addresses,
 *          drop loopback / link-local / IPv6, and list private LAN addresses first.
 */

declare(strict_types=1);

use NginxManager\Support\NetworkInfo;

function ifaces(array $addresses): array
{
    return ['eth0' => ['unicast' => array_map(static fn($a) => ['family' => 2, 'address' => $a], $addresses)]];
}

test('lanAddresses keeps usable IPv4 and drops loopback, link-local and IPv6', function () {
    $ips = NetworkInfo::lanAddresses(ifaces(['127.0.0.1', '169.254.1.2', '0.0.0.0', '::1', 'fe80::1', '192.168.1.50']));
    assertSame(['192.168.1.50'], $ips);
});

test('lanAddresses lists private LAN addresses before a public one', function () {
    $ips = NetworkInfo::lanAddresses(ifaces(['203.0.113.7', '10.0.0.4', '192.168.0.9']));
    assertSame(['192.168.0.9', '10.0.0.4', '203.0.113.7'], $ips);
});

test('lanAddresses de-duplicates addresses seen on several interfaces', function () {
    $two = [
        'eth0' => ['unicast' => [['address' => '192.168.1.10']]],
        'wifi' => ['unicast' => [['address' => '192.168.1.10'], ['address' => '10.1.1.1']]],
    ];
    assertSame(['192.168.1.10', '10.1.1.1'], NetworkInfo::lanAddresses($two));
});

test('lanAddresses returns nothing for an empty interface list', function () {
    assertSame([], NetworkInfo::lanAddresses([]));
});
