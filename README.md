# Pharmacy Order Desk Demo

Two customers can put the same stock in their baskets. This local PHP and SQLite demo shows how checkout rechecks shared stock, commits a valid order and rejects one the store can no longer fulfill. It gives a reviewer a way to inspect inventory consistency and order history across independent sessions.

## A checkout succeeds. The next one is rejected.

Two independent browser sessions fill their baskets against **12 Travel organizers** before either checks out.

| Checkout | Result | Stock and history |
| --- | --- | --- |
| Session A · 10 units | Order #1 confirmed | 2 left; A sees one order |
| Session B · 3 units | Rejected after stock changed | 2 left; B has no orders |

[Confirmed checkout](docs/evidence/checkout-confirmed.webp) · [Rejected checkout on mobile](docs/evidence/checkout-rejected.webp) · [Case study and earlier capture](https://github.com/mahdi-gholampour/mahdi-gholampour/blob/49a5eab1eeb2d3812a5f9d68daf0a0ebad1829e4/portfolio/pharmacy-ecommerce.md)

![Side-by-side browser detail from the fictional order desk showing Order 1 confirmed and a second session rejected because only two units remain](docs/evidence/checkout-comparison.webp)

The two views come from one local run at public commit `5021ce0`. The two checkouts were submitted in sequence after both baskets were filled. The separate parallel HTTP check below exercises simultaneous requests.

## How checkout protects stock

The [SQLite repository](src/order_repository.php) opens a write transaction, rechecks quantities against shared inventory, saves the order header and priced lines, and decrements stock within the same transaction. A failed checkout rolls back. The [web entry point](demo-db/index.php) shows order history for the current session.

- [Shared-order tests](tests/test_shared_orders.php) exercise stock and order consistency, including rollback.
- [Parallel HTTP check](tools/verify_concurrent_checkout.py) starts PHP CLI workers and submits competing requests from separate sessions. It checks the persisted order, its line, remaining stock, the two session views and that replaying the winning checkout creates no duplicate.
- The [browser check](tools/browser_shared.py) verifies the sequential scenario shown above at desktop and mobile widths. [Baseline CI](https://github.com/mahdi-gholampour/Pharmacy-Order-Desk-Demo/actions/runs/47510155788) exercised these paths.

## Run locally

Requires PHP 8.0+, PDO SQLite, and the standard PHP session and ctype extensions. PHP must have a writable session directory.

```bash
php -S 127.0.0.1:8080 -t demo-db
```

Open the loopback address in two independent browser sessions. Add ten units of Travel organizer in one and three in the other before checkout. Confirm the ten-unit order first. The second session sees two units available and its existing three-unit basket is rejected. Each session sees its own orders.

## Verification

```bash
php tests/test_shared_orders.php
python3 tools/verify_concurrent_checkout.py  # Linux or macOS with PHP CLI workers
python -m pip install playwright==1.65.3 greenlet==3.5.6
python -m playwright install chromium
python tools/browser_shared.py outputs/browser
```

The source repository recorded 14 shared-order checks and a two-session Chromium run for the fictional extension at source commit `6d1392341fb0bb7990b770f1096fffed40bb9fca`. PHP, SQLite and Chromium are obtained separately.

## Additional recovered source

The separate session-backed PHP storefront is in [demo/](demo/). Start it on another port with `php -S 127.0.0.1:8081 -t demo`. Its business rules and authentication/CSRF helpers have separate executable tests: `php tests/test_storefront.php`, `php src/test_security.php`, and `python3 tests/test_http.py`. The [schema-only MySQL reference](database/legacy_schema.sql) records the historical table structure and contains no row data. See the [source publication record](SOURCE-PUBLICATION.md) for what is retained and which original components remain private.

## Project history and contribution

Mohammad Mahdi Gholampour's documented background includes website administration and online-order operations. The **shared-stock SQLite order desk** is a later AI-assisted portfolio extension using a fictional catalog. The separate **session-backed PHP storefront** has its own verification path, and the historical **MySQL** material here is schema-only. The checkout captures and supplemental verification are review evidence from Work/Codex. Original pharmacy records, storefront templates, customer data and payments are outside this source edition. No new open-source license is granted. See the [source publication record](SOURCE-PUBLICATION.md).
