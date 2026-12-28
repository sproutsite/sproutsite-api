# Operations

Deployment, releases and bundled assets of the Sproutsite API. For local setup and contact email configuration, see the [README](../README.md).

## Deploy behind Traefik

1. Point the DNS records for `api.sproutsite.dev` to your Traefik host. Put the checkout in a separate directory such as `~/containerized-server/docker/_own/api.sproutsite.dev`.
2. Create a secret `.env` on that host as described in the [README](../README.md#start-locally). The production overlay expects the external Docker network `traefik-public`, the HTTPS entrypoint `websecure`, and the certificate resolver `letsencryptresolver`. Match the values to your Traefik configuration.
3. Validate the merged Compose model and build and start the service. Use the base and production files together.

   ```sh
   docker compose -f compose.yaml -f compose.production.yaml config --quiet
   docker compose -f compose.yaml -f compose.production.yaml build --pull
   docker compose -f compose.yaml -f compose.production.yaml up -d --wait
   docker compose -f compose.yaml -f compose.production.yaml ps
   ```

4. Verify the public HTTPS endpoint with `php tests/smoke.php https://api.sproutsite.dev --public`. This checks the landing page, confirms that `/healthz` is private, and verifies valid, unauthorized, and invalid submissions. Allow the rate-limit bucket to refill before repeating the smoke test.

Run `php tests/smoke.php https://api.sproutsite.dev --public --cors` in a separate rate-limit window to check the browser-origin policy. The same CORS suite can run locally with `php tests/smoke.php http://127.0.0.1:8080 --cors`.

The production configuration publishes no host port. Traefik routes `/` and the landing page’s five exact asset paths for GET and HEAD. Requests to `/contact` and the declared `/test/` endpoints share a separate router with an average limit of 10 requests per minute per client IP and a burst of 5. This assumes Traefik receives connections directly. If you add another proxy in front of Traefik, review which client IP the limiter uses. The Docker overlay disables router access logging, and Apache disables its access log. Application responses do not include submitted values.

To connect a further website, add it to `config/sites.json` in the checkout as described in the [README](../README.md#websites); the file applies without a restart. Check `/healthz` from inside the container afterwards, for example with `docker compose -f compose.yaml -f compose.production.yaml exec api php -r 'echo file_get_contents("http://127.0.0.1/healthz");'`.

To rotate the test key, replace it in the host's `.env` and run the same production `up -d --wait` command. Share the new key with authorized testers over your usual secret-sharing channel.

## Versioning and releases

[`VERSION`](../VERSION) is the source of truth for the service version. Use Semantic Versioning and move the user-facing entries from `Unreleased` into a dated section in [`CHANGELOG.md`](../CHANGELOG.md) when preparing a release. Keep a fresh `Unreleased` section for the next changes. The Git tag uses the exact value from `VERSION`, without a `v` prefix.

Before releasing, run `php tests/contact-sites.php`, build the image and run the local smoke test from the [README](../README.md#start-locally). After committing the release files, create the annotated tag with `git tag -a "$(cat VERSION)" -m "Release $(cat VERSION)"`. Use the matching changelog section as the GitHub release notes.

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

The header logo, the favicon and the wave are byte-for-byte copies of `public/brand/sproutsite-logo-horizontal-dark.svg`, `public/brand/sproutsite-symbol-dark.svg` and `public/backgrounds/hero-waves.svg` from [Sproutsite](https://github.com/sproutsite/sproutsite). The Apache-2.0 license and Sproutsite attribution accompany them. The Nunito and EB Garamond Latin variable fonts are copied from Sproutsite’s default theme. Their original SIL Open Font License notices are included under [`licenses/`](../licenses/).
