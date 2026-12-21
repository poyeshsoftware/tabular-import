# Tabular Import for PHP

Read supplier files, survey exports or mailing lists one logical record at a time. PHP 8.1+, no runtime dependencies.

Install with `composer require poyeshsoftware/tabular-import:^0.2`. To try a checkout directly, require `records.php` instead of the Composer autoloader.

```php
require 'vendor/autoload.php';
use function PoyeshSoftware\TabularImport\records;

$input = fopen('inventory.csv', 'rb');
$reject = function (int $number, string $why) {
    fprintf(STDERR, "Record %d: %s\n", $number, $why);
};

try {
    foreach (records($input, ['sku', 'stock'], ',', $reject) as $number => $row) {
        echo $row['sku'], " → ", $row['stock'], PHP_EOL;
    }
} finally {
    fclose($input);
}
```

Try this as inventory.csv.

```csv
sku,stock,name
001,12,"Tea, green"
002,,Coffee
003,0,Mint
```

Records 2 and 4 pass. Record 3 is rejected because stock is blank. Zero is valid. Without the callback, a rejected row throws UnexpectedValueException. If you need all-or-nothing imports, validate first or use a transaction.

- Provide a seekable file or php://temp stream at the header. You own the stream. UTF-8 BOMs are accepted.
- Use comma, semicolon, pipe or a tab. Headers are trimmed, case-sensitive, unique and nonempty. Integer keys are rejected to avoid PHP array coercion.
- Values stay strings. Whitespace-only required fields are rejected. Blank records are skipped but still count toward record numbers. Quoted newlines stay inside a record.
- Missing required columns always stop the import. PHP fgetcsv handles quoting, including its tolerance for malformed quotes. This checks structure and required values, not business types or full CSV syntax.

Run `php test.php` for the self-contained checks. MIT licensed.

## Example · validate a club archive

A [chess](https://boardgammon.com/chess/) club might maintain one row per game. Try this semicolon export. This is a sample file format you can keep by hand.

```csv
round;white;black;result
1;Rae;Lou;1-0
2;Lou;Rae;
3;Rae;Lou;1/2-1/2
```

With the rejection handler above, use `records($input, ['round', 'white', 'black', 'result'], ';', $reject)`. The importer skips the unfinished second game and reports record 3. Check the result vocabulary separately if your system only accepts specific scores.

## Handle changing supplier headers

A vendor might rename a column or add internal notes to its export. Rename columns once, validate against the resulting names, and keep only the fields your application needs. In this example a negative count is a data issue, while a count of zero is valid.

```php
use function PoyeshSoftware\TabularImport\records;

$input = fopen('php://temp', 'w+');
fwrite($input, "Item;units;cost\n001;0;90\n002;-1;60\n");
rewind($input);
$issues = [];

$rows = records(
    $input,
    required: ['sku', 'units'],
    delimiter: ';',
    reject: function ($number, $reason) use (&$issues) {
        $issues[$number] = $reason;
    },
    rename: ['Item' => 'sku'],
    only: ['sku', 'units'],
    validate: fn($row) => preg_match('/^[0-9]+$/D', $row['units'])
        ? null : 'Expected a nonnegative stock count',
);
$accepted = iterator_to_array($rows);
fclose($input);
```

The accepted array contains record 2 with sku 001 and units 0. Record 3 appears in issues. Neither output includes the cost column.

| Stage | What happens |
|---|---|
| Header | Trim and rename exact, case-sensitive names in a single pass. Unknown sources or collisions stop the import. |
| Structure | Reject rows with the wrong width or blank required values. Required columns refer to the renamed headers. |
| Validation | The optional callback receives the full renamed row and logical record number. Return null to accept or a nonempty reason to reject. Exceptions propagate. |
| Projection | The only list controls which keys are yielded and in what order. An empty list keeps all columns. Projection can exclude fields from the output. Your validator still sees them. |

Both validation and reading are lazy. Consume the generator before closing the stream. For large files, write rejections to a log instead of collecting them in an array. Avoid logging raw records when the input contains personal data.

## Feed a report directly

If you also install [Tabular Totals](https://packagist.org/packages/poyeshsoftware/tabular-totals), you can pass a fresh generator to its totals function. The two packages work independently.

```php
$rows = PoyeshSoftware\TabularImport\records($input, ['sku', 'units']);
$summary = PoyeshSoftware\TabularTotals\totals($rows, ['sku'], 'units');
```

Here $input must be a newly opened comma-delimited stream. The summary stores one entry per SKU, even when the same SKU appears in thousands of records.
