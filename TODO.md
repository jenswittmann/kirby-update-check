# TODO

Status endpoint (`/cron/update-status`, since 0.6.0): tested end to end with an Oh Dear HTTP monitor on a live Kirby 6 site (monitor daily, header `Authorization: Bearer <statusToken>`, JSON assertion `summary.status` equals `ok`, only the uptime check enabled).

- [ ] **Oh Dear application health format.** The endpoint has its own JSON, so Oh Dear needs a second HTTP monitor for it (header and JSON assertion by hand). Oh Dear's application health check reads a fixed format (`checkResults` with `name`, `label`, `status`, `notificationMessage`, `shortSummary`, `meta`) and authenticates with the `oh-dear-health-check-secret` header. An option (e.g. `statusFormat => 'ohdear'`) could answer in that format, with one result for Kirby and one per outdated plugin, so a site only needs the built-in application health check and no extra monitor.
- [ ] **Setup in the README.** Add the tested Oh Dear settings (frequency, header, assertion, which checks to leave off) and an example for keeping `statusToken` in `.env` instead of `config.php`.
- [ ] **Separate alert for security updates.** `summary.status` already has `security`. Document an assertion or a second monitor that fails only on `security`, for sites that want a quiet monitor for ordinary updates.
