# zenX Sample Orders v1.1.3

Let customers order a sample from a product page, and work the requests
from one admin queue. Built for flooring and other sample-driven stores,
but nothing in it is flooring-specific.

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

## How it works

- Eligible product pages show an **Order a Sample** button above Add to
  Cart, with "Free sample" or the per-sample price under it.
- The button opens a sample order form: quantity (with a maximum you
  set), ship or pickup, name/email/phone, shipping address, and notes.
  Logged-in customers are prefilled from their account and default
  address. Spam controls: security token, honeypots, and a limit of
  5 sample orders per hour per IP/email.
- Each request lands in **Customers > zenX Sample Orders** with a
  reference like SO-0001. Staff move it through New → Ordered from
  Supplier → Shipped / Ready for Pickup → Completed (or Cancelled),
  with admin notes on each order. Status tiles and search (name, email,
  product, model, reference) sit at the top of the list.

## Settings (Customers > zenX Sample Orders > Settings)

- Enable/disable, button text, form intro text.
- Sample price each (0 = free). Priced samples show the charge on the
  form and in admin; the store contacts the customer about payment —
  this module does not take payment or create a checkout order.
- Maximum samples per order.
- Eligible category IDs and/or manufacturer IDs (comma-separated).
  Blank = every product. Category IDs include subcategories. If both
  lists are filled, a product must match both — for example, your
  flooring categories plus only the manufacturers that offer samples.
- Allow pickup on/off.
- Optional email notifications to the store and/or a customer
  confirmation. Both default **off**, so nothing is emailed until you
  turn them on.

Works with any template: the button is injected above the Add to Cart
form, and the sample form uses standard Bootstrap utility classes.

Requires Zen Cart 2.0.0–2.2.3. GPL-2.0.

## v1.1.2 (2026-12-30)

Hardcoded-audit settings: status labels, hourly request limit, admin list limit, email accent colour, thank-you and submit wording; defaults beside fields, saved values unchanged.

## v1.1.1 (2026-12-30)

Branded sample-order notification emails (store + customer): store header, navy product table with quantity and sample charge; plain-text part unchanged. Notifications require SEND_EMAILS=true. No settings or data changes.
