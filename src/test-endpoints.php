<?php

declare(strict_types=1);

require_once __DIR__ . '/test-storage.php';

const TEST_IMAGE_MAX_BYTES = 5 * 1024 * 1024;
const TEST_MULTIPART_MAX_BYTES = TEST_IMAGE_MAX_BYTES + 64 * 1024;

function testEndpointResponse(
    int $status,
    string $code,
    bool $html,
    string $locale = 'en',
    array $details = [],
): never {
    if (!$html) {
        jsonResponse($status, $status < 400 ? $details : ['error' => $code]);
    }

    $messages = [
        'stored' => ['The test value was saved. Copy the ID to retrieve it.', 'Der Testwert wurde gespeichert. Kopiere die ID, um ihn abzurufen.'],
        'found' => ['The stored test value was found.', 'Der gespeicherte Testwert wurde gefunden.'],
        'image_validated' => ['The image passed validation and was discarded.', 'Das Bild wurde geprüft und anschließend verworfen.'],
        'unauthorized' => ['Enter a valid test key.', 'Gib einen gültigen Testschlüssel ein.'],
        'invalid_body' => ['The request could not be read.', 'Die Anfrage konnte nicht gelesen werden.'],
        'invalid_locale' => ['Choose German or English.', 'Wähle Deutsch oder Englisch.'],
        'unsupported_media_type' => ['Submit the expected form encoding.', 'Verwende das erwartete Formularformat.'],
        'invalid_value' => ['Enter a text value of up to 4,000 bytes.', 'Gib einen Textwert mit maximal 4.000 Bytes ein.'],
        'invalid_id' => ['Enter the ID from the save confirmation.', 'Gib die ID aus der Speicherbestätigung ein.'],
        'not_found' => ['The test value is unknown or expired.', 'Der Testwert ist unbekannt oder abgelaufen.'],
        'invalid_image' => ['Upload exactly one JPEG, PNG, or WebP image.', 'Lade genau ein JPEG-, PNG- oder WebP-Bild hoch.'],
        'payload_too_large' => ['The submission exceeds the size limit.', 'Die Anfrage überschreitet das Größenlimit.'],
        'storage_full' => ['The test storage is full. Try again after older values expire.', 'Der Testspeicher ist voll. Versuche es erneut, wenn ältere Werte abgelaufen sind.'],
        'unavailable' => ['The test service is temporarily unavailable.', 'Der Testdienst ist vorübergehend nicht verfügbar.'],
    ];
    $labels = [
        'id' => ['ID', 'ID'],
        'value' => ['Value', 'Wert'],
        'expiresAt' => ['Expires at (UTC)', 'Gültig bis (UTC)'],
        'mimeType' => ['Format', 'Format'],
        'sizeBytes' => ['Size in bytes', 'Größe in Bytes'],
        'width' => ['Width in pixels', 'Breite in Pixeln'],
        'height' => ['Height in pixels', 'Höhe in Pixeln'],
    ];
    $language = $locale === 'de' ? 1 : 0;
    $title = $language === 1 ? 'Sproutsite-Formulartest' : 'Sproutsite form test';
    $message = $messages[$code][$language];
    $list = '';
    if ($details !== []) {
        $list = '<dl>';
        foreach ($details as $field => $value) {
            $text = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $label = $labels[$field][$language];
            $display = $field === 'value'
                ? '<textarea readonly rows="4" cols="24" aria-label="' . $label . '">' . $text . '</textarea>'
                : $text;
            $list .= '<dt>' . $label . '</dt><dd>' . $display . '</dd>';
        }
        $list .= '</dl>';
    }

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
        $list
    </main>
</body>
</html>
HTML;
    exit;
}

