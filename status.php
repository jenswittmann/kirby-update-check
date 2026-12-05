<?php

/**
 * Returns the installed and latest stable versions of the Kirby core and all
 * Composer-installed plugins as JSON, with a ready-made summary status, so
 * that a monitoring service (e.g. Oh Dear) only has to check one value.
 * The result is cached, so frequent monitoring requests don't hit Packagist.
 */

use Composer\InstalledVersions;
use Kirby\Http\Remote;

$kirby  = kirby();
$option = fn (string $key) => $kirby->option('jenswittmann.kirby-update-check.' . $key);
$cache  = $kirby->cache('jenswittmann.kirby-update-check');

$ttl = (int) $option('statusCache');

if ($ttl > 0 && is_array($cached = $cache->get('status'))) {
    return $cached;
}

$normalize = fn (string $v) => ltrim($v, 'vV');
$isStable  = fn (string $v) => preg_match('/^\d+\.\d+\.\d+$/', $v) === 1;

$installed = ['getkirby/cms' => $kirby->version()];

foreach (InstalledVersions::getInstalledPackagesByType('kirby-plugin') as $name) {
    $installed[$name] = $normalize(InstalledVersions::getPrettyVersion($name) ?? '');
}

// getkirby.com's security data, the same as in the Panel's system view
$statuses = ['getkirby/cms' => $kirby->system()->updateStatus()];

foreach ($kirby->plugins() as $plugin) {
    $statuses[$plugin->name()] = $plugin->updateStatus();
}

$items = [];

foreach ($installed as $name => $current) {
    $latest = null;

    try {
        $releases = Remote::get("https://repo.packagist.org/p2/{$name}.json", ['agent' => 'Kirby update check'])->json()['packages'][$name] ?? [];
        $versions = array_filter(array_map(fn ($v) => $normalize($v['version']), $releases), $isStable);
        usort($versions, 'version_compare');
        $latest = end($versions) ?: null;
    } catch (Throwable) {
        // Packagist unreachable: report the package without a latest version
    }

    $outdated = $latest !== null && version_compare($latest, $current, '>');
    $security = $outdated && in_array(($statuses[$name] ?? null)?->status(), ['security-update', 'security-upgrade'], true);

    $items[$name] = [
        'version'  => $current,
        'latest'   => $latest,
        'outdated' => $outdated,
        'security' => $security,
    ];
}

$core     = ['name' => 'getkirby/cms'] + array_shift($items);
$plugins  = [];

foreach ($items as $name => $item) {
    $plugins[] = ['name' => $name] + $item;
}

$all      = [$core, ...$plugins];
$outdated = count(array_filter($all, fn ($p) => $p['outdated']));
$security = count(array_filter($all, fn ($p) => $p['security']));

$status = [
    'kirby'   => ['version' => $core['version'], 'latest' => $core['latest'], 'outdated' => $core['outdated'], 'security' => $core['security']],
    'plugins' => $plugins,
    'summary' => [
        'status'            => $security > 0 ? 'security' : ($outdated > 0 ? 'outdated' : 'ok'),
        'updates_available' => $outdated,
        'security_updates'  => $security,
        'checked_at'        => date('c'),
    ],
];

if ($ttl > 0) {
    $cache->set('status', $status, $ttl);
}

return $status;
