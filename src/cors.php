<?php

declare(strict_types=1);

function requestOrigin(): ?string
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (strlen($origin) > 300
        || preg_match('~\Ahttps?://(?:[a-z0-9.-]+|\[[0-9a-f:.]+\])(?::[0-9]{1,5})?\z~i', $origin) !== 1
        || filter_var($origin, FILTER_VALIDATE_URL) === false
    ) {
        return null;
    }
    return $origin;
}

function allowApiOrigin(string $origin): void
{
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Expose-Headers: Location, X-Sproutsite-API-Version');
}

function allowAuthenticatedApiOrigin(): void
{
    $origin = requestOrigin();
    if ($origin !== null) {
        allowApiOrigin($origin);
    }
}

function configureApiCors(?string $path, string $requestMethod, bool $authenticated): void
{
    $endpointMethod = match ($path) {
        '/contact', '/test/images', '/test/values', '/test/values/lookup' => 'POST',
        default => preg_match('~\A/test/values/[a-f0-9]{32}\z~', $path ?? '') === 1 ? 'GET' : null,
    };
    if ($endpointMethod === null) {
        return;
    }

    $origin = requestOrigin();
    $configuredOrigins = getenv('API_ALLOWED_ORIGINS');
    $allowedOrigins = array_map('trim', explode(',', $configuredOrigins === false
        ? 'https://sproutsite.dev'
        : $configuredOrigins));
    $listed = $origin !== null && in_array($origin, $allowedOrigins, true);

    if ($requestMethod === 'OPTIONS') {
        header('Vary: Origin, Access-Control-Request-Method, Access-Control-Request-Headers', false);
        $requestedMethod = $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] ?? '';
        $requestedHeaders = strtolower($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? '');
        $headers = $requestedHeaders === '' ? [] : array_map('trim', explode(',', $requestedHeaders));
        if ($origin === null || $requestedMethod !== $endpointMethod
            || array_diff($headers, ['authorization', 'content-type']) !== []
            || (!$listed && !in_array('authorization', $headers, true))
        ) {
            jsonResponse(403, ['error' => 'cors_preflight_denied']);
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: ' . $endpointMethod);
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        header('Access-Control-Max-Age: 300');
        http_response_code(204);
        exit;
    }

    header('Vary: Origin', false);
    if ($origin !== null && ($authenticated || $listed)) {
        allowApiOrigin($origin);
    }
}
