# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.12] - 2026-12-29

### Fixed

- `php tests/smoke.php … --public` waits seven seconds before the honeypot checks, so its contact requests stay within the proxy's burst of five and do not fail with `429`. The service itself is unchanged from 0.1.11.

## [0.1.11] - 2026-12-29

### Added

- Honeypot for contact forms: when the optional `website` field contains text, `/contact` and `/contact/send` answer with their normal success response but send no email. `/contact/send` logs the website ID of each discarded message, without field content. Requests without the field work as before.

## [0.1.10] - 2026-12-28

### Changed

- The landing page header shows the Sproutsite logo with its name instead of the symbol alone.

## [0.1.9] - 2026-12-28

### Changed

- The landing page and favicon use the current Sproutsite symbol instead of the former logo.

## [0.1.8] - 2026-12-19

### Changed

- Configure every website, including the first one, in `config/sites.json`. `.env` now holds only the test key and the shared SMTP account.

### Deprecated

- `FORM_KEY` and `CONTACT_MAIL_TO` in `.env`. They keep working; move the website into `config/sites.json` with the same key and remove both variables.

## [0.1.7] - 2026-12-19

### Added

- Send contact messages for several websites. Each website in the private `config/sites.json` has its own key, recipient, sender name, subject and optional origin; all share the SMTP account and `CONTACT_MAIL_FROM`. The key selects the website, and a request from another origin than the configured one returns `403`. `FORM_KEY` and `CONTACT_MAIL_TO` keep working unchanged for the first website. An invalid sites file makes `/contact/send` and `/healthz` return `503`.

### Changed

- The HTML result page of `/contact/send` is titled with the website's name, for example `Contact – Sproutsite`.

## [0.1.6] - 2026-12-01

### Added

- Send contact form submissions through authenticated SMTP using a separate `FORM_KEY`, a configured recipient, and the visitor's address as Reply-To.

### Changed

- Use `FORM_TEST_KEY` for all test endpoints and continue to accept `CONTACT_TEST_KEY` as a fallback.

## [0.1.5] - 2026-11-30

### Added

- Display the running API version on the landing page.

## [0.1.4] - 2026-11-30

### Added

- Return JSON when native form submissions request it with `Accept: application/json`.

## [0.1.3] - 2026-11-28

### Added

- Allow browser clients with a valid test key to read API responses from other origins. Restrict CORS without a valid key to configured website origins.

## [0.1.2] - 2026-11-28

### Added

- Include the running API version in JSON responses and the `X-Sproutsite-API-Version` response header.
- Add protected test endpoints for storing and retrieving temporary SQLite values and validating image uploads. Support JSON clients and native HTML forms.

## [0.1.1] - 2026-11-28

### Added

- Add a branded public landing page with request examples for the contact form test endpoint.

## [0.1.0] - 2026-11-28

### Added

- Add a protected contact form test endpoint for JSON clients and native HTML forms, with English and German responses.
- Provide a PHP-Apache Docker image, an internal healthcheck, and Compose configurations for local use and Traefik deployment.
- Document the API contract, test key setup, and deployment. Include a smoke test for local and public checks.
