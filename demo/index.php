<?php
declare(strict_types=1);
require __DIR__ . '/../src/storefront.php';
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$token = csrfToken($_SESSION);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $_SESSION['flash'] = applyStoreAction($_SESSION, $_POST);
    } catch (DomainException $e) {
        $_SESSION['flash'] = $e->getMessage();
    }
    header('Location: /', true, 303);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit;
}
$store = $_SESSION['store'] ?? newStore();
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
function hiddenFields(string $token, string $action, ?int $id = null): void
{
    echo '<input type="hidden" name="csrf" value="' . h($token) . '">';
    echo '<input type="hidden" name="action" value="' . h($action) . '">';
    if ($id !== null) {
        echo '<input type="hidden" name="id" value="' . $id . '">';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pharma | Retail workflow demo</title>
<link rel="stylesheet" href="/style.css">
</head>
<body>
<header><div class="wrap brand"><strong>PHARMA<span>.</span></strong><span>RETAIL WORKFLOW / DEMO</span></div></header>
<main class="wrap">
<section class="hero"><p class="eyebrow">SOFTWARE ENGINEERING / RETAIL SYSTEMS</p><h1>From catalog to order.</h1><p>Explore a session-based retail workflow with a fictional product catalog, validated cart quantities and server-calculated order totals.</p></section>
<?php if ($flash !== ''): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>
<section aria-labelledby="catalog"><div class="sectionhead"><h2 id="catalog">Product catalog</h2><span><?= count(catalog()) ?> sample products</span></div>
<div class="products">
<?php foreach (catalog() as $id => $product): ?>
<article class="card"><p class="eyebrow"><?= h($product['category']) ?></p><h3><?= h($product['name']) ?></h3><p class="price"><?= money($product['price']) ?></p><p class="muted"><?= $store['stock'][$id] ?> in stock</p>
<form method="post" action="/"><?php hiddenFields($token, 'add', $id); ?><label>Qty <input type="number" name="quantity" value="1" min="1" max="<?= max(1, $store['stock'][$id] - ($store['cart'][$id] ?? 0)) ?>" required></label><button <?= $store['stock'][$id] <= ($store['cart'][$id] ?? 0) ? 'disabled' : '' ?>>Add to cart</button></form></article>
<?php endforeach; ?>
</div></section>
<div class="columns"><section class="card"><h2>Your cart</h2>
<?php if (!$store['cart']): ?><p class="muted">Your cart is empty.</p><?php else: ?>
<?php foreach (cartLines($store) as $line): ?><div class="line"><div><strong><?= h($line['name']) ?></strong><p class="muted"><?= $line['quantity'] ?> × <?= money($line['price']) ?></p></div><strong><?= money($line['subtotal']) ?></strong><form method="post" action="/"><?php hiddenFields($token, 'remove', $line['id']); ?><button class="secondary">Remove</button></form></div><?php endforeach; ?>
<div class="total"><span>Total</span><strong><?= money(cartTotal($store)) ?></strong></div>
<form method="post" action="/"><?php hiddenFields($token, 'checkout'); ?><button>Place demo order</button></form><?php endif; ?></section>
<section class="card"><h2>Order history</h2><?php if (!$store['orders']): ?><p class="muted">No orders yet.</p><?php endif; ?>
<?php foreach (array_reverse($store['orders']) as $order): ?><div class="order"><div class="total"><strong>Order #<?= $order['id'] ?></strong><strong><?= money($order['total']) ?></strong></div><?php foreach ($order['lines'] as $line): ?><p class="muted"><?= h($line['name']) ?> × <?= $line['quantity'] ?></p><?php endforeach; ?></div><?php endforeach; ?></section></div>
<footer>Portfolio demonstration · Synthetic data · No payments or personal information · State is limited to this browser session.</footer>
</main></body></html>
