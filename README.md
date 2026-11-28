# Sproutsite API

A small PHP service for testing forms on static Sproutsite websites. Deploy it independently of the website. The service validates contact submissions and image uploads, and lets you store and retrieve temporary test values. Use synthetic data for these tests.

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
| `POST` | `/contact` | Validates a contact form and discards the submission. |
| `POST` | `/test/values` | Stores a text value and returns its ID and expiration. |
| `GET` | `/test/values/{id}` | Retrieves the stored value as JSON. |
| `POST` | `/test/values/lookup` | Retrieves the stored value on an HTML result page. |
| `POST` | `/test/images` | Validates a JPEG, PNG, or WebP upload and returns its metadata. |

The contact endpoint accepts the fields below. The separate [test endpoints](#test-storage-and-image-uploads) use the same key.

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

## Test storage and image uploads

Use the same `CONTACT_TEST_KEY` as for contact submissions. API clients put it in the `Authorization: Bearer …` header. In a native HTML form the tester enters it manually in a field named `test_key`. The key and payload belong in the header or POST body. HTML responses support `locale=en` and `locale=de`. Every test response uses `Cache-Control: no-store`.

### Save and retrieve a value

| Action | API client | Native HTML form |
| --- | --- | --- |
| Save | POST a JSON object with a `value` string to `/test/values`. A `201` response includes `id`, `expiresAt`, and a `Location` header for the retrieval URL. | POST URL-encoded fields `value`, `test_key`, and optionally `locale` to the same URL. Copy the ID from the HTML confirmation. |
| Retrieve | Send GET to the returned `Location` with the Bearer header. The `200` JSON response adds the original `value`. | POST URL-encoded fields `id`, `test_key`, and optionally `locale` to `/test/values/lookup`. The `200` HTML page shows the value. |

Values must contain text and fit in 4,000 UTF-8 bytes. IDs are 32 lowercase hexadecimal characters. Unknown or expired IDs return `404`. SQLite keeps up to 1,000 active records in the Compose `test-data` volume. Values expire after 24 hours and are deleted on the next authenticated storage request. A full store returns `503` until space is available. The volume survives container replacement and `docker compose down`. Use the same Compose project for updates to keep the existing data.

```sh
. ./.env
base=http://127.0.0.1:8080
curl --fail-with-body "$base/test/values" \
  -H "Authorization: Bearer ${CONTACT_TEST_KEY}" \
  -H 'Content-Type: application/json' \
  --data '{"value":"A synthetic Sproutsite test value"}'
# Replace ID with the id returned above.
curl --fail-with-body "$base/test/values/ID" \
  -H "Authorization: Bearer ${CONTACT_TEST_KEY}"
unset CONTACT_TEST_KEY
```

### Validate one image

POST to `/test/images` with `multipart/form-data`. Use exactly one file field named `image`. The service checks the file signature and image header and accepts JPEG, PNG, and WebP up to 5 MiB. It returns `mimeType`, `sizeBytes`, `width`, and `height` on success and discards the temporary upload.

- **API client:** Send the Bearer header and `Accept: application/json`. Set multipart form fields with your HTTP client. The file itself is sent as multipart data.
- **Native HTML:** Use `method="post"` and `enctype="multipart/form-data"`. Add `image`, `test_key`, and optionally `locale` as form fields. The browser displays a localized HTML result.

Use `415` to identify an unsupported request format, `400` for a malformed multipart body, `413` for a body or file over the size limit, and `422` for a missing or unsupported image. The whole upload request is limited to 5 MiB plus 64 KiB for multipart overhead. Contact and value submissions keep their 16 KiB body limit.

```sh
. ./.env
curl --fail-with-body http://127.0.0.1:8080/test/images \
  -H "Authorization: Bearer ${CONTACT_TEST_KEY}" \
  -H 'Accept: application/json' \
  -F 'image=@example.png'
unset CONTACT_TEST_KEY
```

Run the local round-trip and upload checks with `php tests/smoke.php http://127.0.0.1:8080 --test-endpoints`. For the public check, use `php tests/smoke.php https://api.sproutsite.dev --public --test-endpoints`. The public test spaces out requests to stay within the proxy rate limit.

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

The production configuration publishes no host port. Traefik routes `/` and the landing page’s five exact asset paths for GET and HEAD. Requests to `/contact` and the declared `/test/` endpoints share a separate router with an average limit of 10 requests per minute per client IP and a burst of 5. This assumes Traefik receives connections directly. If you add another proxy in front of Traefik, review which client IP the limiter uses. The Docker overlay disables router access logging, and Apache disables its access log. Application responses do not include submitted values.

To rotate the key, replace it in the host's `.env` and run the same production `up -d --wait` command. Share the new key with authorized testers over your usual secret-sharing channel.

## Adding a real destination later

Keep the website-facing `POST /contact` contract. The backend can map a validated submission to a fixed mailbox, create a ticket through a private API, or write an inquiry to a database with its own access and retention rules. Set destinations and credentials server-side. A production public form needs its own abuse controls and delivery/error behavior. A test key entered by a tester is unsuitable as a shared credential embedded in a public form.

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
