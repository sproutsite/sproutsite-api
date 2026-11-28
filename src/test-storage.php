<?php

declare(strict_types=1);

const TEST_VALUE_TTL = 86400;
const TEST_VALUE_CAPACITY = 1000;

function testStorage(): PDO
{
    $directory = getenv('TEST_DATA_DIR') ?: '/var/lib/sproutsite-api/test-data';
    $database = new PDO('sqlite:' . $directory . '/test-values.sqlite', options: [PDO::ATTR_TIMEOUT => 3]);
    $database->exec(
        'CREATE TABLE IF NOT EXISTS test_values (
            id TEXT PRIMARY KEY,
            value TEXT NOT NULL,
            expires_at INTEGER NOT NULL
        )'
    );

    $purge = $database->prepare('DELETE FROM test_values WHERE expires_at <= :now');
    $purge->execute(['now' => time()]);

    return $database;
}

function storeTestValue(PDO $database, string $value): ?array
{
    $id = bin2hex(random_bytes(16));
    $expiresAt = time() + TEST_VALUE_TTL;
    $statement = $database->prepare(
        'INSERT INTO test_values (id, value, expires_at)
        SELECT :id, :value, :expires_at
        WHERE (SELECT COUNT(*) FROM test_values) < :capacity'
    );
    $statement->bindValue(':id', $id);
    $statement->bindValue(':value', $value);
    $statement->bindValue(':expires_at', $expiresAt, PDO::PARAM_INT);
    $statement->bindValue(':capacity', TEST_VALUE_CAPACITY, PDO::PARAM_INT);
    $statement->execute();

    return $statement->rowCount() === 1
        ? ['id' => $id, 'expiresAt' => gmdate(DATE_RFC3339, $expiresAt)]
        : null;
}

function readTestValue(PDO $database, string $id): ?array
{
    $statement = $database->prepare(
        'SELECT value, expires_at FROM test_values WHERE id = :id AND expires_at > :now'
    );
    $statement->execute(['id' => $id, 'now' => time()]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);

    return $record === false ? null : [
        'id' => $id,
        'value' => $record['value'],
        'expiresAt' => gmdate(DATE_RFC3339, $record['expires_at']),
    ];
}
