# Install — zenX Sample Orders v1.1.3

1. Copy the `ZenxSampleOrders` folder into `zc_plugins/` (encapsulated —
   do not copy its catalog/admin trees into the webroot).
2. Admin > Modules > Plugin Manager > zenX Sample Orders > Install.
   The installer creates the `zenx_sample_orders` and
   `zenx_sample_order_items` tables, seeds settings, and registers
   Customers > zenX Sample Orders.
3. Customers > zenX Sample Orders > Settings: set the sample price
   (0 = free), maximum samples per order, and which categories and/or
   manufacturers offer samples. Leave both ID lists blank to offer
   samples on every product.
4. Open an eligible product page and check the Order a Sample button,
   then submit a test sample order and confirm it appears in
   Customers > zenX Sample Orders as New.
5. Optional: turn on the store/customer email notifications in
   Settings. They are off by default.

## v1.1.3 (2026-12-30)

Admin list pagination: the working list opens on **Open** requests
(New / Ordered / Shipped / Ready), most recent first. **Closed / Archived**
(Completed / Cancelled), each status and **All** are counted tiles.
Search plus a received-date range, and a per-page setting (default 25;
10/25/50/100 in the filter) replaces the old most-recent cap — every
request is reachable by paging, nothing is deleted.

## v1.1.0

- New setting **How samples are ordered**: the request form (default, as
  before) or add to cart, so checkout quotes and charges shipping.
- New **Cart samples** tab: price (0 = free), weight and size per
  manufacturer. Shipping is charged at checkout.
- New setting for words after the button price, such as "plus shipping".
- Checkout samples also appear on the sample order list.
- Upgrade: copy the `v1.1.3` folder beside the installed version folder, then click Upgrade in
  Plugin Manager. Settings and past sample orders are kept.

## Uninstall

Plugin Manager > Uninstall removes the settings, configuration group and
admin page. The sample order tables are kept on purpose (customer
request history). To purge them too:

    DROP TABLE zenx_sample_order_items;
    DROP TABLE zenx_sample_orders;

(Use your store's table prefix if you have one.)

## v1.1.2 (2026-12-30)

Hardcoded-audit settings conversion; defaults beside fields.

## v1.1.1 (2026-12-30)

Branded sample-order notification emails (store + customer): store header, navy product table with quantity and sample charge; plain-text part unchanged. Notifications require SEND_EMAILS=true. No settings or data changes.
