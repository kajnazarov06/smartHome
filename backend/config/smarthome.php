<?php

declare(strict_types=1);

// A positive whole number from the env, or the default (an empty or invalid value must not disable a limit).
$positiveInt = fn (string $key, int $default): int => filter_var(env($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: $default;

return [

    /*
    | Accounts: the first one is the owner; later ones are members who sign up through a
    | single-use invitation link created by the owner. {token} is replaced in `url` (a frontend route).
    */
    'invitations' => [
        'ttl_minutes' => $positiveInt('INVITATION_TTL_MINUTES', 1440),
        'url' => env('INVITATION_URL', rtrim((string) env('APP_URL', 'http://localhost:8080'), '/').'/invite/{token}'),
        // Used or expired invitations are deleted this many days after expiry (model:prune).
        'retention_days' => $positiveInt('INVITATION_RETENTION_DAYS', 30),
    ],

    /*
    | Requests per minute. Login is per login name + IP; the others per user (or IP when signed out).
    | Pairing sits on top of the clock's own 5-tries / 5-minute lockout.
    */
    'rate_limits' => [
        'login' => $positiveInt('RATE_LIMIT_LOGIN', 5),
        'register' => $positiveInt('RATE_LIMIT_REGISTER', 10),
        'invitation_lookup' => $positiveInt('RATE_LIMIT_INVITATION_LOOKUP', 20),
        'pairing' => $positiveInt('RATE_LIMIT_PAIRING', 10),
        'discovery_scan' => $positiveInt('RATE_LIMIT_DISCOVERY_SCAN', 10),
        'discovery_probe' => $positiveInt('RATE_LIMIT_DISCOVERY_PROBE', 30),
    ],

    'device' => [
        // Major version of the device local API this backend speaks.
        'api_version' => (int) env('DEVICE_API_VERSION', 1),
        'http_timeout' => (float) env('DEVICE_HTTP_TIMEOUT', 3),
        'port' => (int) env('DEVICE_PORT', 80),
        // A device counts as offline when nothing was heard from it for this many seconds.
        // Must stay below 60 s: the spec requires "offline within 60 s of power loss".
        'offline_after' => (int) env('DEVICE_OFFLINE_AFTER', 45),
        'max_alarms' => 10,
    ],

    'discovery' => [
        'mdns_enabled' => (bool) env('DISCOVERY_MDNS', true),
        'service' => '_smartclock._tcp.local',
        'mdns_timeout' => (float) env('DISCOVERY_MDNS_TIMEOUT', 3),
        // Optional CIDR (e.g. 192.168.1.0/24) to probe /api/info across when mDNS finds nothing.
        'probe_subnet' => env('DISCOVERY_PROBE_SUBNET'),
        'probe_timeout' => (float) env('DISCOVERY_PROBE_TIMEOUT', 0.8),
        'probe_concurrency' => (int) env('DISCOVERY_PROBE_CONCURRENCY', 32),
        // How long a discovered (unpaired) device stays listed after it was last seen.
        'ttl' => (int) env('DISCOVERY_TTL', 300),
        // Interval of `devices:discover --watch`.
        'watch_interval' => (int) env('DISCOVERY_WATCH_INTERVAL', 30),
    ],

    'listener' => [
        'poll_interval' => (int) env('LISTENER_POLL_INTERVAL', 5),
        'reconnect_max_backoff' => (int) env('LISTENER_MAX_BACKOFF', 30),
        'reload_interval' => (int) env('LISTENER_RELOAD_INTERVAL', 5),
        // WebSocket ping period; a connection is dropped after 2 unanswered pings.
        'ws_heartbeat' => (int) env('LISTENER_WS_HEARTBEAT', 10),
        // While a WebSocket is open the device is marked as seen this often (devices may push only every 60 s).
        'keepalive_interval' => 5,
        'offline_check_interval' => 5,
    ],

    'history' => [
        'interval' => 60, // seconds between stored readings per device
        'retention_days' => (int) env('HISTORY_RETENTION_DAYS', 30),
    ],
];
