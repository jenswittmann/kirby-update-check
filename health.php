<?php

/**
 * The status of status.php in the format of Oh Dear's application health
 * check (https://ohdear.app/docs/features/application-health-monitoring):
 * `finishedAt` (Unix seconds) and `checkResults`, each with `name`, `label`,
 * `status`, `notificationMessage`, `shortSummary` and `meta`.
 *
 * Two results, so the health list stays short: Kirby itself and all plugins
 * together. An open update is a `warning`, a security update is `failed`.
 * `finishedAt` is the time of this request: Oh Dear marks a result older than
 * ten minutes as stale, but the version data behind it is cached (`statusCache`).
 */

$status = require __DIR__ . '/status.php';

$result = function (string $name, string $label, array $items, string $none) {
    $security = array_filter($items, fn ($item) => $item['security']);
    $outdated = array_filter($items, fn ($item) => $item['outdated']);

    $state = $security ? 'failed' : ($outdated ? 'warning' : 'ok');
    $list  = fn (array $found) => implode(', ', array_map(fn ($item) => ($item['name'] ?? 'Kirby') . ' ' . $item['version'] . ' → ' . $item['latest'], $found));

    $message = match ($state) {
        'failed'  => 'Security update available: ' . $list($security),
        'warning' => 'Update available: ' . $list($outdated),
        default   => '',
    };

    $meta = [];

    // Oh Dear takes up to 40 keys
    foreach (array_slice($outdated, 0, 40) as $item) {
        $meta[$item['name'] ?? 'kirby'] = $item['version'] . ' → ' . $item['latest'];
    }

    return [
        'name'                => $name,
        'label'               => $label,
        'status'              => $state,
        'notificationMessage' => $message,
        'shortSummary'        => $outdated ? count($outdated) . ' open' : $none,
        'meta'                => $meta,
    ];
};

return [
    'finishedAt'   => time(),
    'checkResults' => [
        $result('KirbyUpdate', 'Kirby updates', [['name' => 'getkirby/cms'] + $status['kirby']], $status['kirby']['version']),
        $result('KirbyPluginUpdates', 'Plugin updates', $status['plugins'], 'Up to date'),
    ],
];
