<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';

// Independent, session-backed portfolio demonstration using fictional inventory.
function catalog(): array
{
    return [
        1 => ['name' => 'Travel organizer', 'category' => 'Everyday essentials', 'price' => 1290, 'stock' => 12],
        2 => ['name' => 'Cotton travel pouch', 'category' => 'Personal care', 'price' => 790, 'stock' => 8],
        3 => ['name' => 'Reusable water bottle', 'category' => 'Wellness accessories', 'price' => 1590, 'stock' => 6],
    ];
}

function newStore(): array
{
    $stock = [];
    foreach (catalog() as $id => $product) {
        $stock[$id] = $product['stock'];
    }
    return ['cart' => [], 'orders' => [], 'stock' => $stock];
}

function positiveInt(mixed $value): int
{
    if (!is_string($value) && !is_int($value)) {
        throw new DomainException('Invalid number.');
    }
    $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($result === false) {
        throw new DomainException('Invalid number.');
    }
    return $result;
}

function cartLines(array $store): array
{
    $products = catalog();
    $lines = [];
    foreach ($store['cart'] as $id => $quantity) {
        $product = $products[$id];
        $lines[] = ['id' => $id, 'name' => $product['name'], 'price' => $product['price'],
            'quantity' => $quantity, 'subtotal' => $product['price'] * $quantity];
    }
    return $lines;
}

function cartTotal(array $store): int
{
    return array_sum(array_column(cartLines($store), 'subtotal'));
}

function applyStoreAction(array &$session, array $post): string
{
    if (!validCsrf($session, $post['csrf'] ?? null)) {
        throw new DomainException('Invalid request token.');
    }
    $store = $session['store'] ?? newStore();
    $action = $post['action'] ?? null;
    if ($action === 'add' || $action === 'remove') {
        $id = positiveInt($post['id'] ?? null);
        if (!isset(catalog()[$id])) {
            throw new DomainException('Unknown product.');
        }
        if ($action === 'remove') {
            unset($store['cart'][$id]);
            $message = 'Item removed.';
        } else {
            $quantity = positiveInt($post['quantity'] ?? null);
            $current = $store['cart'][$id] ?? 0;
            if ($quantity > $store['stock'][$id] - $current) {
                throw new DomainException('Quantity exceeds available stock.');
            }
            $store['cart'][$id] = $current + $quantity;
            $message = 'Item added.';
        }
    } elseif ($action === 'checkout') {
        if (!$store['cart']) {
            throw new DomainException('Your cart is empty.');
        }
        foreach ($store['cart'] as $id => $quantity) {
            if ($quantity > $store['stock'][$id]) {
                throw new DomainException('Insufficient stock.');
            }
        }
        $store['orders'][] = ['id' => count($store['orders']) + 1,
            'lines' => cartLines($store), 'total' => cartTotal($store)];
        foreach ($store['cart'] as $id => $quantity) {
            $store['stock'][$id] -= $quantity;
        }
        $store['cart'] = [];
        $message = 'Demo order placed.';
    } else {
        throw new DomainException('Unknown action.');
    }
    $session['store'] = $store;
    return $message;
}

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(int $minor): string
{
    return '$' . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
}
