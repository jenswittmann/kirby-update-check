<?php

use Kirby\Cms\App;
use Kirby\Http\Response;

/**
 * The status endpoints share one token (`statusToken`). It is accepted in the
 * `Authorization: Bearer` header or in Oh Dear's `oh-dear-health-check-secret`
 * header, never in the URL, so it stays out of access logs.
 */
function kirbyUpdateCheckStatusAuthorized(): bool
{
    $token = option('jenswittmann.kirby-update-check.statusToken');

    if (empty($token)) {
        return false;
    }

    $request = kirby()->request();
    $given   = (string) $request->header('oh-dear-health-check-secret');

    if ($given === '' && preg_match('/^Bearer (.+)$/', (string) $request->header('Authorization'), $match)) {
        $given = $match[1];
    }

    return $given !== '' && hash_equals((string) $token, $given);
}

App::plugin('jenswittmann/kirby-update-check', [
    'options' => [
        'cache'        => true,
        // required: the route stays disabled without a token
        'token'        => null,
        // optional: raises GitHub's API limit from 60 to 5000 requests/hour
        'githubToken'  => null,
        // defaults to the sender of Kirby's login code emails
        'from'         => null,
        'fromName'     => null,
        // only send an email if at least one update is a security update
        'securityOnly' => false,
        // optional: additional recipients, only emailed if there is a security update
        'securityEmails' => [],
        // for hosts without a cronjob: run the check once a day after a frontend request
        'frontend'       => false,
        // minimum number of days between two emails, 0 = no limit (every change is mailed)
        'interval'       => 0,
        // the same for emails that contain a security update
        'securityInterval' => 0,
        // optional: Bearer token for the JSON status endpoint, e.g. for Oh Dear. Disabled without it
        'statusToken'    => null,
        // minutes the status result is cached, 0 = no cache
        'statusCache'    => 60,
        // introduction at the top of the email, empty string to disable
        'intro'        => 'Updates are available for your Kirby site. Please review the changes below and update the affected packages. Entries marked "Security" should be installed as soon as possible.',
    ],
    'hooks' => [
        'system.loadPlugins:after' => function () {
            $kirby  = kirby();
            $option = fn (string $key) => $kirby->option('jenswittmann.kirby-update-check.' . $key);

            if (!$option('frontend') || PHP_SAPI === 'cli' || $kirby->request()->method() !== 'GET') {
                return;
            }

            // only real page requests, no Panel, API, media or cron route
            $skip = [$kirby->option('panel.slug', 'panel'), $kirby->option('api.slug', 'api'), 'media', 'cron'];

            if (in_array($kirby->request()->path()->first(), $skip, true)) {
                return;
            }

            $cache = $kirby->cache('jenswittmann.kirby-update-check');

            if ($cache->get('lastRun') !== null) {
                return;
            }

            // set first, so parallel requests don't start a second check
            $cache->set('lastRun', time(), 24 * 60);

            // run after the response has been sent, so the visitor doesn't wait
            register_shutdown_function(function () {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }

                ignore_user_abort(true);
                set_time_limit(120);

                try {
                    require __DIR__ . '/check.php';
                } catch (Throwable $e) {
                    error_log('kirby-update-check: ' . $e->getMessage());
                }
            });
        },
    ],
    'routes' => [
        [
            'pattern' => 'cron/update-status',
            'method'  => 'GET',
            'action'  => function () {
                // disabled without a token, wrong or missing token looks like a missing page
                if (!kirbyUpdateCheckStatusAuthorized()) {
                    return false;
                }

                return Response::json(require __DIR__ . '/status.php', 200, false, [
                    'Cache-Control' => 'no-store',
                ]);
            },
        ],
        [
            // the same result in the format of Oh Dear's application health check
            'pattern' => 'cron/update-health',
            'method'  => 'GET',
            'action'  => function () {
                if (!kirbyUpdateCheckStatusAuthorized()) {
                    return false;
                }

                return Response::json(require __DIR__ . '/health.php', 200, false, [
                    'Cache-Control' => 'no-store',
                ]);
            },
        ],
        [
            'pattern' => 'cron/update-check',
            'action'  => function () {
                $token = option('jenswittmann.kirby-update-check.token');

                if (empty($token) || !hash_equals($token, (string) get('token'))) {
                    return false;
                }

                return require __DIR__ . '/check.php';
            },
        ],
    ],
]);
