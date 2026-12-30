# Install — zenX Sample Orders v1.0.0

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

## Uninstall

Plugin Manager > Uninstall removes the settings, configuration group and
admin page. The sample order tables are kept on purpose (customer
request history). To purge them too:

    DROP TABLE zenx_sample_order_items;
    DROP TABLE zenx_sample_orders;

(Use your store's table prefix if you have one.)
