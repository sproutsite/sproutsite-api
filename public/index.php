<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/cors.php';

const MAX_BODY_BYTES = 16384;

function jsonResponse(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $body['version'] = SPROUTSITE_API_VERSION;
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

function contactResponse(int $status, string $code, string $locale, bool $html, bool $live = false, string $siteName = 'Sproutsite'): never
{
    if (!$html) {
        jsonResponse($status, $status === 200
            ? ['status' => $live ? 'sent' : 'accepted', 'mode' => $live ? 'live' : 'test', 'locale' => $locale]
            : ['error' => $code]);
    }

    $messages = [
        'accepted' => [
            'en' => 'Test successful. No email was sent.',
            'de' => 'Test erfolgreich. Es wurde keine E-Mail verschickt.',
        ],
        'unauthorized' => [
            'en' => 'Enter a valid test key and try again.',
            'de' => 'Gib einen gültigen Testschlüssel ein und versuche es erneut.',
        ],
        'invalid_fields' => [
            'en' => 'Enter a name, a valid email address, and a message within the field limits.',
            'de' => 'Gib einen Namen, eine gültige E-Mail-Adresse und eine Nachricht innerhalb der Feldgrenzen ein.',
        ],
        'payload_too_large' => [
            'en' => 'The submission is too large.',
            'de' => 'Die Anfrage ist zu groß.',
        ],
    ];

    if ($live) {
        $messages['accepted'] = ['en' => 'Your message was sent.', 'de' => 'Deine Nachricht wurde gesendet.'];
        $messages['unauthorized'] = ['en' => 'The contact form is unavailable.', 'de' => 'Das Kontaktformular ist derzeit nicht verfügbar.'];
        $messages['unavailable'] = $messages['unauthorized'];
        $messages['forbidden_origin'] = $messages['unauthorized'];
        $messages['delivery_failed'] = [
            'en' => 'The mail server could not confirm your message. Please try again later.',
            'de' => 'Der Mailserver konnte deine Nachricht nicht bestätigen. Bitte versuche es später erneut.',
        ];
        $site = htmlspecialchars($siteName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = $locale === 'de' ? "Kontakt – $site" : "Contact – $site";
    } else {
        $title = $locale === 'de' ? 'Sproutsite-Formulartest' : 'Sproutsite form test';
    }
    $message = $messages[$code][$locale];
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    echo <<<HTML
<!doctype html>
<html lang="$locale">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>$title</title>
</head>
<body>
    <main>
        <h1>$title</h1>
        <p>$message</p>
    </main>
</body>
</html>
HTML;
    exit;
}

function validText(mixed $value, int $limit): bool
{
    return is_string($value)
        && strlen($value) <= $limit
        && preg_match('/\S/u', $value) === 1
        && !str_contains($value, "\0");
}

function wantsJsonResponse(): bool
{
    header('Vary: Accept', false);
    return preg_match('~(?:^|,)\s*application/json\s*(?:;[^,]*)?(?:,|$)~i', $_SERVER['HTTP_ACCEPT'] ?? '') === 1;
}


/** The Bearer key, or the form field key when no Authorization header is sent. */
function providedKey(mixed $formKey): mixed
{
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($authorization === '') {
        return $formKey;
    }
    return preg_match('/\ABearer ([a-f0-9]{64})\z/i', $authorization, $matches) === 1
        ? $matches[1]
        : null;
}

function authorizedTestRequest(string $key, mixed $formKey): bool
{
    $providedKey = providedKey($formKey);
    return is_string($providedKey) && hash_equals($key, $providedKey);
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$versionFile = dirname(__DIR__) . '/VERSION';
if (!is_file($versionFile)) {
    $versionFile = '/usr/local/share/sproutsite-api/VERSION';
}
$version = trim(is_readable($versionFile) ? (string) file_get_contents($versionFile) : '');
if (preg_match('/\A[0-9A-Za-z.+-]+\z/', $version) !== 1) {
    error_log('Sproutsite API VERSION is missing or invalid.');
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"version_unavailable"}';
    exit;
}
define('SPROUTSITE_API_VERSION', $version);
header('X-Sproutsite-API-Version: ' . SPROUTSITE_API_VERSION);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($path === '/') {
    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD');
        jsonResponse(405, ['error' => 'method_not_allowed']);
    }
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    require dirname(__DIR__) . '/src/landing.php';
    exit;
}

$live = $path === '/contact/send';
require_once dirname(__DIR__) . '/src/contact-sites.php';
$testKey = formTestKey();
$sites = $live || $path === '/healthz' ? contactSites() : [];
$key = $testKey;
$configured = $live
    ? $sites !== false && $sites !== []
    : is_string($key) && preg_match('/\A[a-f0-9]{64}\z/', $key) === 1;
if (!$live) {
    configureApiCors(
        is_string($path) ? $path : null,
        $method,
        $configured && authorizedTestRequest($key, null),
    );
}
if (is_string($path) && str_starts_with($path, '/test/')) {
    require_once dirname(__DIR__) . '/src/test-endpoints.php';
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
    if ($path === '/test/images') {
        handleTestImage($method, $contentType);
    }
    handleTestValues($path, $method, $contentType);
}
if (!$live && $path !== '/contact' && $path !== '/healthz') {
    jsonResponse(404, ['error' => 'not_found']);
}

if ($path === '/healthz') {
    if ($method !== 'GET') {
        header('Allow: GET');
        jsonResponse(405, ['error' => 'method_not_allowed']);
    }
    // An invalid sites file also marks the service unhealthy, so a deploy with --wait fails.
    $healthy = $configured && $sites !== false;
    jsonResponse($healthy ? 200 : 503, ['status' => $healthy ? 'ok' : 'unavailable']);
}

if ($method !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['error' => 'method_not_allowed']);
}
$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
$formEncoded = $contentType === 'application/x-www-form-urlencoded';
$html = !wantsJsonResponse() && $formEncoded;
if (!$configured) {
    if ($live) {
        contactResponse(503, 'unavailable', 'en', $html, true);
    }
    jsonResponse(503, ['error' => 'unavailable']);
}
if (!$formEncoded && $contentType !== 'application/json') {
    jsonResponse(415, ['error' => 'unsupported_media_type']);
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_BODY_BYTES) {
    contactResponse(413, 'payload_too_large', 'en', $html, $live);
}
$raw = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
if ($raw === false) {
    jsonResponse(400, ['error' => 'invalid_body']);
}
if (strlen($raw) > MAX_BODY_BYTES) {
    contactResponse(413, 'payload_too_large', 'en', $html, $live);
}

