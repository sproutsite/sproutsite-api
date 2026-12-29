<?php

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$envFile = __DIR__ . '/../.env';
$local = is_file($envFile) ? parse_ini_file($envFile, false, INI_SCANNER_RAW) : [];
$key = getenv('FORM_TEST_KEY');
if ($key === false || $key === '') {
    $key = $local['FORM_TEST_KEY'] ?? '';
}
if ($key === '') {
    $key = getenv('CONTACT_TEST_KEY');
    if ($key === false || $key === '') {
        $key = $local['CONTACT_TEST_KEY'] ?? '';
    }
}
if (!is_string($key) || preg_match('/\A[a-f0-9]{64}\z/', $key) !== 1) {
    fwrite(STDERR, "Set FORM_TEST_KEY or create .env before running this test.\n");
    exit(1);
}

function request(
    string $url,
    string $method,
    int $expectedStatus,
    ?string $body = null,
    array $headers = [],
): array {
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => $headers,
        'content' => $body ?? '',
        'timeout' => 5,
        'follow_location' => 0,
        'ignore_errors' => true,
    ]]);
    $stream = fopen($url, 'rb', false, $context);
    if ($stream === false) {
        throw new RuntimeException("Could not connect to $url.");
    }
    $data = stream_get_contents($stream);
    $responseHeaders = stream_get_meta_data($stream)['wrapper_data'];
    fclose($stream);

    if (!preg_match('/^HTTP\/\S+ ' . $expectedStatus . '\b/', $responseHeaders[0])) {
        throw new RuntimeException("$method $url expected $expectedStatus, got {$responseHeaders[0]}.");
    }
    echo "PASS $method $url $expectedStatus\n";
    return [$data, $responseHeaders];
}

function expectContains(string $value, string $expected): void
{
    if (!str_contains($value, $expected)) {
        throw new RuntimeException("Expected response to contain $expected.");
    }
}

function expectHeader(array $headers, string $name, string $value): void
{
    foreach ($headers as $header) {
        [$field, $content] = array_pad(explode(':', $header, 2), 2, '');
        if (strcasecmp($field, $name) === 0 && trim($content) === $value) {
            return;
        }
    }
    throw new RuntimeException("Expected response header $name: $value.");
}

function expectApiVersion(array $headers, ?array $json = null): void
{
    $version = trim(file_get_contents(dirname(__DIR__) . '/VERSION'));
    expectHeader($headers, 'X-Sproutsite-API-Version', $version);
    if ($json !== null && ($json['version'] ?? null) !== $version) {
        throw new RuntimeException("Expected JSON response version $version.");
    }
}

if (in_array('--cors', $argv, true)) {
    require __DIR__ . '/cors.php';
    exit;
}

if (in_array('--test-endpoints', $argv, true)) {
    require __DIR__ . '/test-endpoints.php';
    exit;
}

[$landing, $landingHeaders] = request("$base/", 'GET', 200);
expectContains($landing, '<h1>Sproutsite API</h1>');
expectContains($landing, 'https://api.sproutsite.dev/contact');
expectHeader($landingHeaders, 'X-Content-Type-Options', 'nosniff');
expectHeader($landingHeaders, 'Content-Type', 'text/html; charset=utf-8');
expectApiVersion($landingHeaders);
expectContains($landing, '<p>Version ' . trim(file_get_contents(dirname(__DIR__) . '/VERSION')) . '</p>');
request("$base/assets/sproutsite-api.css", 'GET', 200);
request("$base/assets/sproutsite-logo.svg", 'GET', 200);
request("$base/assets/sproutsite-logo-horizontal.svg", 'GET', 200);

$fields = [
    'name' => 'Example Visitor',
    'email' => 'visitor@example.test',
    'message' => '<b>Synthetic message only</b>',
    'locale' => 'en',
];
$json = ['Content-Type: application/json'];
$authorized = [...$json, "Authorization: Bearer $key"];
$form = ['Content-Type: application/x-www-form-urlencoded'];

if (!in_array('--public', $argv, true)) {
    [$health, $headers] = request("$base/healthz", 'GET', 200);
    $health = json_decode($health, true, flags: JSON_THROW_ON_ERROR);
    if (($health['status'] ?? null) !== 'ok') {
        throw new RuntimeException('The service did not report healthy.');
    }
    expectApiVersion($headers, $health);
    request("$base/unknown", 'GET', 404);
    request("$base/contact", 'GET', 405);
    request("$base/contact", 'POST', 415, 'example', ['Content-Type: text/plain']);
    request("$base/contact", 'POST', 400, '{', $authorized);
    request("$base/contact", 'POST', 413, str_repeat('x', 16385), $authorized);
    request("$base/contact", 'POST', 401, json_encode($fields), [...$json, 'Authorization: Bearer ' . str_repeat('0', 64)]);
    request("$base/contact", 'POST', 422, json_encode([...$fields, 'message' => ['bad shape']]), $authorized);
} else {
    request("$base/healthz", 'GET', 404);
}

[$unauthorized, $headers] = request("$base/contact", 'POST', 401, json_encode($fields), $json);
expectApiVersion($headers, json_decode($unauthorized, true, flags: JSON_THROW_ON_ERROR));
expectHeader($headers, 'WWW-Authenticate', 'Bearer');
[$accepted, $headers] = request("$base/contact", 'POST', 200, json_encode($fields), $authorized);
$outcome = json_decode($accepted, true, flags: JSON_THROW_ON_ERROR);
expectApiVersion($headers, $outcome);
unset($outcome['version']);
if ($outcome !== ['status' => 'accepted', 'mode' => 'test', 'locale' => 'en']) {
    throw new RuntimeException('Unexpected contact test result.');
}
expectHeader($headers, 'Cache-Control', 'no-store');
expectContains(request("$base/contact", 'POST', 422, json_encode([...$fields, 'email' => 'invalid']), $authorized)[0], 'invalid_fields');
if (in_array('--public', $argv, true)) {
    // Traefik allows a burst of five requests; wait for the next one before the honeypot checks.
    sleep(7);
}
// A filled honeypot is answered like a valid message, even when the other fields are invalid.
$honeypot = json_decode(request("$base/contact", 'POST', 200, json_encode([...$fields, 'email' => 'invalid', 'website' => 'https://spam.example']), $authorized)[0], true, flags: JSON_THROW_ON_ERROR);
if (($honeypot['status'] ?? null) !== 'accepted') {
    throw new RuntimeException('A filled honeypot must be answered as accepted.');
}
request("$base/contact", 'POST', 200, json_encode([...$fields, 'website' => '']), $authorized);
[$html, $headers] = request("$base/contact", 'POST', 200, http_build_query([
    ...$fields, 'locale' => 'de', 'test_key' => $key,
]), $form);
expectContains($html, 'lang="de"');
expectContains($html, 'Test erfolgreich.');
expectHeader($headers, 'Content-Type', 'text/html; charset=utf-8');
expectApiVersion($headers);
foreach ([$key, $fields['email'], $fields['message']] as $privateValue) {
    if (str_contains($html, $privateValue) || str_contains($accepted, $privateValue)) {
        throw new RuntimeException('Test credentials or submitted values appeared in the response.');
    }
}
