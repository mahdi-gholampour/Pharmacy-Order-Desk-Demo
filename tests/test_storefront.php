<?php
declare(strict_types=1);
require __DIR__ . '/../src/storefront.php';
$count = 0;
function expect(bool $condition, string $label): void
{
    global $count;
    if (!$condition) { throw new RuntimeException($label); }
    $count++;
}
function reject(array &$session, array $post, string $label): void
{
    $before = $session;
    try { applyStoreAction($session, $post); }
    catch (DomainException $e) { expect($session === $before, $label); return; }
    throw new RuntimeException('Unexpected acceptance: ' . $label);
}
$s = ['store' => newStore()];
$t = csrfToken($s);
$add = ['csrf' => $t, 'action' => 'add', 'id' => '1', 'quantity' => '2'];
expect(count(catalog()) === 3, 'catalog');
expect(cartTotal($s['store']) === 0, 'empty total');
reject($s, array_replace($add, ['csrf' => 'wrong']), 'csrf');
reject($s, array_replace($add, ['id' => '999']), 'unknown item');
reject($s, array_replace($add, ['quantity' => '0']), 'zero');
reject($s, array_replace($add, ['quantity' => '-1']), 'negative');
reject($s, array_replace($add, ['quantity' => '1.5']), 'fraction');
reject($s, array_replace($add, ['quantity' => ['2']]), 'array');
reject($s, array_replace($add, ['quantity' => '13']), 'stock limit');
applyStoreAction($s, $add + ['price' => '1']);
expect($s['store']['cart'][1] === 2, 'add quantity');
expect(cartTotal($s['store']) === 2580, 'server-side price');
applyStoreAction($s, $add);
expect($s['store']['cart'][1] === 4, 'accumulation');
reject($s, array_replace($add, ['quantity' => '9']), 'cumulative limit');
applyStoreAction($s, array_replace($add, ['id' => '2', 'quantity' => '1']));
expect(cartTotal($s['store']) === 5950, 'multi-item total');
applyStoreAction($s, ['csrf' => $t, 'action' => 'remove', 'id' => '2']);
expect(!isset($s['store']['cart'][2]), 'remove');
applyStoreAction($s, ['csrf' => $t, 'action' => 'checkout']);
expect($s['store']['cart'] === [], 'clear cart');
expect($s['store']['stock'][1] === 8, 'stock decrease');
expect($s['store']['orders'][0]['total'] === 5160, 'order total');
expect($s['store']['orders'][0]['lines'][0]['quantity'] === 4, 'order snapshot');
reject($s, ['csrf' => $t, 'action' => 'checkout'], 'empty checkout');
reject($s, ['csrf' => $t, 'action' => 'invalid'], 'unknown action');
expect(newStore()['stock'][1] === 12, 'independent store state');
expect(h('<script>') === '&lt;script&gt;', 'escaping');
expect(money(1290) === '$12.90', 'integer minor units');
echo "PASS: $count storefront checks\n";
