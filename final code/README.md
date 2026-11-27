# Warehouse Management Portal

## Login database

The portal authenticates against `inventory_system.users`, which must provide
`user_id`, `username`, `first_name`, `last_name`, `password`, and `status` columns.
Only accounts with `status = 1` can log in, and protected requests re-check that status.
Passwords use the existing MD5 format.

To copy existing accounts from `user_info.user` during the transition, run
`database/migrate_user_info_accounts.sql` once. Afterward, manage accounts and statuses
in `inventory_system.users`; the portal no longer reads login data from `user_info`.
The connection in `php/core/connection.php` uses the local XAMPP defaults
(`localhost`, database `inventory_system`, MySQL user `root`, no password).

## Mobile API

The existing portal endpoints also accept JSON requests for Android clients; they
share the portal's PHP session, so the app must retain the `PHPSESSID` cookie returned
by login. Send `Accept: application/json` with a JSON `username` and `password` to
`php/ac/login.php`. Use `php/data/get_products.php` (including `sort=low_stock` or
`sort=newest`) and `php/data/get_categories.php` to read inventory.

Authenticated clients can create or replace product details through
`php/ac/save_product.php` using POST or PUT JSON, delete through
`php/ac/delete_product.php` using DELETE JSON, and adjust stock by a signed
`quantity_change` through `php/ac/adjust_stock.php` using PUT or PATCH JSON.
Product images can be uploaded with multipart POST to `save_product.php`.
Category create/update/delete use `save_category.php` and `delete_category.php`.
Send `X-Client-Platform: MOBILE` on product save/delete requests so audit rows are
marked as mobile. Logout accepts POST with `Accept: application/json`.

## Inventory database

The portal stores login users, categories, products, and stock logs in the same
`inventory_system` database. `php/core/connections.php` is used for inventory writes;
`php/core/inventory_connection.php` provides a separate PDO connection for reports.
The database's `products.unit_price` column is `DECIMAL(10,2)`.

The portal does not apply schema changes automatically. The account migration from
`user_info.user` is a one-time data copy; manage login accounts in
`inventory_system.users` afterward.

The Audit Logs page loads product and stock events from `inventory_system.stock_logs`
through `php/data/get_audit_logs.php`. That table does not record sign-ins or category
changes, so those events are not shown.
To record product inserts, updates, and deletes made directly in SQL, apply
`database/audit_direct_product_changes.sql` once. Those entries are attributed to
`Database`; portal writes continue to use their signed-in user and platform.