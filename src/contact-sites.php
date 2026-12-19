<?php

declare(strict_types=1);

/** FORM_TEST_KEY, or the former CONTACT_TEST_KEY when it is unset. */
function formTestKey(): string|false
{
    $key = getenv('FORM_TEST_KEY');
    return $key === false || $key === '' ? getenv('CONTACT_TEST_KEY') : $key;
}

/**
 * Websites that may send contact messages through POST /contact/send.
 *
 * The site from FORM_KEY and CONTACT_MAIL_TO keeps the behavior of earlier
 * versions. Further websites come from the private sites file
 * (CONTACT_SITES_FILE, default /etc/sproutsite-api/sites.json). Every site
 * shares the SMTP account and CONTACT_MAIL_FROM; it brings its own key,
 * recipient, sender name, subject and optional browser origin.
 *
 * @return list<array{id: string, name: string, key: string, origin: ?string, to: string, subject: string}>|false
 *         false when a configured value is invalid.
 */
function contactSites(): array|false
{
    $testKey = formTestKey();
    $sites = [];
    $defaultKey = getenv('FORM_KEY');
    if (is_string($defaultKey) && $defaultKey !== '') {
        $sites[] = [
            'id' => 'default',
            'name' => 'Sproutsite',
            'key' => $defaultKey,
            'origin' => null,
            'to' => (string) getenv('CONTACT_MAIL_TO'),
            'subject' => 'Sproutsite contact form',
        ];
    }

    $file = getenv('CONTACT_SITES_FILE') ?: '/etc/sproutsite-api/sites.json';
    if (is_file($file)) {
        $raw = is_readable($file) ? file_get_contents($file) : false;
        try {
            $entries = json_decode((string) $raw, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            error_log('Sproutsite API sites file is not valid JSON.');
            return false;
        }
        if (!is_array($entries) || array_is_list($entries) && $entries !== []) {
            error_log('Sproutsite API sites file must map site IDs to settings.');
            return false;
        }
        foreach ($entries as $id => $entry) {
            $site = contactSite((string) $id, $entry);
            if ($site === false) {
                error_log("Sproutsite API site $id is invalid.");
                return false;
            }
            $sites[] = $site;
        }
    }

    $keys = [];
    foreach ($sites as $site) {
        // Keys identify the site, so each must be unique and differ from the test key.
        if (preg_match('/\A[a-f0-9]{64}\z/', $site['key']) !== 1
            || $site['key'] === $testKey
            || isset($keys[$site['key']])
        ) {
            error_log("Sproutsite API site {$site['id']} has an invalid or duplicate key.");
            return false;
        }
        $keys[$site['key']] = true;
    }
    return $sites;
}

/** @return array{id: string, name: string, key: string, origin: ?string, to: string, subject: string}|false */
function contactSite(string $id, mixed $entry): array|false
{
    $allowed = ['name', 'key', 'origin', 'to', 'subject'];
    if (preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $id) !== 1 || $id === 'default'
        || !is_array($entry) || array_diff(array_keys($entry), $allowed) !== []
    ) {
        return false;
    }
    $text = static fn (mixed $value, int $limit): bool => is_string($value)
        && $value === trim($value) && $value !== ''
        && mb_strlen($value) <= $limit && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
    $origin = $entry['origin'] ?? null;
    if (!$text($entry['name'] ?? null, 80)
        || !$text($entry['subject'] ?? null, 150)
        || !is_string($entry['key'] ?? null)
        || filter_var($entry['to'] ?? null, FILTER_VALIDATE_EMAIL) === false
        || $origin !== null && (!is_string($origin)
            || preg_match('#\Ahttps://[a-z0-9.-]+(?::[0-9]{1,5})?\z#', $origin) !== 1)
    ) {
        return false;
    }
    return [
        'id' => $id,
        'name' => $entry['name'],
        'key' => $entry['key'],
        'origin' => $origin,
        'to' => $entry['to'],
        'subject' => $entry['subject'],
    ];
}

/**
 * @param list<array{id: string, name: string, key: string, origin: ?string, to: string, subject: string}> $sites
 * @return array{id: string, name: string, key: string, origin: ?string, to: string, subject: string}|null
 */
function contactSiteForKey(array $sites, mixed $providedKey): ?array
{
    if (!is_string($providedKey)) {
        return null;
    }
    $match = null;
    // Compare every key so the response time does not reveal which one matched.
    foreach ($sites as $site) {
        if (hash_equals($site['key'], $providedKey)) {
            $match = $site;
        }
    }
    return $match;
}
