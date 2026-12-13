# TODO

Status endpoint (`/cron/update-status`, since 0.6.0): tested end to end with an Oh Dear HTTP monitor on a live Kirby 6 site (monitor daily, header `Authorization: Bearer <statusToken>`, JSON assertion `summary.status` equals `ok`, only the uptime check enabled).

- [ ] **Setup in the README.** Add the tested Oh Dear settings (frequency, header, assertion, which checks to leave off) and an example for keeping `statusToken` in `.env` instead of `config.php`.
- [ ] **Separate alert for security updates.** `summary.status` already has `security`. Document an assertion or a second monitor that fails only on `security`, for sites that want a quiet monitor for ordinary updates.
