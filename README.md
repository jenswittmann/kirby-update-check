# Kirby Update Check

> **Beta:** this plugin is at an early stage, and its options and behavior may still change.

Nightly update check for [Kirby CMS](https://getkirby.com). When the Kirby core or any Composer-installed plugin has a new release, all users with the `admin` role get an email with the release notes.

Kirby's Panel has its own update check under *System*, but it only shows updates when you open the Panel, and its plugin data on getkirby.com is often out of date. This plugin reads versions straight from Packagist and GitHub, and sends the result to you by email.

## Features

- **Versions:** compares the installed Kirby core and every Composer package of type `kirby-plugin` with the latest stable release on [Packagist](https://packagist.org). Alpha, beta and RC releases are ignored.
- **Summary table:** the email starts with a table in the style of the Panel: plugin (linked to its latest GitHub release), installed version, latest version and a *Security* badge. The badge is set when getkirby.com reports a security update for the installed version, or when a release note in between mentions security, a vulnerability or a CVE.
- **Release notes:** below the table, each plugin gets its own box. It includes the notes of every GitHub release between the installed and the latest version, with links.
- **Security notices:** the email also includes security incidents, end-of-life warnings and custom notices from getkirby.com. This is the same data the Panel shows, read via Kirby's `updateStatus()`, and it also covers plugins that weren't installed via Composer. Kirby caches this data for 3 days, so a new notice can take up to 3 days to appear.
- **No repeated emails:** the last reported state is cached, so each set of updates is only emailed once. You get a new email as soon as anything changes.
- **Works with URL-only cronjobs:** runs through a route protected by a token, so it also works on shared hosting that can only call URLs (e.g. All-Inkl).

## Requirements

- Kirby 5
- PHP 8.1+
- A working email setup in Kirby (the same one used for login codes)

## Installation

```bash
composer require jenswittmann/kirby-update-check
```

## Setup

1. Set a random token in `site/config/config.php`:

   ```php
   return [
       'jenswittmann.kirby-update-check' => [
           // required, e.g. from: openssl rand -hex 24
           'token' => 'your-random-token',
       ],
   ];
   ```

   Better still, don't commit the token: read it from an environment variable or a `.env` file instead.

2. Add a daily cronjob that calls the check URL:

   ```
   https://example.com/cron/update-check?token=your-random-token
   ```

   On a server with regular cron access, you can call the URL with curl:

   ```
   0 3 * * * curl -fsS "https://example.com/cron/update-check?token=your-random-token" > /dev/null
   ```

   On **All-Inkl**, go to **Tools → Cronjobs** in KAS, enter the URL and pick a nightly time. Turn off the email with the cron output, or you will get "No new updates." every night.

## Options

| Option        | Default                                  | Description                                                                          |
| ------------- | ---------------------------------------- | ------------------------------------------------------------------------------------ |
| `token`       | `null`                                   | Required. The route is disabled until a token is set.                                |
| `githubToken` | `null`                                   | GitHub personal access token (no scopes needed). Raises GitHub's API limit from 60 to 5000 requests/hour. |
| `from`        | `auth.challenge.email.from` option       | Sender address of the email.                                                         |
| `fromName`    | `auth.challenge.email.fromName` option   | Sender name of the email.                                                            |
| `securityOnly` | `false`                                  | Only send an email if at least one update is a security update. |
| `securityEmails` | `[]`                                    | Additional recipients, only emailed if at least one update is a security update. Admins always get the email. Accepts an array or a comma-separated string. |
| `frontend`     | `false`                                  | For hosts without a cronjob: runs the check once every 24 hours, triggered by a frontend request. It runs after the response has been sent (needs PHP-FPM/FastCGI, otherwise that one visitor waits). Panel, API and media requests don't trigger it. |
| `interval`     | `0`                                      | Minimum number of days between two emails (e.g. `3`). Updates found in between are collected and mailed once the time is up. `0` sends an email as soon as anything changes. Applies to the cronjob route and to `frontend` alike. |
| `securityInterval` | `0`                                  | Like `interval`, but used when at least one update is a security update, e.g. `1` for at most one email per day. |
| `statusToken`  | `null`                                   | Bearer token for the JSON status endpoint (see below). The endpoint is disabled until a token is set. |
| `statusCache`  | `60`                                     | Minutes the status result is cached, so monitoring requests don't hit Packagist every time. `0` disables the cache. |
| `intro`        | English default text                     | Introduction at the top of the email (plain text). Set to `''` to remove it. |

All options are set under the `jenswittmann.kirby-update-check` key.

## Status endpoint for monitoring (Oh Dear & co.)

For sites that should be flagged when an update is due, the plugin can also serve the versions as JSON. Set a `statusToken` (different from `token`) and call:

```
GET https://example.com/cron/update-status
Authorization: Bearer your-status-token
```

```json
{
  "kirby": { "version": "5.1.2", "latest": "5.1.3", "outdated": true, "security": false },
  "plugins": [
    { "name": "vendor/plugin", "version": "1.2.0", "latest": "1.3.0", "outdated": true, "security": false }
  ],
  "summary": { "status": "outdated", "updates_available": 2, "security_updates": 0, "checked_at": "2026-12-05T20:00:00+01:00" }
}
```

`summary.status` is `ok`, `outdated` or `security`, so a monitor never has to compare versions itself. The token is only accepted in the `Authorization` header (not in the URL, so it stays out of access logs). A missing or wrong token gets the regular 404 page.

**Oh Dear application health (recommended):** the plugin also answers in Oh Dear's application health format, so no extra monitor is needed:

```
GET https://example.com/cron/update-health
oh-dear-health-check-secret: your-status-token
```

It returns two results, `KirbyUpdate` and `KirbyPluginUpdates`, with the status `ok`, `warning` (update available) or `failed` (security update). The outdated packages are listed in `notificationMessage` and `meta`. In Oh Dear, enable the application health check on the monitor, use this URL as the result URL and the `statusToken` as the secret. `Authorization: Bearer` works here too; the token is never accepted in the URL.

**Oh Dear as a plain HTTP monitor:** add the URL as an uptime check or an API monitor, set the request header `Authorization: Bearer …` and assert that the response contains `"status":"ok"` (or, with a JSON assertion, `summary.status` equals `ok`). A site with open updates then shows up as failing.

### Setup in Oh Dear

1. Open the monitor of the site and enable the **Application health** check.
2. Set the result URL to `https://example.com/cron/update-health` and the secret to your `statusToken`. Oh Dear sends it as the `oh-dear-health-check-secret` header.
3. Oh Dear checks every minute by default. The plugin caches the update data for 60 minutes (`statusCache`), so a shorter interval doesn't cause more requests to GitHub or Packagist.

With the plain HTTP monitor variant (`/cron/update-status`), enable only the uptime check, set the header `Authorization: Bearer …` and the JSON assertion `summary.status` equals `ok`, and check once a day.

### Keeping the token out of `config.php`

Read the token from the environment instead of committing it:

```php
'jenswittmann.kirby-update-check' => [
    'statusToken' => getenv('STATUS_TOKEN') ?: null,
],
```

Set `STATUS_TOKEN` in the server environment or load it from a `.env` file that is not in the web root or in Git. Without a value the endpoints stay disabled.

### Alerts only for security updates

The health results map to Oh Dear's statuses: an ordinary update is a `warning`, a security update is `failed`. In Oh Dear's notification settings for the application health check, route `failed` to the channels that should wake someone up and leave `warning` to a quiet channel or none. With the plain HTTP monitor, assert `summary.security_updates` equals `0` instead of `summary.status`.

## Responses

| Request                   | Response                      |
| ------------------------- | ----------------------------- |
| Missing or wrong token    | Regular 404 page              |
| No new updates            | `200`: `No new updates.`      |
| Updates found, email sent | `200`: `Update email sent.`   |

To send the email again for the same updates, clear the plugin cache (`site/cache/<host>/jenswittmann/kirby-update-check`).

## License

[MIT](LICENSE)
