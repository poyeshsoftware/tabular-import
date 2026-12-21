<?php
require __DIR__.'/records.php';
use function PoyeshSoftware\TabularImport\records;
function input(string $data) {
    $f = fopen('php://temp','w+');
    fwrite($f,$data);
    rewind($f);
    return $f;
}
$bad = [];
$collect = function ($n, $why) use (&$bad) { $bad[$n] = $why; };
$rows = iterator_to_array(records(input("\xEF\xBB\xBF\"sku\";name\r\n001;\"one;\ntwo\"\n2\n;bad\n\n0;zero"), ['sku'], ';', $collect));
if ($rows !== [2 => ['sku'=>'001','name'=>"one;\ntwo"],6=>['sku'=>'0','name'=>'zero']] || array_keys($bad) !== [3,4]) exit(1);
foreach (['', 'id, id', 'id,', 'other', "id\na,b", "id\n ", "id,1"] as $s) {
    try { iterator_to_array(records(input($s), ['id'])); exit(2); }
    catch (UnexpectedValueException $e) {}
}
echo "All checks passed\n";
