# Sproutsite API

A small PHP service for testing contact forms on static Sproutsite websites. Deploy it independently of the website. The contact endpoint validates synthetic submissions and discards their contents. It does not send mail, store submissions, or call third-party APIs.

## Start locally

Requirements: Docker with the Compose plugin, OpenSSL to generate a test key, and PHP CLI 8.4+ if you want to run the HTTP smoke test on your host. The container uses the official PHP 8.5 Apache image.

Copy `.env.dist` to `.env` with restricted file permissions and set `CONTACT_TEST_KEY` to the output of `openssl rand -hex 32`. Use a separate key for each environment. The key must contain 64 lowercase hexadecimal characters. Keep it in the ignored `.env` file or inject it through your deployment environment. Use synthetic form data.

```sh
(umask 077 && cp -n .env.dist .env)
openssl rand -hex 32
# Edit .env and set CONTACT_TEST_KEY to the generated value.
docker compose -f compose.yaml -f compose.local.yaml up -d --build --wait
curl --fail http://127.0.0.1:8080/healthz
php tests/smoke.php
```

The local override binds only to loopback. Change `API_PORT` in `.env` if port 8080 is in use, then pass the matching URL to `tests/smoke.php`. Stop the local service with `docker compose -f compose.yaml -f compose.local.yaml down`.

## Endpoints and request formats

| Method | Path | Behavior |
| --- | --- | --- |
| `GET` | `/healthz` | Returns `200 {"status":"ok"}` when the test key is configured correctly, or `503` otherwise. Available locally and inside the container. |
| `GET` or `HEAD` | `/` | Serves the public landing page with the contact test URL and request examples. |
| `POST` | `/contact` | Checks the key and the form fields, then returns a test result. |

A test submission contains `name`, `email`, and `message` as nonempty strings, limited to 120, 254, and 4,000 UTF-8 bytes respectively. Email must be a valid address. Set `locale` to `en` (default) or `de`. The entire request body may contain up to 16 KiB.

### API client

Send JSON and use `Authorization: Bearer …`. For a local example, set the shell variable from your trusted `.env` and use a test address.

```sh
. ./.env
curl --fail-with-body http://127.0.0.1:8080/contact \
  -H "Authorization: Bearer ${CONTACT_TEST_KEY}" \
  -H 'Content-Type: application/json' \
  --data '{"name":"Example Visitor","email":"visitor@example.test","message":"Synthetic form test","locale":"en"}'
unset CONTACT_TEST_KEY
```

A valid request returns `200 {"status":"accepted","mode":"test","locale":"en"}`. Errors use an `error` code. Expect `401` for a missing or invalid key, `422` for invalid fields, `400` for malformed JSON, `415` for other media types, and `413` for an oversized body. Apache can generate its own `413` response. Traefik can return `429` when the rate limit is reached.

### Native HTML form

Set `method="post"` and `action="https://api.sproutsite.dev/contact"`. Use inputs named `name`, `email`, `message`, and optionally `locale`. Add a password field named `test_key` that an authorized tester fills manually. Keep the key out of HTML, JavaScript, URLs, committed files, and screenshots. The endpoint returns a short localized HTML confirmation or error page. A successful result confirms validation only.

A native form can submit across origins. If the website sets a CSP `form-action` directive, allow `https://api.sproutsite.dev` in that directive. Cross-origin JavaScript requests are outside this test contract. To add live in-page feedback later, use a same-origin proxy or explicitly configure CORS for the intended sites. Browser rules do not replace endpoint authentication.

## Deploy behind Traefik

1. Point the DNS records for `api.sproutsite.dev` to your Traefik host. Put the checkout in a separate directory such as `~/containerized-server/docker/_own/api.sproutsite.dev`.
2. Create a secret `.env` on that host as described above. The production overlay expects the external Docker network `traefik-public`, the HTTPS entrypoint `websecure`, and the certificate resolver `letsencryptresolver`. Match the values to your Traefik configuration.
3. Validate the merged Compose model and build and start the service. Use the base and production files together.

   ```sh
   docker compose -f compose.yaml -f compose.production.yaml config --quiet
   docker compose -f compose.yaml -f compose.production.yaml build --pull
   docker compose -f compose.yaml -f compose.production.yaml up -d --wait
   docker compose -f compose.yaml -f compose.production.yaml ps
   ```

4. Verify the public HTTPS endpoint with `php tests/smoke.php https://api.sproutsite.dev --public`. This checks the landing page, confirms that `/healthz` is private, and verifies valid, unauthorized, and invalid submissions. Allow the rate-limit bucket to refill before repeating the smoke test.

The production configuration publishes no host port. Traefik routes `/` and the landing page’s five exact asset paths for GET and HEAD. Requests to `/contact` have a separate router and are limited by client IP to an average of 10 per minute with a burst of 5. This assumes Traefik receives connections directly. If you add another proxy in front of Traefik, review which client IP the limiter uses. The Docker overlay disables router access logging, and Apache disables its access log. Application responses do not include submitted values.

To rotate the key, replace it in the host's `.env` and run the same production `up -d --wait` command. Share the new key with authorized testers over your usual secret-sharing channel.

## Adding a real destination later

Keep the website-facing `POST /contact` contract. The backend can map a validated submission to a fixed mailbox, create a ticket through a private API, or write an inquiry to a database. Set destinations and credentials server-side. A production public form needs its own abuse controls and delivery/error behavior. A test key entered by a tester is unsuitable as a shared credential embedded in a public form.

Add other endpoints when a specific workflow needs them. For example, use a dedicated route for quote requests, an authenticated route for reading stored inquiries, or a public read-only route for published availability. These routes are planned possibilities.

## Versioning and releases

[`VERSION`](VERSION) is the source of truth for the service version. Use Semantic Versioning and move the user-facing entries from `Unreleased` into a dated section in [`CHANGELOG.md`](CHANGELOG.md) when preparing a release. Keep a fresh `Unreleased` section for the next changes. The Git tag uses the exact value from `VERSION`, without a `v` prefix.

Before releasing, build the image and run the local smoke test above. After committing the release files, create the annotated tag with `git tag -a "$(cat VERSION)" -m "Release $(cat VERSION)"`. Use the matching changelog section as the GitHub release notes.

Routine deployment still uses the Compose image name `sproutsite-api:local`. To check the service version in the deployed image, use:

```sh
docker compose -f compose.yaml -f compose.production.yaml exec -T api \
  cat /usr/local/share/sproutsite-api/VERSION
```

For a versioned image, derive its tag and OCI version label from the same file:

```sh
version="$(cat VERSION)"
docker build --pull --label "org.opencontainers.image.version=$version" \
  --tag "sproutsite-api:$version" .
```

## Landing page assets

The logo and wave are byte-for-byte copies of `public/branding/logo-light.svg` and `public/backgrounds/hero-waves.svg` from [Sproutsite](https://github.com/sproutsite/sproutsite). The Apache-2.0 license and Sproutsite attribution accompany them. The Nunito and EB Garamond Latin variable fonts are copied from Sproutsite’s default theme. Their original SIL Open Font License notices are included under [`licenses/`](licenses/).

## License

Apache-2.0. See [LICENSE](LICENSE).
