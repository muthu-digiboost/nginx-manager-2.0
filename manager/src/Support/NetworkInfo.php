<?php
/******************************************************************************
 *
 *  Project : nginx-manager-2.0
 *  File    : NetworkInfo.php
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
 * File: manager/src/Support/NetworkInfo.php
 * Purpose: Read-only look at this computer's own network addresses, for the "Remote access"
 *          helper on the Settings page (so the user can reach a site from another device by IP).
 * Responsibilities: lanAddresses() - the machine's IPv4 addresses, loopback and link-local
 *          removed, private LAN ranges (192.168.*, 10.*, 172.16-31.*) listed first.
 * Used by: SettingsController (Remote access card)
 * Notes: pure read of the local interfaces (net_get_interfaces); no network traffic. The
 *        interface list can be passed in for tests.
 */

declare(strict_types=1);

namespace NginxManager\Support;

final class NetworkInfo
{
    /**
     * This computer's usable IPv4 addresses, best first (a private LAN address before a public
     * one). Loopback (127.*), link-local (169.254.*) and 0.0.0.0 are left out.
     *
     * @param ?array $interfaces  net_get_interfaces() shape; defaults to the real interfaces
     * @return list<string>
     */
    public static function lanAddresses(?array $interfaces = null): array
    {
        $autodetect = $interfaces === null;
        if ($autodetect) {
            $interfaces = (function_exists('net_get_interfaces') ? net_get_interfaces() : []) ?: [];
        }

        $ranked = [];
        foreach ($interfaces as $iface) {
            foreach ((array) ($iface['unicast'] ?? []) as $unicast) {
                $ip = (string) ($unicast['address'] ?? '');
                if (self::isUsable($ip) && !isset($ranked[$ip])) {
                    $ranked[$ip] = self::rank($ip);
                }
            }
        }
        // Only fall back to the host name when we auto-detected and the interfaces gave nothing;
        // a caller that passes its own (even empty) list gets exactly that list back.
        if (!$ranked && $autodetect) {
            $host = @gethostbyname(gethostname() ?: '');
            if (self::isUsable($host)) {
                $ranked[$host] = self::rank($host);
            }
        }
        asort($ranked);   // lower rank first, stable for equal ranks
        return array_keys($ranked);
    }

    private static function isUsable(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && !str_starts_with($ip, '127.')
            && !str_starts_with($ip, '169.254.')
            && $ip !== '0.0.0.0';
    }

    /** 0 = home/office LAN, 1 = other private range, 2 = public - so LAN addresses show first. */
    private static function rank(string $ip): int
    {
        if (str_starts_with($ip, '192.168.')) {
            return 0;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE) === false) {
            return 1;   // a private range (10.*, 172.16-31.*)
        }
        return 2;
    }
}
