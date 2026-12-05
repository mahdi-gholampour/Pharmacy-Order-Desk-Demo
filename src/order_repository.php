<?php
declare(strict_types=1);
require_once __DIR__ . '/storefront.php';

// Fictional shared inventory only. The historical MySQL schema is not loaded.
function openRetailDb(string $path): PDO
{
    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, category TEXT NOT NULL,
        price INTEGER NOT NULL CHECK(price>=0), stock INTEGER NOT NULL CHECK(stock>=0)
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY, owner TEXT NOT NULL, request_key TEXT NOT NULL,
        cart_hash TEXT NOT NULL, total INTEGER NOT NULL CHECK(total>=0),
        UNIQUE(owner,request_key)
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS order_lines (
        order_id INTEGER NOT NULL REFERENCES orders(id), product_id INTEGER NOT NULL REFERENCES products(id),
        name TEXT NOT NULL, price INTEGER NOT NULL CHECK(price>=0), quantity INTEGER NOT NULL CHECK(quantity>0),
        PRIMARY KEY(order_id,product_id)
    )');
    $seed = $db->prepare('INSERT OR IGNORE INTO products VALUES (?,?,?,?,?)');
    foreach (catalog() as $id => $p) {
        $seed->execute([$id, $p['name'], $p['category'], $p['price'], $p['stock']]);
    }
    return $db;
}

function sharedCatalog(PDO $db): array
{
    $result = [];
    foreach ($db->query('SELECT * FROM products ORDER BY id') as $row) {
        $id = (int) $row['id'];
        $result[$id] = ['name'=>$row['name'], 'category'=>$row['category'],
            'price'=>(int)$row['price'], 'stock'=>(int)$row['stock']];
    }
    return $result;
}

function normalizedCart(array $cart): array
{
    if (!$cart || count($cart) > count(catalog())) {
        throw new DomainException('Select items before checkout.');
    }
    $result = [];
    foreach ($cart as $id => $qty) {
        $id = positiveInt($id);
        $qty = positiveInt($qty);
        if (!isset(catalog()[$id]) || $qty > 100) {
            throw new DomainException('Invalid cart item.');
        }
        $result[$id] = $qty;
    }
    ksort($result, SORT_NUMERIC);
    return $result;
}

function checkoutShared(PDO $db, string $owner, string $requestKey, array $cart): array
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $owner) || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)) {
        throw new DomainException('Invalid checkout identity.');
    }
    $cart = normalizedCart($cart);
    $hash = hash('sha256', json_encode($cart, JSON_THROW_ON_ERROR));
    // Reserve the writer before inspecting stock. Never use session-local stock.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $find = $db->prepare('SELECT id, cart_hash, total FROM orders WHERE owner=? AND request_key=?');
        $find->execute([$owner, $requestKey]);
        $existing = $find->fetch();
        if ($existing) {
            if (!hash_equals($existing['cart_hash'], $hash)) {
                throw new DomainException('Checkout key already used with different items.');
            }
            $db->exec('COMMIT');
            return ['id'=>(int)$existing['id'], 'total'=>(int)$existing['total'], 'replayed'=>true];
        }

        $products = sharedCatalog($db);
        $total = 0;
        $update = $db->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');
        foreach ($cart as $id => $qty) {
            if (!isset($products[$id])) {
                throw new DomainException('Unknown item.');
            }
            $update->execute([$qty,$id,$qty]);
            if ($update->rowCount() !== 1) {
                throw new DomainException('Stock changed. Review your basket and try again.');
            }
            $total += $products[$id]['price'] * $qty;
        }
        $insert = $db->prepare('INSERT INTO orders(owner,request_key,cart_hash,total) VALUES (?,?,?,?)');
        $insert->execute([$owner,$requestKey,$hash,$total]);
        $order = (int)$db->lastInsertId();
        $line = $db->prepare('INSERT INTO order_lines VALUES (?,?,?,?,?)');
        foreach ($cart as $id => $qty) {
            $line->execute([$order,$id,$products[$id]['name'],$products[$id]['price'],$qty]);
        }
        $db->exec('COMMIT');
        return ['id'=>$order,'total'=>$total,'replayed'=>false];
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function sharedOrders(PDO $db, string $owner): array
{
    $orders = $db->prepare('SELECT id,total FROM orders WHERE owner=? ORDER BY id DESC');
    $orders->execute([$owner]);
    $rows = $orders->fetchAll();
    $lines = $db->prepare('SELECT name,price,quantity FROM order_lines WHERE order_id=? ORDER BY product_id');
    foreach ($rows as &$row) {
        $lines->execute([$row['id']]);
        $row['lines'] = $lines->fetchAll();
    }
    unset($row);
    return $rows;
}
