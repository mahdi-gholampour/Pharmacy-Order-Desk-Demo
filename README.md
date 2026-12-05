# Pharmacy Order Desk Demo

This standalone edition of the fictional SQLite order desk uses a shared inventory transaction to reject overselling and roll back failed orders. The catalog is fictional. It uses no real pharmacy records, payments, original database exports or storefront templates.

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

The implementation and tests originate in the fictional portfolio extension at source commit `6d1392341fb0bb7990b770f1096fffed40bb9fca`. The source repository CI recorded 14 shared-order checks and a real two-session Chromium run on that commit. PHP, SQLite and Chromium are obtained separately. This package is intended for local evaluation.

The browser check demonstrates two prefilled baskets with sequential checkouts. The independent HTTP check starts PHP with multiple workers and submits both checkouts in parallel. It checks consistency across the order, order line, inventory, and each session’s view, then replays the winning request to check that it cannot create a duplicate.

[Case study and browser evidence](https://github.com/mahdi-gholampour/mahdi-gholampour/blob/main/portfolio/pharmacy-ecommerce.md)

The original system used MySQL and included historical application modules outside this edition. This standalone edition has no account administration, patient data or payment processing. It starts with a clean history. No open-source license is granted for the project source.


## Additional recovered source

The separate session-backed PHP storefront is in [demo/](demo/). Start it on another port with `php -S 127.0.0.1:8081 -t demo`. Its business rules and authentication/CSRF helpers have separate executable tests: `php tests/test_storefront.php`, `php src/test_security.php`, and `python3 tests/test_http.py`. The [schema-only MySQL reference](database/legacy_schema.sql) records the historical table structure and contains no row data. See the [source publication record](SOURCE-PUBLICATION.md) for what is retained and which original components remain private.
