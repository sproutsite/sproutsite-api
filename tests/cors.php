<?php

declare(strict_types=1);

// Run through smoke.php so this suite shares the HTTP assertions.
$localOrigin = 'http://localhost:4321';
$officialOrigin = 'https://sproutsite.dev';
$contact = "$base/contact";
$payload = json_encode([
    'name' => 'Example Visitor',
    'email' => 'visitor@example.test',
    'message' => 'Synthetic CORS test only',
]);
$json = ['Content-Type: application/json'];
$local = ["Origin: $localOrigin"];
$preflight = [
    ...$local,
    'Access-Control-Request-Method: POST',
    'Access-Control-Request-Headers: authorization,content-type',
];

[$body, $headers] = request($contact, 'OPTIONS', 204, headers: $preflight);
if ($body !== '') {
    throw new RuntimeException('CORS preflight responses must be empty.');
}
expectHeader($headers, 'Access-Control-Allow-Origin', $localOrigin);
expectHeader($headers, 'Access-Control-Allow-Methods', 'POST');
expectHeader($headers, 'Access-Control-Allow-Headers', 'Authorization, Content-Type');
expectVary($headers, ['origin', 'access-control-request-method', 'access-control-request-headers']);

[, $headers] = request($contact, 'POST', 401, $payload, [...$local, ...$json]);
expectNoCorsOrigin($headers);

[, $headers] = request($contact, 'POST', 401, $payload, ["Origin: $officialOrigin", ...$json]);
expectHeader($headers, 'Access-Control-Allow-Origin', $officialOrigin);

[, $headers] = request($contact, 'POST', 200, $payload, [
    ...$local,
    ...$json,
    "Authorization: Bearer $key",
]);
expectHeader($headers, 'Access-Control-Allow-Origin', $localOrigin);
expectHeader($headers, 'Access-Control-Expose-Headers', 'Location, X-Sproutsite-API-Version');
expectVary($headers, ['origin']);

if (!in_array('--public', $argv, true)) {
    [, $headers] = request($contact, 'POST', 200, http_build_query([
        ...json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
        'test_key' => $key,
    ]), [...$local, 'Content-Type: application/x-www-form-urlencoded']);
    expectHeader($headers, 'Access-Control-Allow-Origin', $localOrigin);

    [, $headers] = request($contact, 'POST', 401, $payload, [
        'Origin: https://sproutsite.dev.example.test',
        ...$json,
        'Authorization: Bearer ' . str_repeat('0', 64),
    ]);
    expectNoCorsOrigin($headers);

    [, $headers] = request($contact, 'OPTIONS', 403, headers: [
        ...$local,
        'Access-Control-Request-Method: POST',
        'Access-Control-Request-Headers: content-type',
    ]);
    expectNoCorsOrigin($headers);

    [, $headers] = request($contact, 'OPTIONS', 403, headers: [
        ...$local,
        'Access-Control-Request-Method: POST',
        'Access-Control-Request-Headers: authorization, x-unexpected-header',
    ]);
    expectNoCorsOrigin($headers);

    [, $headers] = request("$base/test/values/" . str_repeat('a', 32), 'OPTIONS', 204, headers: [
        ...$local,
        'Access-Control-Request-Method: GET',
        'Access-Control-Request-Headers: authorization',
    ]);
    expectHeader($headers, 'Access-Control-Allow-Methods', 'GET');
}

function expectNoCorsOrigin(array $headers): void
{
    foreach ($headers as $header) {
        if (strncasecmp($header, 'Access-Control-Allow-Origin:', strlen('Access-Control-Allow-Origin:')) === 0) {
            throw new RuntimeException('An untrusted request received a CORS origin.');
        }
    }
}


function expectVary(array $headers, array $expected): void
{
    $fields = [];
    foreach ($headers as $header) {
        if (strncasecmp($header, 'Vary:', 5) === 0) {
            array_push($fields, ...array_map('trim', explode(',', strtolower(substr($header, 5)))));
        }
    }
    if (array_diff($expected, $fields) !== []) {
        throw new RuntimeException('The response does not vary on all expected request headers.');
    }
}
