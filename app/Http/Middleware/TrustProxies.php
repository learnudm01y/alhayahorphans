<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * Site is served through Cloudflare, so without this list Laravel reads
     * $_SERVER['REMOTE_ADDR'] as a shared Cloudflare edge address. That single
     * address then keys every IP-bound feature — most visibly the route
     * throttles, whose 10/min budget was shared by all visitors at once.
     *
     * '*' is deliberately not used: the origin also answers direct connections,
     * so trusting any peer would let a client forge X-Forwarded-For and both
     * evade the throttles and poison the logged address. Only the ranges below
     * are believed, and they are Cloudflare's published IPv4/IPv6 set.
     *
     * Source: https://api.cloudflare.com/client/v4/ips (also www.cloudflare.com/ips-v4|v6)
     * Cloudflare adds ranges over time; re-check this list when edge IPs change.
     *
     * @var array<int, string>
     */
    protected $proxies = [
        // IPv4
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        // IPv6
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;
}
