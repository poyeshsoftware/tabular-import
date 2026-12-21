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
$bad = [];
$rows = iterator_to_array(records(
    input("Item;private;units\n001;secret;0\n002;other;-1\n003;hello;"),
    required: ['units'], delimiter: ';', reject: $collect, rename: ['Item'=>'sku'],
    only: ['units','sku'],
    validate: fn($r) => $r['private'] && ctype_digit($r['units']) ? null : 'bad units'
));
if ($rows !== [2=>['units'=>'0','sku'=>'001']] || $bad !== [3=>'bad units',4=>'Blank required value: units']) exit(5);
foreach ([['rename'=>['a'=>'b']],['rename'=>['unknown'=>'x']],['only'=>['a','a']],['only'=>['x']],['validate'=>fn()=>false]] as $opt) {
    try { iterator_to_array(records(input("a,b\nx,y"), ...$opt)); exit(6); }
    catch (InvalidArgumentException|UnexpectedValueException $e) {}
}
echo "Projection and validation passed\n";