if ($formEncoded) {
    parse_str($raw, $data);
} else {
    try {
        $decoded = json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        jsonResponse(400, ['error' => 'invalid_json']);
    }
    if (!$decoded instanceof stdClass) {
        jsonResponse(400, ['error' => 'invalid_json']);
    }
    $data = (array) $decoded;
}

$locale = ($data['locale'] ?? null) === 'de' ? 'de' : 'en';
$site = $live ? contactSiteForKey($sites, providedKey(null)) : null;
if ($live ? $site === null : !authorizedTestRequest($key, $formEncoded ? ($data['test_key'] ?? null) : null)) {
    if (!$html && !$live) {
        header('WWW-Authenticate: Bearer');
    }
    contactResponse(401, 'unauthorized', $locale, $html, $live);
}

if (!$live) {
    allowAuthenticatedApiOrigin();
} elseif ($site['origin'] !== null && ($_SERVER['HTTP_ORIGIN'] ?? '') !== $site['origin']) {
    // The key belongs to another website than the page that sent the form.
    contactResponse(403, 'forbidden_origin', $locale, $html, true, $site['name']);
}

// Honeypot: visitors never see the optional `website` field, bots often fill it.
// Answer as if the message were sent, so bots get no hint, but send nothing.
$website = $data['website'] ?? '';
if (!is_string($website) || trim($website) !== '') {
    if ($live) {
        error_log("Sproutsite contact honeypot for site {$site['id']}: message discarded.");
    }
    contactResponse(200, 'accepted', $locale, $html, $live, $site['name'] ?? 'Sproutsite');
}

$name = $data['name'] ?? null;
$email = $data['email'] ?? null;
$message = $data['message'] ?? null;
if (!validText($name, 120)
    || !validText($email, 254)
    || filter_var($email, FILTER_VALIDATE_EMAIL) === false
    || !validText($message, 4000)
    || !in_array($data['locale'] ?? 'en', ['en', 'de'], true)
) {
    contactResponse(422, 'invalid_fields', $locale, $html, $live, $site['name'] ?? 'Sproutsite');
}

if ($live) {
    require_once dirname(__DIR__) . '/src/contact-mail.php';
    try {
        if (!sendContactMail($site, $name, $email, $message)) {
            contactResponse(503, 'unavailable', $locale, $html, true, $site['name']);
        }
    } catch (Throwable) {
        error_log("Sproutsite contact mail for site {$site['id']} could not be sent.");
        contactResponse(502, 'delivery_failed', $locale, $html, true, $site['name']);
    }
}

contactResponse(200, 'accepted', $locale, $html, $live, $site['name'] ?? 'Sproutsite');
