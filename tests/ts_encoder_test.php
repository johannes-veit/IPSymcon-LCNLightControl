<?php

declare(strict_types=1);

function encodeShort(string $table, int $key): string
{
    $tableIndex = array_search($table, ['A', 'B', 'C', 'D'], true);
    if ($tableIndex === false) {
        throw new InvalidArgumentException('table');
    }
    if ($key < 1 || $key > 8) {
        throw new InvalidArgumentException('key');
    }

    $tables = ['-', '-', '-', '-'];
    $tables[$tableIndex] = 'K';
    $keys = array_fill(0, 8, '0');
    $keys[$key - 1] = '1';

    return implode('', $tables) . implode('', $keys);
}

$tests = [
    ['A', 1, 'K---10000000'],
    ['A', 3, 'K---00100000'],
    ['A', 7, 'K---00000010'],
    ['B', 1, '-K--10000000'],
    ['C', 8, '--K-00000001'],
    ['D', 4, '---K00010000']
];

foreach ($tests as [$table, $key, $expected]) {
    $actual = encodeShort($table, $key);
    if ($actual !== $expected || strlen($actual) !== 12) {
        fwrite(STDERR, sprintf("FAIL %s%d: %s != %s\n", $table, $key, $actual, $expected));
        exit(1);
    }
}

echo "TS encoder tests OK\n";
