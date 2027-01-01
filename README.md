<h1 align="center">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/sproutsite/sproutsite/main/public/brand/sproutsite-logo-horizontal-dark.svg">
        <img src="https://raw.githubusercontent.com/sproutsite/sproutsite/main/public/brand/sproutsite-logo-horizontal-light.svg" alt="Sproutsite" width="400">
    </picture>
</h1>

<div align="center">

[![Release](https://img.shields.io/github/v/release/sproutsite/sproutsite-api?sort=semver&label=release&logo=github&color=blue)](https://github.com/sproutsite/sproutsite-api/releases)
[![PHP version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fsproutsite%2Fsproutsite-api%2Fmain%2Fcomposer.json&query=%24.require.php&label=php&logo=php&logoColor=white&color=777BB4)](https://github.com/sproutsite/sproutsite-api/blob/main/composer.json)
[![License](https://img.shields.io/github/license/sproutsite/sproutsite-api?label=license&color=yellow)](https://github.com/sproutsite/sproutsite-api/blob/main/LICENSE)
[![Live](https://img.shields.io/badge/live-api.sproutsite.dev-0F9D8C)](https://api.sproutsite.dev/)
[![Website](https://img.shields.io/badge/website-sproutsite.dev-0F9D8C)](https://sproutsite.dev/)
[![Documentation](https://img.shields.io/badge/docs-sproutsite.dev-0B1F3A)](https://sproutsite.dev/documentation/getting-started/your-website/forms/)

</div>

**Sproutsite API — The form backend behind sproutsite.dev**

Sproutsite API is a small PHP service for [Sproutsite](https://sproutsite.dev), the Agent-first Static CMS for Astro and TypeScript. Static websites have no server code, so their forms need an endpoint somewhere else. This service is that endpoint for sproutsite.dev: it sends the contact page's messages by email and provides test endpoints for the [Forms Showcase](https://sproutsite.dev/showcase/forms/), where you can try contact forms, image uploads and storing and retrieving values.

Your own Sproutsite website does not need this service. Connect your forms to any endpoint or form service you choose; see [Forms](https://sproutsite.dev/documentation/getting-started/your-website/forms/). Use this repository as a working example or run your own instance.

[Website](https://sproutsite.dev) · [Forms guide](https://sproutsite.dev/documentation/getting-started/your-website/forms/) · [Forms Showcase](https://sproutsite.dev/showcase/forms/) · [Release notes](https://github.com/sproutsite/sproutsite-api/blob/main/CHANGELOG.md)

## What it does

| Endpoint                                                 | Purpose                                                                         |
| -------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `POST /contact/send`                                     | Sends a contact message over SMTP to one fixed mailbox.                         |
| `POST /contact`                                          | Validates a test contact submission and discards it.                            |
| `POST /test/images`                                      | Checks a JPEG, PNG or WebP upload and returns its type, size and dimensions.    |
| `POST /test/values`, `GET /test/values/{id}`, `POST /test/values/lookup` | Stores a text value for 24 hours and returns it again.          |
| `GET /`                                                  | A landing page with request examples, at [api.sproutsite.dev](https://api.sproutsite.dev/). |

The endpoints answer native HTML forms with a short English or German result page and API clients with JSON. Test endpoints need a test key; contact email needs a separate key that only the website's server knows. Request formats, status codes and CORS rules are in the [API reference](https://github.com/sproutsite/sproutsite-api/blob/main/docs/api-reference.md).

## Start locally

You need Docker with the Compose plugin and OpenSSL. For the smoke test on your machine you also need PHP CLI 8.4 or newer; the container uses PHP 8.5.

```sh
(umask 077 && cp -n .env.dist .env)
openssl rand -hex 32
# Edit .env and set FORM_TEST_KEY to the generated value.
docker compose -f compose.yaml -f compose.local.yaml up -d --build --wait
curl --fail http://127.0.0.1:8080/healthz
php tests/smoke.php
```

`FORM_TEST_KEY` must be 64 lowercase hexadecimal characters; use a separate key for each environment and keep it in the ignored `.env`. Existing installations can still use `CONTACT_TEST_KEY`; a nonempty `FORM_TEST_KEY` takes precedence. The local service listens only on loopback; change `API_PORT` in `.env` if port 8080 is in use and pass the matching URL to `tests/smoke.php`. Stop it with `docker compose -f compose.yaml -f compose.local.yaml down`. Use synthetic data for all tests.

## Send contact email

`POST /contact/send` accepts `name`, `email`, `message` and an optional `locale` (`en` or `de`). The optional `website` field is a honeypot: visitors never see it, so a nonempty value marks a bot. Such a request gets the same `200` response as a sent message, but no email is sent and the container log records `Sproutsite contact honeypot for site <id>: message discarded.` without any field content. A server-side form proxy on the website sends them with the website's key as Bearer token; the browser never sees the key. A `200` with `status: "sent"` means the SMTP server accepted the message. An unknown key returns `401`, a request from another origin than the website's `403`, invalid input `422`, missing configuration `503` and an SMTP failure `502`. The API does not queue or retry messages.

Set the shared SMTP account in the API's private `.env`:

| Variable                  | Value                                                                                                     |
| ------------------------- | --------------------------------------------------------------------------------------------------------- |
| `CONTACT_MAIL_FROM`       | Address the SMTP server allows as sender.                                                                 |
| `CONTACT_SMTP_HOST`       | SMTP server hostname.                                                                                     |
| `CONTACT_SMTP_PORT`       | SMTP submission port. Defaults to `587`.                                                                  |
| `CONTACT_SMTP_ENCRYPTION` | `starttls` (default) or `smtps` (typically port 465).                                                     |
| `CONTACT_SMTP_USER`       | SMTP account name.                                                                                        |
| `CONTACT_SMTP_PASSWORD`   | SMTP account password.                                                                                    |

### Websites

One API can send for several websites. All of them share the SMTP account and `CONTACT_MAIL_FROM`; each website has its own key, recipient, sender name and subject. List the websites in `config/sites.json` next to `compose.yaml`. The directory is ignored by Git and mounted read-only:

```json
{
    "sproutsite-dev": {
        "name": "Sproutsite",
        "key": "<openssl rand -hex 32>",
        "to": "contact@example.com",
        "subject": "Sproutsite contact form"
    },
    "benkert-life": {
        "name": "benkert.life",
        "key": "<openssl rand -hex 32>",
        "origin": "https://benkert.life",
        "to": "contact@example.com",
        "subject": "Message from benkert.life"
    }
}
```

| Field     | Value                                                                                                               |
| --------- | ------------------------------------------------------------------------------------------------------------------- |
| ID        | Lowercase letters and digits, separated by single hyphens. `default` is reserved.                                   |
| `name`    | Sender name of the email and title of the HTML result page, up to 80 characters.                                    |
| `key`     | 64 lowercase hexadecimal characters, different from `FORM_TEST_KEY` and every other website's key.                  |
| `origin`  | Optional. The website's `https://` origin without a path. When set, other origins receive `403 forbidden_origin`. Leave it out when the form proxy does not forward the browser's `Origin`, as the sproutsite.dev form service does. |
| `to`      | Destination mailbox of this website.                                                                                |
| `subject` | Email subject, up to 150 characters.                                                                                |

The key selects the website. The web server in the container runs as UID 33 and must be able to read the file, for example after `sudo chown 33:33 config/sites.json && sudo chmod 600 config/sites.json`. The API reads the file on every request, so changes apply without a restart. An invalid file makes `/contact/send` and `/healthz` return `503`; the container log names the invalid website.

Earlier versions configured a single website with `FORM_KEY` and `CONTACT_MAIL_TO` in `.env`. These variables still work and act as a website named `Sproutsite` with the subject `Sproutsite contact form`. To move that website into the file, add an entry with the same key, remove both variables from `.env` and run the production `up -d --wait` command. Keeping both would reject the file because the key is used twice.

The API delivers only to the configured recipient of the website and puts the visitor's validated address in `Reply-To`. This endpoint does not enable CORS or accept the test key. Use a separate SMTP test mailbox or a local SMTP test server for integration tests. How sproutsite.dev connects its contact page is described in [Form submission](https://sproutsite.dev/documentation/getting-started/contributing/forms/).

## Deploy

The service runs behind Traefik with no published host port. Traefik routes the landing page and its assets, and limits the contact and test endpoints to 10 requests per minute per client IP. [Operations](https://github.com/sproutsite/sproutsite-api/blob/main/docs/operations.md) covers deployment, the public smoke tests, key rotation, versioning and releases, and the landing page assets.

## Contributing

| Command                                                                 | What it does                                                         |
| ----------------------------------------------------------------------- | -------------------------------------------------------------------- |
| `php tests/smoke.php`                                                   | Checks the landing page, health check and contact validation.        |
| `php tests/smoke.php http://127.0.0.1:8080 --test-endpoints`            | Adds value storage and image upload round trips.                     |
| `php tests/smoke.php http://127.0.0.1:8080 --cors`                      | Checks the browser-origin policy.                                    |
| `php tests/smoke.php https://api.sproutsite.dev --public`               | Checks the deployed service; add `--test-endpoints` or `--cors` separately. |

The public checks space out requests to stay within the rate limit. The Docker build installs the locked PHPMailer dependency; for PHP outside Docker, run `composer install`. [`VERSION`](https://github.com/sproutsite/sproutsite-api/blob/main/VERSION) holds the service version, and release steps are in [Operations](https://github.com/sproutsite/sproutsite-api/blob/main/docs/operations.md#versioning-and-releases).

## Related projects

- [sproutsite](https://github.com/sproutsite/sproutsite): the library, documentation and Showcase, including the Forms components that use this service.
- [create-sproutsite](https://github.com/sproutsite/create-sproutsite): the generator behind `npm create sproutsite`.
- [sproutsite-mcp](https://github.com/sproutsite/sproutsite-mcp): a read-only MCP server that gives coding agents the Sproutsite documentation and Showcase.

## License

Sproutsite API is licensed under the Apache License, Version 2.0.

Copyright © 2026–2027 Björn Hempel.

See [LICENSE](https://github.com/sproutsite/sproutsite-api/blob/main/LICENSE) for the full license text.

This declaration covers the service's source code. The landing page bundles the Sproutsite logo and wave under Apache-2.0 with Sproutsite's attribution, and the Nunito and EB Garamond fonts under the SIL Open Font License; their notices are in [`licenses/`](https://github.com/sproutsite/sproutsite-api/tree/main/licenses). PHPMailer, installed through Composer, retains its own license (LGPL-2.1).

The software license does not grant general trademark rights to the Sproutsite name, domain, or logos; see Section 6 of the license.
