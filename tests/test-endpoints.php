<?php

declare(strict_types=1);

// Run through smoke.php so both suites share the HTTP assertions.
$public = in_array('--public', $argv, true);
$call = static function (...$arguments) use ($public): array {
    static $previousRequest = false;
    if ($public && $previousRequest) {
        sleep(6);
    }
    $previousRequest = true;
    return request(...$arguments);
};
$authorization = ["Authorization: Bearer $key"];
$json = [...$authorization, 'Content-Type: application/json'];
$form = ['Content-Type: application/x-www-form-urlencoded'];
$value = 'Sample <strong>value & text</strong>';

[$saved, $headers] = $call("$base/test/values", 'POST', 201, json_encode(['value' => $value]), $json);
$record = json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
expectApiVersion($headers, $record);
$id = $record['id'];
if (preg_match('/\A[a-f0-9]{32}\z/', $id) !== 1 || strtotime($record['expiresAt']) <= time()) {
    throw new RuntimeException('The stored value has no usable ID or expiration.');
}
expectHeader($headers, 'Location', "/test/values/$id");
[$read, $headers] = $call("$base/test/values/$id", 'GET', 200, headers: $authorization);
$retrieved = json_decode($read, true, flags: JSON_THROW_ON_ERROR);
expectApiVersion($headers, $retrieved);
if ($retrieved['id'] !== $id || $retrieved['value'] !== $value || $retrieved['expiresAt'] !== $record['expiresAt']) {
    throw new RuntimeException('The retrieved record does not match the stored value.');
}

[$html, $headers] = $call("$base/test/values", 'POST', 201, http_build_query([
    'value' => $value,
    'locale' => 'de',
    'test_key' => $key,
]), $form);
expectContains($html, 'lang="de"');
expectApiVersion($headers);
if (preg_match('~<dd>([a-f0-9]{32})</dd>~', $html, $match) !== 1 || $match[1] === $id) {
    throw new RuntimeException('The HTML confirmation must contain a new ID.');
}
[$html, $headers] = $call("$base/test/values/lookup", 'POST', 200, http_build_query([
    'id' => $match[1],
    'locale' => 'de',
    'test_key' => $key,
]), $form);
expectContains($html, '&lt;strong&gt;value &amp; text&lt;/strong&gt;');
expectApiVersion($headers);
if (str_contains($html, $value) || str_contains($html, $key)) {
    throw new RuntimeException('The lookup response contains unescaped data or the test key.');
}

function multipart(array $fields, string $image, bool $duplicate = false): string
{
    $body = '';
    foreach ($fields as $name => $value) {
        $body .= "--sproutsite-smoke\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
    }
    $file = "--sproutsite-smoke\r\nContent-Disposition: form-data; name=\"image\"; filename=\"sample.png\"\r\n"
        . "Content-Type: image/png\r\n\r\n$image\r\n";
    return $body . $file . ($duplicate ? $file : '') . "--sproutsite-smoke--\r\n";
}

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/2ioAAAAASUVORK5CYII=', true);
$multipart = ['Content-Type: multipart/form-data; boundary=sproutsite-smoke'];
$jsonUpload = [...$multipart, ...$authorization, 'Accept: application/json'];
[$uploaded, $headers] = $call("$base/test/images", 'POST', 200, multipart([], $png), $jsonUpload);
$image = json_decode($uploaded, true, flags: JSON_THROW_ON_ERROR);
expectApiVersion($headers, $image);
unset($image['version']);
if ($image !== [
    'mimeType' => 'image/png',
    'sizeBytes' => strlen($png),
    'width' => 1,
    'height' => 1,
]) {
    throw new RuntimeException('The image metadata does not match the test fixture.');
}
[$html, $headers] = $call("$base/test/images", 'POST', 200, multipart(['test_key' => $key, 'locale' => 'de'], $png), $multipart);
expectContains($html, 'Das Bild wurde geprüft und anschließend verworfen.');
expectContains($html, 'image/png');
expectApiVersion($headers);

if (!$public) {
    $inlineForm = [...$form, 'Accept: application/json'];
    $inlineUpload = [...$multipart, 'Accept: application/json'];
    $readInline = static function (array $response) use ($key): array {
        [$body, $headers] = $response;
        expectHeader($headers, 'Content-Type', 'application/json; charset=utf-8');
        $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        expectApiVersion($headers, $data);
        if (str_contains($body, $key)) {
            throw new RuntimeException('The test key appeared in an inline response.');
        }
        return $data;
    };
    $contact = $readInline($call("$base/contact", 'POST', 200, http_build_query([
        'name' => 'Example Visitor',
        'email' => 'visitor@example.test',
        'message' => 'Synthetic inline contact test',
        'test_key' => $key,
    ]), $inlineForm));
    $stored = $readInline($call("$base/test/values", 'POST', 201, http_build_query([
        'value' => $value,
        'test_key' => $key,
    ]), $inlineForm));
    $found = $readInline($call("$base/test/values/lookup", 'POST', 200, http_build_query([
        'id' => $stored['id'],
        'test_key' => $key,
    ]), $inlineForm));
    $uploaded = $readInline($call("$base/test/images", 'POST', 200, multipart(['test_key' => $key], $png), $inlineUpload));
    if ($contact['mode'] !== 'test' || $found['value'] !== $value || $uploaded['mimeType'] !== 'image/png') {
        throw new RuntimeException('Unexpected result from inline endpoints.');
    }
    $readInline($call("$base/test/values/lookup", 'POST', 422, http_build_query([
        'id' => 'invalid',
        'test_key' => $key,
    ]), $inlineForm));
    $readInline($call("$base/test/images", 'POST', 401, multipart([], $png), $inlineUpload));

    $call("$base/test/values/$id", 'GET', 401);
    $call("$base/test/values/" . bin2hex(random_bytes(16)), 'GET', 404, headers: $authorization);
    $call("$base/test/values", 'POST', 422, json_encode(['value' => ['unexpected']]), $json);
    $call("$base/test/values/lookup", 'POST', 422, http_build_query(['id' => 'invalid', 'test_key' => $key]), $form);
    $call("$base/test/images", 'POST', 401, multipart([], $png), $multipart);
    $call("$base/test/images", 'POST', 422, multipart([], 'not an image'), $jsonUpload);
    $call("$base/test/images", 'POST', 400, multipart([], $png, duplicate: true), $jsonUpload);
    $call("$base/test/images", 'POST', 200, multipart([], $png . str_repeat("\0", 17 * 1024)), $jsonUpload);
    $call("$base/test/images", 'POST', 413, multipart([], str_repeat('x', 5 * 1024 * 1024 + 1)), $jsonUpload);
}
