<?php
declare(strict_types=1);

namespace PoyeshSoftware\TabularImport;

use Generator;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Yield one associative row at a time, keyed by logical record number.
 * Caller owns the stream. A rejection callback can collect bad rows.
 *
 * @param resource $stream
 * @param list<string> $required Columns that must exist and have nonblank values.
 * @param null|callable(int,string):void $reject
 * @return Generator<int,array<string,string>>
 */
function records($stream, array $required = [], string $delimiter = ',', ?callable $reject = null): Generator
{
    if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
        throw new InvalidArgumentException('Pass an open input stream');
    }
    if (!in_array($delimiter, [',', ';', "\t", '|'], true)) {
        throw new InvalidArgumentException('Unsupported delimiter');
    }

    // Remove a UTF-8 BOM before PHP decides whether the first field is quoted.
    $start = ftell($stream);
    if ($start === false || !stream_get_meta_data($stream)['seekable']) {
        throw new InvalidArgumentException('Use a seekable stream such as a file or php://temp');
    }
    if (fread($stream, 3) !== "\xEF\xBB\xBF" && fseek($stream, $start) !== 0) {
        throw new RuntimeException('Could not rewind input');
    }
    $read = static fn() => fgetcsv($stream, 0, $delimiter, '"', '');
    $names = $read();
    if (!$names || $names === [null]) {
        throw new UnexpectedValueException('Missing header');
    }
    $names = array_map('trim', $names);
    if (in_array('', $names, true) || count(array_unique($names)) !== count($names)) {
        throw new UnexpectedValueException('Blank or duplicate column name');
    }
    foreach ($names as $name) {
        if (is_int(array_key_first([$name => 1]))) {
            throw new UnexpectedValueException('Integer column names are not supported');
        }
    }
    foreach ($required as $name) {
        if (!in_array($name, $names, true)) {
            throw new UnexpectedValueException("Missing column: $name");
        }
    }
    $number = 1;
    while (($values = $read()) !== false) {
        ++$number;
        if ($values === [null]) {
            continue;
        }
        $error = null;
        if (count($names) !== count($values)) {
            $error = sprintf('Expected %d cells, got %d', count($names), count($values));
        } else {
            $row = array_combine($names, $values);
            foreach ($required as $name) {
                if (trim($row[$name]) === '') {
                    $error = "Blank required value: $name";
                    break;
                }
            }
        }
        if ($error !== null) {
            if ($reject === null) {
                throw new UnexpectedValueException("Record $number: $error");
            }
            $reject($number, $error);
            continue;
        }
        yield $number => $row;
    }
    if (!feof($stream)) {
        throw new RuntimeException('Input read failed');
    }
}
