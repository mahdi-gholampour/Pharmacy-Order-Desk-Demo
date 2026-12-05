<?php
declare(strict_types=1);
require __DIR__ . '/../src/order_repository.php';
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejected(callable $fn): bool {
    try { $fn(); return false; } catch (DomainException) { return true; }
}
$path = tempnam(sys_get_temp_dir(),'retail-db-');
try {
    $a=openRetailDb($path);$b=openRetailDb($path);
    $ownerA=str_repeat('a',32);$ownerB=str_repeat('b',32);
    $keyA=str_repeat('1',32);$keyB=str_repeat('2',32);
    check(sharedCatalog($a)[1]['stock']===12,'initial shared stock');
    $first=checkoutShared($a,$ownerA,$keyA,[1=>10]);
    check($first['total']===12900 && !$first['replayed'],'server-calculated checkout');
    check(sharedCatalog($b)[1]['stock']===2,'second connection sees stock change');
    $before=sharedCatalog($b);
    check(rejected(fn()=>checkoutShared($b,$ownerB,$keyB,[2=>1,1=>3])),'oversell rejected');
    check(sharedCatalog($b)===$before && sharedOrders($b,$ownerB)===[],'transaction rolled back');
    check(rejected(fn()=>checkoutShared($b,$ownerB,$keyB,[1=>1,2=>99])),'second-line failure rejected');
    check(sharedCatalog($b)===$before,'earlier stock update rolled back');
    $again=checkoutShared($b,$ownerA,$keyA,[1=>10]);
    check($again['id']===$first['id'] && $again['replayed'] && sharedCatalog($a)[1]['stock']===2,'idempotent replay');
    check(rejected(fn()=>checkoutShared($a,$ownerA,$keyA,[1=>1])),'conflicting replay rejected');
    $second=checkoutShared($b,$ownerB,$keyB,[1=>2,2=>1]);
    check($second['total']===3370 && sharedCatalog($a)[1]['stock']===0,'second checkout and shared stock');
    check(count(sharedOrders($a,$ownerA))===1 && count(sharedOrders($a,$ownerB))===1,'session-scoped order history');
    $a=null;$b=null;$c=openRetailDb($path);
    check(sharedCatalog($c)[1]['stock']===0 && (int)sharedOrders($c,$ownerA)[0]['total']===12900,'persisted across database reopen');
    check($c->query('PRAGMA integrity_check')->fetchColumn()==='ok','SQLite integrity');
    check(!$c->query('PRAGMA foreign_key_check')->fetchAll(),'foreign-key integrity');
    echo "SHARED_ORDER_CHECKS: 14\n";
} finally {
    $a=null;$b=null;$c=null;
    unlink($path);
}
