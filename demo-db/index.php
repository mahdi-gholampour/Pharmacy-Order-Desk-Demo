<?php
declare(strict_types=1);
require __DIR__ . '/../src/order_repository.php';
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax',
    'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$folder = dirname(__DIR__) . '/outputs';
if (!is_dir($folder)) mkdir($folder, 0700, true);
$db = openRetailDb(getenv('RETAIL_DEMO_DB') ?: $folder . '/retail.sqlite3');
$_SESSION['retail_owner'] ??= bin2hex(random_bytes(16));
$_SESSION['retail_cart'] ??= [];
$_SESSION['retail_key'] ??= bin2hex(random_bytes(16));
$owner = $_SESSION['retail_owner'];
$token = csrfToken($_SESSION);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validCsrf($_SESSION, $_POST['csrf'] ?? null)) throw new DomainException('Invalid request token.');
        $action = $_POST['action'] ?? '';
        if ($action === 'add' || $action === 'remove') {
            $id = positiveInt($_POST['id'] ?? null);
            $products = sharedCatalog($db);
            if (!isset($products[$id])) throw new DomainException('Unknown item.');
            if ($action === 'add') {
                $qty = positiveInt($_POST['quantity'] ?? null);
                $old = $_SESSION['retail_cart'][$id] ?? 0;
                if ($qty > $products[$id]['stock'] - $old) throw new DomainException('Requested quantity exceeds current stock.');
                $_SESSION['retail_cart'][$id] = $old + $qty;
            } else {
                unset($_SESSION['retail_cart'][$id]);
            }
            $_SESSION['retail_key'] = bin2hex(random_bytes(16));
            $_SESSION['retail_flash'] = $action === 'add' ? 'Basket updated.' : 'Item removed.';
        } elseif ($action === 'checkout') {
            $key = $_POST['checkout_key'] ?? null;
            if (!is_string($key) || !hash_equals($_SESSION['retail_key'],$key)) throw new DomainException('Basket changed. Refresh and retry.');
            $order = checkoutShared($db,$owner,$key,$_SESSION['retail_cart']);
            $_SESSION['retail_cart'] = [];
            $_SESSION['retail_key'] = bin2hex(random_bytes(16));
            $_SESSION['retail_flash'] = 'Order #' . $order['id'] . ' confirmed.';
        } else {
            throw new DomainException('Unknown action.');
        }
    } catch (DomainException $e) {
        $_SESSION['retail_flash'] = $e->getMessage();
    } catch (PDOException $e) {
        // Do not expose database paths, SQL or internal state.
        $_SESSION['retail_flash'] = 'Database unavailable. Please try again.';
    }
    header('Location: /', true, 303);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit;
}
$products = sharedCatalog($db);
$cart = $_SESSION['retail_cart'];
$orders = sharedOrders($db,$owner);
$flash = $_SESSION['retail_flash'] ?? '';
unset($_SESSION['retail_flash']);
function fields(string $token,string $action,?int $id=null): void {
    echo '<input type="hidden" name="csrf" value="'.h($token).'"><input type="hidden" name="action" value="'.h($action).'">';
    if ($id !== null) echo '<input type="hidden" name="id" value="'.$id.'">';
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Retail order desk — shared inventory demo</title><link rel="stylesheet" href="/style.css"></head>
<body><main>
<header><div class="brand">RETAIL<span> / ORDER DESK</span></div><div class="eyebrow">FICTIONAL CATALOG · SQLITE TRANSACTIONS</div>
<h1>Stock you can trust.</h1><p>Browse shared inventory, reserve nothing until checkout, and keep an auditable order snapshot.</p></header>
<?php if ($flash!==''): ?><div class="notice" role="status"><?=h($flash)?></div><?php endif; ?>
<div class="layout"><section><div class="section-title"><h2>Live catalog</h2><span><?=count($products)?> sample items</span></div>
<div class="catalog"><?php foreach($products as $id=>$p): ?>
<article class="product" data-product="<?=$id?>"><div class="product-icon" aria-hidden="true"><?=str_pad((string)$id,2,'0',STR_PAD_LEFT)?></div>
<p class="category"><?=h($p['category'])?></p><h3><?=h($p['name'])?></h3>
<div class="row"><strong class="price"><?=money($p['price'])?></strong><span class="stock" data-stock="<?=$id?>"><?=$p['stock']?> available</span></div>
<form method="post"><?php fields($token,'add',$id); ?><label>Quantity<input name="quantity" type="number" min="1" max="<?=max(1,$p['stock']-($cart[$id]??0))?>" value="1" required></label>
<button <?=($p['stock']<=($cart[$id]??0))?'disabled':''?>>Add to basket</button></form></article>
<?php endforeach; ?></div><p class="muted">Inventory is shared between browser sessions. Basket quantities are not reservations.</p></section>
<aside><section class="panel"><div class="section-title"><h2>Basket</h2><span><?=array_sum($cart)?> units</span></div>
<?php $total=0; if(!$cart): ?><p class="muted">Your basket is empty.</p><?php endif; ?>
<?php foreach($cart as $id=>$qty): $p=$products[$id];$total+=$p['price']*$qty; ?>
<div class="line"><div><strong><?=h($p['name'])?></strong><p class="muted"><?=$qty?> × <?=money($p['price'])?></p></div><form method="post"><?php fields($token,'remove',(int)$id); ?><button class="secondary">Remove</button></form></div>
<?php endforeach; ?>
<?php if($cart): ?><div class="row total"><span>Order total</span><strong><?=money($total)?></strong></div><form method="post"><?php fields($token,'checkout'); ?><input type="hidden" name="checkout_key" value="<?=h($_SESSION['retail_key'])?>"><button class="wide">Confirm demo order</button></form><?php endif; ?>
</section><section class="panel"><h2>Order history</h2><?php if(!$orders): ?><p class="muted">No confirmed orders.</p><?php endif; ?>
<?php foreach($orders as $o): ?><div class="order"><div class="row"><strong>Order #<?=$o['id']?></strong><strong><?=money((int)$o['total'])?></strong></div><?php foreach($o['lines'] as $line): ?><p class="muted"><?=h($line['name'])?> × <?=$line['quantity']?></p><?php endforeach; ?></div><?php endforeach; ?>
</section></aside></div>
<footer>Local demonstration · No medicines, patient details, payment service or customer records · SQLite orders persist; access is scoped to the current session.</footer>
</main></body></html>
