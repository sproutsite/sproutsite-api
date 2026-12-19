<?php

declare(strict_types=1);

// Run with: php tests/contact-sites.php
require dirname(__DIR__) . '/src/contact-sites.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$testKey = str_repeat('a', 64);
$defaultKey = str_repeat('b', 64);
$siteKey = str_repeat('c', 64);
$file = tempnam(sys_get_temp_dir(), 'sproutsite-sites-');
$site = [
    'name' => 'benkert.life',
    'key' => $siteKey,
    'origin' => 'https://benkert.life',
    'to' => 'contact@example.test',
    'subject' => 'Message from benkert.life',
];
$write = static fn (mixed $value) => file_put_contents($file, is_string($value) ? $value : json_encode($value));

putenv("FORM_TEST_KEY=$testKey");
putenv("FORM_KEY=$defaultKey");
putenv('CONTACT_MAIL_TO=owner@example.test');
putenv("CONTACT_SITES_FILE=$file");
// Mute the expected configuration errors of the negative cases.
ini_set('error_log', '/dev/null');

try {
    // Without a sites file, FORM_KEY keeps working as before.
    unlink($file);
    $sites = contactSites();
    check($sites !== false && count($sites) === 1, 'The default site must remain available.');
    check($sites[0]['name'] === 'Sproutsite' && $sites[0]['origin'] === null, 'The default site keeps its name.');
    check($sites[0]['subject'] === 'Sproutsite contact form', 'The default site keeps its subject.');

    $write(['benkert-life' => $site]);
    $sites = contactSites();
    check($sites !== false && count($sites) === 2, 'Sites from the file are added.');
    check(contactSiteForKey($sites, $siteKey)['id'] === 'benkert-life', 'The key selects its site.');
    check(contactSiteForKey($sites, $defaultKey)['id'] === 'default', 'FORM_KEY selects the default site.');
    check(contactSiteForKey($sites, str_repeat('d', 64)) === null, 'Unknown keys match no site.');
    check(contactSiteForKey($sites, null) === null, 'A missing key matches no site.');

    // Without FORM_KEY, only the file sites are available.
    putenv('FORM_KEY');
    check(count(contactSites() ?: []) === 1, 'The file works without FORM_KEY.');
    putenv("FORM_KEY=$defaultKey");

    foreach ([
        'not json',
        [$site],
        ['default' => $site],
        ['Benkert' => $site],
        ['benkert-life' => [...$site, 'smtp' => 'not allowed']],
        ['benkert-life' => [...$site, 'key' => 'short']],
        ['benkert-life' => [...$site, 'key' => $testKey]],
        ['benkert-life' => [...$site, 'key' => $defaultKey]],
        ['benkert-life' => $site, 'second' => $site],
        ['benkert-life' => [...$site, 'to' => 'invalid']],
        ['benkert-life' => [...$site, 'origin' => 'http://benkert.life']],
        ['benkert-life' => [...$site, 'origin' => 'https://benkert.life/']],
        ['benkert-life' => [...$site, 'subject' => "Line\r\nBcc: other@example.test"]],
        ['benkert-life' => [...$site, 'name' => '']],
    ] as $index => $invalid) {
        $write($invalid);
        check(contactSites() === false, "Invalid sites file $index must be rejected.");
    }

    // The origin is optional.
    $withoutOrigin = $site;
    unset($withoutOrigin['origin']);
    $write(['benkert-life' => $withoutOrigin]);
    check(contactSites()[1]['origin'] === null, 'A site without origin is accepted.');
} finally {
    if (is_file($file)) {
        unlink($file);
    }
}

echo "Contact sites test passed.\n";