function loadTestValueInput(string $contentType, bool $formEncoded, bool $html): array
{
    if (!$formEncoded && $contentType !== 'application/json') {
        testEndpointResponse(415, 'unsupported_media_type', false);
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_BODY_BYTES) {
        testEndpointResponse(413, 'payload_too_large', $html);
    }
    $contents = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
    if ($contents === false) {
        testEndpointResponse(400, 'invalid_body', $html);
    }
    if (strlen($contents) > MAX_BODY_BYTES) {
        testEndpointResponse(413, 'payload_too_large', $html);
    }

    if ($formEncoded) {
        parse_str($contents, $data);
        return $data;
    }

    try {
        $decoded = json_decode($contents, false, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        jsonResponse(400, ['error' => 'invalid_json']);
    }
    if (!$decoded instanceof stdClass) {
        jsonResponse(400, ['error' => 'invalid_json']);
    }
    return (array) $decoded;
}

function requireTestKey(mixed $formKey, bool $html, string $locale): void
{
    $key = getenv('CONTACT_TEST_KEY');
    if (!is_string($key) || preg_match('/\A[a-f0-9]{64}\z/', $key) !== 1) {
        testEndpointResponse(503, 'unavailable', $html, $locale);
    }
    if (!authorizedTestRequest($key, $formKey)) {
        if (!$html) {
            header('WWW-Authenticate: Bearer');
        }
        testEndpointResponse(401, 'unauthorized', $html, $locale);
    }
    allowAuthenticatedApiOrigin();
}

function testRequestLocale(array $data, bool $html): string
{
    $locale = $data['locale'] ?? 'en';
    if ($locale !== 'de' && $locale !== 'en') {
        testEndpointResponse(422, 'invalid_locale', $html);
    }
    return $locale;
}

function handleTestValues(string $path, string $method, string $contentType): never
{
    $create = $path === '/test/values';
    $lookup = $path === '/test/values/lookup';
    $id = null;
    if (!$create && !$lookup) {
        if (preg_match('~\A/test/values/([a-f0-9]{32})\z~', $path, $matches) !== 1) {
            jsonResponse(404, ['error' => 'not_found']);
        }
        $id = $matches[1];
    }

    $allowedMethod = $id === null ? 'POST' : 'GET';
    if ($method !== $allowedMethod) {
        header('Allow: ' . $allowedMethod);
        jsonResponse(405, ['error' => 'method_not_allowed']);
    }
    $formEncoded = $method === 'POST' && $contentType === 'application/x-www-form-urlencoded';
    $html = !wantsJsonResponse() && $formEncoded;
    if ($lookup && !$formEncoded) {
        jsonResponse(415, ['error' => 'unsupported_media_type']);
    }

    $data = $method === 'POST' ? loadTestValueInput($contentType, $formEncoded, $html) : [];
    $locale = ($data['locale'] ?? null) === 'de' ? 'de' : 'en';
    requireTestKey($formEncoded ? ($data['test_key'] ?? null) : null, $html, $locale);
    $locale = testRequestLocale($data, $html);
    if ($lookup) {
        $id = $data['id'] ?? null;
        if (!is_string($id) || preg_match('/\A[a-f0-9]{32}\z/', $id) !== 1) {
            testEndpointResponse(422, 'invalid_id', $html, $locale);
        }
    }

    $value = $data['value'] ?? null;
    if ($create && !validText($value, 4000)) {
        testEndpointResponse(422, 'invalid_value', $html, $locale);
    }

    try {
        $database = testStorage();
        if ($create) {
            $result = storeTestValue($database, $value);
            if ($result === null) {
                testEndpointResponse(503, 'storage_full', $html, $locale);
            }
            header('Location: /test/values/' . $result['id']);
            testEndpointResponse(201, 'stored', $html, $locale, $result);
        }
        $result = readTestValue($database, $id);
    } catch (PDOException) {
        error_log('Sproutsite API test storage is unavailable.');
        testEndpointResponse(503, 'unavailable', $html, $locale);
    }
    if ($result === null) {
        testEndpointResponse(404, 'not_found', $html, $locale);
    }
    testEndpointResponse(200, 'found', $html, $locale, $result);
}

function handleTestImage(string $method, string $contentType): never
{
    if ($method !== 'POST') {
        header('Allow: POST');
        jsonResponse(405, ['error' => 'method_not_allowed']);
    }

    $html = !wantsJsonResponse() && !isset($_SERVER['HTTP_AUTHORIZATION']);
    if ($contentType !== 'multipart/form-data') {
        testEndpointResponse(415, 'unsupported_media_type', $html);
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > TEST_MULTIPART_MAX_BYTES) {
        testEndpointResponse(413, 'payload_too_large', $html);
    }
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        requireTestKey(null, $html, 'en');
    }

    try {
        [$data, $files] = request_parse_body([
            'post_max_size' => TEST_MULTIPART_MAX_BYTES,
            'upload_max_filesize' => TEST_IMAGE_MAX_BYTES,
            'max_file_uploads' => 1,
            'max_multipart_body_parts' => 3,
        ]);
    } catch (RequestParseBodyException) {
        testEndpointResponse(400, 'invalid_body', $html);
    }

    $locale = ($data['locale'] ?? null) === 'de' ? 'de' : 'en';
    requireTestKey($data['test_key'] ?? null, $html, $locale);
    $locale = testRequestLocale($data, $html);
    $file = $files['image'] ?? [];
    if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        testEndpointResponse(413, 'payload_too_large', $html, $locale);
    }
    $temporary = $file['tmp_name'] ?? null;
    if (count($files) !== 1 || ($file['error'] ?? null) !== UPLOAD_ERR_OK
        || !is_string($temporary) || !is_uploaded_file($temporary)
    ) {
        testEndpointResponse(422, 'invalid_image', $html, $locale);
    }
    if ($file['size'] > TEST_IMAGE_MAX_BYTES) {
        testEndpointResponse(413, 'payload_too_large', $html, $locale);
    }

    $type = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);
    $size = @getimagesize($temporary);
    if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)
        || $size === false || $size['mime'] !== $type || $size[0] < 1 || $size[1] < 1
    ) {
        testEndpointResponse(422, 'invalid_image', $html, $locale);
    }

    testEndpointResponse(200, 'image_validated', $html, $locale, [
        'mimeType' => $type,
        'sizeBytes' => $file['size'],
        'width' => $size[0],
        'height' => $size[1],
    ]);
}
