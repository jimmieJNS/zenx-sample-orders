<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */

/**
 * zenX Sample Orders.
 *
 * Adds an "Order a Sample" button to eligible product pages and stores
 * sample requests for staff to work from Customers > zenX Sample Orders.
 * Eligibility: blank category/manufacturer lists mean every product; when
 * a list is filled the product must match it (both lists filled = both).
 */
class ZenxSampleOrdersManager
{
    public const STATUSES = ['new', 'ordered', 'shipped', 'ready', 'completed', 'cancelled'];

    /** Status key => label, from settings; keys are fixed, labels editable. */
    public static function statusLabels(): array
    {
        $labels = ['new' => 'New', 'ordered' => 'Ordered from Supplier', 'shipped' => 'Shipped',
            'ready' => 'Ready for Pickup', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
        foreach (explode(',', self::setting('ZENX_SAMPLE_STATUS_LABELS', '')) as $pair) {
            $parts = explode('|', $pair, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]); $label = trim($parts[1]);
                if (isset($labels[$key]) && $label !== '') $labels[$key] = $label;
            }
        }
        return $labels;
    }

    /** Validated email accent colour. */
    public static function emailAccent(): string
    {
        $color = trim(self::setting('ZENX_SAMPLE_EMAIL_ACCENT_COLOR', '#173f63'));
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '#173f63';
    }

    public static function setting(string $key, string $default = ''): string
    {
        return defined($key) ? (string)constant($key) : $default;
    }

    public static function enabled(): bool
    {
        return self::setting('ZENX_SAMPLE_ENABLED', '1') === '1';
    }

    public static function samplePrice(): float
    {
        return max(0.0, (float)self::setting('ZENX_SAMPLE_PRICE', '0'));
    }

    public static function maxQty(): int
    {
        return max(1, min(50, (int)self::setting('ZENX_SAMPLE_MAX_QTY', '5')));
    }

    public static function idList(string $key): array
    {
        $raw = self::setting($key, '');
        $ids = [];
        foreach (preg_split('/[^0-9]+/', $raw) ?: [] as $part) {
            $id = (int)$part;
            if ($id > 0) $ids[$id] = $id;
        }
        return array_values($ids);
    }

    private static function ancestors(int $catId): array
    {
        global $db;
        $ids = []; $cur = $catId; $guard = 0;
        while ($cur > 0 && $guard++ < 12) {
            $ids[] = $cur;
            $r = $db->Execute("SELECT parent_id FROM " . TABLE_CATEGORIES
                . " WHERE categories_id = " . (int)$cur . " LIMIT 1");
            if ($r->EOF) break;
            $cur = (int)$r->fields['parent_id'];
        }
        return $ids;
    }

    public static function product(int $pid): ?array
    {
        global $db;
        if ($pid <= 0) return null;
        $r = $db->Execute("SELECT p.products_id, p.products_model, p.products_image,"
            . " p.master_categories_id, p.manufacturers_id, pd.products_name,"
            . " m.manufacturers_name"
            . " FROM " . TABLE_PRODUCTS . " p"
            . " JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd"
            . " ON pd.products_id = p.products_id AND pd.language_id = " . (int)($_SESSION['languages_id'] ?? 1)
            . " LEFT JOIN " . TABLE_MANUFACTURERS . " m ON m.manufacturers_id = p.manufacturers_id"
            . " WHERE p.products_id = " . (int)$pid . " AND p.products_status = 1 LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }

    public static function eligible(array $product): bool
    {
        if (!self::enabled()) return false;
        $cats = self::idList('ZENX_SAMPLE_CATEGORY_IDS');
        if ($cats !== []) {
            $ancestors = self::ancestors((int)($product['master_categories_id'] ?? 0));
            if (array_intersect($cats, $ancestors) === []) return false;
        }
        $manufacturers = self::idList('ZENX_SAMPLE_MANUFACTURER_IDS');
        if ($manufacturers !== []
            && !in_array((int)($product['manufacturers_id'] ?? 0), $manufacturers, true)) {
            return false;
        }
        return true;
    }

    public static function rateLimitExceeded(string $ip, string $email): bool
    {
        global $db;
        $limit = (int)self::setting('ZENX_SAMPLE_RATE_LIMIT_PER_HOUR', '5');
        if ($limit <= 0) return false;
        $since = date('Y-m-d H:i:s', time() - 3600);
        $r = $db->Execute("SELECT COUNT(*) AS c FROM " . TABLE_ZENX_SAMPLE_ORDERS
            . " WHERE date_added >= '" . $db->prepare_input($since) . "'"
            . " AND (ip_address = '" . $db->prepare_input($ip) . "'"
            . " OR customer_email = '" . $db->prepare_input($email) . "')");
        return !$r->EOF && (int)$r->fields['c'] >= $limit;
    }

    public static function insert(array $data, array $product): int
    {
        global $db;
        $qty = max(1, min(self::maxQty(), (int)$data['qty']));
        $price = self::samplePrice();
        zen_db_perform(TABLE_ZENX_SAMPLE_ORDERS, [
            'customers_id' => (int)($data['customers_id'] ?? 0),
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'customer_phone' => $data['customer_phone'],
            'address1' => $data['address1'],
            'city' => $data['city'],
            'state' => $data['state'],
            'postcode' => $data['postcode'],
            'country' => $data['country'],
            'fulfillment' => $data['fulfillment'],
            'status' => 'new',
            'sample_price' => $price,
            'qty' => $qty,
            'total' => $price * $qty,
            'notes' => $data['notes'],
            'admin_notes' => '',
            'ip_address' => $data['ip_address'],
            'user_agent' => substr((string)$data['user_agent'], 0, 255),
            'date_added' => 'now()',
            'date_modified' => 'now()',
        ]);
        $id = (int)$db->insert_ID();
        if ($id <= 0) return 0;
        zen_db_perform(TABLE_ZENX_SAMPLE_ORDER_ITEMS, [
            'sample_order_id' => $id,
            'products_id' => (int)$product['products_id'],
            'products_name' => (string)$product['products_name'],
            'products_model' => (string)($product['products_model'] ?? ''),
            'manufacturers_id' => (int)($product['manufacturers_id'] ?? 0),
            'manufacturers_name' => (string)($product['manufacturers_name'] ?? ''),
            'qty' => $qty,
            'price' => $price,
        ]);
        return $id;
    }

    public static function reference(int $id): string
    {
        return 'SO-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
    }

    /** Optional mail; both toggles default off so nothing sends until turned on. */
    public static function sendNotifications(int $id, array $data, array $product): void
    {
        if (!function_exists('zen_mail')) return;
        if (!defined('SEND_EMAILS') || SEND_EMAILS !== 'true') return;
        $qty = max(1, min(self::maxQty(), (int)$data['qty']));
        $price = self::samplePrice();
        $lines = [
            'Sample order ' . self::reference($id),
            'Product: ' . $product['products_name']
                . (!empty($product['products_model']) ? ' (' . $product['products_model'] . ')' : ''),
            'Quantity: ' . $qty,
            $price > 0 ? 'Sample charge: ' . number_format($price * $qty, 2) : 'Sample charge: Free',
            'Fulfillment: ' . ($data['fulfillment'] === 'pickup' ? 'Pickup' : 'Ship'),
            'Name: ' . $data['customer_name'],
            'Email: ' . $data['customer_email'],
            'Phone: ' . $data['customer_phone'],
        ];
        if ($data['fulfillment'] !== 'pickup') {
            $lines[] = 'Address: ' . trim($data['address1'] . ', ' . $data['city'] . ', '
                . $data['state'] . ' ' . $data['postcode'] . ' ' . $data['country'], ', ');
        }
        if ($data['notes'] !== '') $lines[] = 'Notes: ' . $data['notes'];
        $body = implode("\n", $lines) . "\n";
        $items = [['name' => (string)$product['products_name'],
            'model' => (string)($product['products_model'] ?? ''),
            'qty' => (string)$qty,
            'amount' => $price > 0 ? number_format($price * $qty, 2) : 'Free']];
        $detailParas = array_slice($lines, 3);
        $storeHtml = ['EMAIL_MESSAGE_HTML' => self::brandedEmailHtml(
            'New sample order ' . self::reference($id),
            array_merge(['A new sample order was submitted on the website.'], $detailParas), $items)];
        $customerHtml = ['EMAIL_MESSAGE_HTML' => self::brandedEmailHtml(
            'Your sample order ' . self::reference($id),
            array_merge([self::emailThankYou()], $detailParas), $items)];
        $storeName = defined('STORE_NAME') ? STORE_NAME : 'Store';
        $from = defined('EMAIL_FROM') && EMAIL_FROM !== '' ? EMAIL_FROM
            : (defined('STORE_OWNER_EMAIL_ADDRESS') ? STORE_OWNER_EMAIL_ADDRESS : '');

        if (self::setting('ZENX_SAMPLE_NOTIFY_STORE', '0') === '1') {
            $to = self::setting('ZENX_SAMPLE_NOTIFY_EMAIL', '');
            if ($to === '' && defined('STORE_OWNER_EMAIL_ADDRESS')) $to = STORE_OWNER_EMAIL_ADDRESS;
            if ($to !== '' && $from !== '') {
                zen_mail($storeName, $to, 'New sample order ' . self::reference($id),
                    $body, $storeName, $from, $storeHtml, 'zenx_sample_order');
            }
        }
        if (self::setting('ZENX_SAMPLE_NOTIFY_CUSTOMER', '0') === '1' && $from !== '') {
            zen_mail($data['customer_name'], $data['customer_email'],
                'Your sample order ' . self::reference($id),
                self::emailThankYou() . "\n\n" . $body,
                $storeName, $from, $customerHtml, 'zenx_sample_order');
        }
    }

    /** Customer email thank-you: the shop success wording, or the
     *  long-standing email sentence when it is left at the default. */
    private static function emailThankYou(): string
    {
        $text = trim(self::setting('ZENX_SAMPLE_SUCCESS_TEXT', ''));
        if ($text === '' || $text === 'Thank you — we received your sample order.') {
            return 'Thank you. We received your sample order.';
        }
        return $text;
    }

    /* ------------------------------------------------- cart samples --- */

    public static function cartMode(): bool
    {
        return self::setting('ZENX_SAMPLE_MODE', 'request') === 'cart';
    }

    /**
     * Price, weight and size for one manufacturer's cart sample: its own
     * row, with blanks filled from the "everyone else" row (0).
     */
    public static function rate(int $manufacturersId): array
    {
        global $db;
        $rate = ['price' => null, 'weight' => 0.0, 'length' => 0.0, 'width' => 0.0, 'height' => 0.0];
        foreach (array_unique([$manufacturersId, 0]) as $id) {
            $r = $db->Execute("SELECT * FROM " . TABLE_ZENX_SAMPLE_RATES . " WHERE manufacturers_id = " . (int)$id);
            if ($r->EOF) continue;
            if ($rate['price'] === null && $r->fields['price'] !== null) $rate['price'] = (float)$r->fields['price'];
            if ($rate['weight'] <= 0) $rate['weight'] = (float)$r->fields['weight'];
            // A size is taken whole, never mixed from two rows.
            if ($rate['length'] <= 0 && (float)$r->fields['length'] > 0) {
                foreach (['length', 'width', 'height'] as $side) $rate[$side] = (float)$r->fields[$side];
            }
        }
        // Free only when somebody typed 0 here; an unset price is not "free".
        $rate['free'] = $rate['price'] !== null && $rate['price'] <= 0;
        $rate['price'] = $rate['price'] ?? self::samplePrice();
        return $rate;
    }

    /**
     * Cart checkout needs a weight to quote shipping, and cannot carry a
     * product's options, so those products keep the request form.
     */
    public static function canUseCart(array $product): bool
    {
        global $db;
        if (!self::cartMode()) return false;
        $rate = self::rate((int)($product['manufacturers_id'] ?? 0));
        // Unweighed and unpriced samples use the request form.
        if ($rate['weight'] <= 0 || ($rate['price'] <= 0 && !$rate['free'])) return false;
        $r = $db->Execute("SELECT products_attributes_id FROM " . TABLE_PRODUCTS_ATTRIBUTES
            . " WHERE products_id = " . (int)$product['products_id'] . " LIMIT 1");
        return $r->EOF;
    }

    public static function isSample(int $productsId): bool
    {
        global $db;
        if (!defined('ZENX_SAMPLE_MODE')) return false;
        $r = $db->Execute("SELECT sample_id FROM " . TABLE_ZENX_SAMPLE_PRODUCTS . " WHERE sample_id = " . (int)$productsId . " LIMIT 1");
        return !$r->EOF;
    }

    public static function sampleIdFor(int $productsId): int
    {
        global $db;
        $r = $db->Execute("SELECT sample_id FROM " . TABLE_ZENX_SAMPLE_PRODUCTS . " WHERE products_id = " . (int)$productsId);
        return $r->EOF ? 0 : (int)$r->fields['sample_id'];
    }

    private static function categoryId(): int
    {
        global $db;
        $name = trim(self::setting('ZENX_SAMPLE_CATEGORY_NAME', 'Samples')) ?: 'Samples';
        // The category our samples are already in, if there is one.
        $r = $db->Execute("SELECT p.master_categories_id AS id FROM " . TABLE_ZENX_SAMPLE_PRODUCTS . " z JOIN "
            . TABLE_PRODUCTS . " p ON p.products_id = z.sample_id JOIN " . TABLE_CATEGORIES
            . " c ON c.categories_id = p.master_categories_id LIMIT 1");
        if (!$r->EOF) return (int)$r->fields['id'];
        // Switched off, so it stays out of the store menu.
        $db->Execute("INSERT INTO " . TABLE_CATEGORIES . " (parent_id, sort_order, date_added, categories_status) VALUES (0, 9999, now(), 0)");
        $id = (int)$db->insert_ID();
        foreach ($db->Execute("SELECT languages_id FROM " . TABLE_LANGUAGES) as $language) {
            zen_db_perform(TABLE_CATEGORIES_DESCRIPTION, [
                'categories_id' => $id, 'language_id' => (int)$language['languages_id'],
                'categories_name' => $name, 'categories_description' => '',
            ]);
        }
        return $id;
    }

    /** Creates or refreshes the hidden sample product for a product. */
    public static function sampleProduct(int $productsId): int
    {
        global $db;
        $parent = $db->Execute("SELECT * FROM " . TABLE_PRODUCTS . " WHERE products_id = " . $productsId . " AND products_status = 1");
        if ($parent->EOF) return 0;
        $rate = self::rate((int)$parent->fields['manufacturers_id']);
        $data = [
            'products_type' => 1,
            'products_quantity' => 100000,
            'products_model' => substr($parent->fields['products_model'] . '-SAMPLE', 0, 32),
            'products_image' => (string)$parent->fields['products_image'],
            'products_price' => max(0, $rate['price']),
            'products_weight' => $rate['weight'],
            'products_status' => 1,
            'products_tax_class_id' => (int)$parent->fields['products_tax_class_id'],
            'manufacturers_id' => (int)$parent->fields['manufacturers_id'],
            'products_quantity_order_min' => 1,
            'products_quantity_order_units' => 1,
            'products_quantity_order_max' => 1,
            'products_quantity_mixed' => 0,
            'product_is_free' => 0,
            'product_is_call' => 0,
            'products_virtual' => 0,
        ];
        foreach (['length', 'width', 'height'] as $side) {
            if (array_key_exists('products_' . $side, $parent->fields)) $data['products_' . $side] = $rate[$side];
        }
        $existing = $db->Execute("SELECT z.sample_id FROM " . TABLE_ZENX_SAMPLE_PRODUCTS . " z JOIN " . TABLE_PRODUCTS
            . " p ON p.products_id = z.sample_id WHERE z.products_id = " . $productsId);
        if (!$existing->EOF) {
            $sampleId = (int)$existing->fields['sample_id'];
            zen_db_perform(TABLE_PRODUCTS, $data, 'update', 'products_id = ' . $sampleId);
        } else {
            $category = self::categoryId();
            // An old date keeps samples out of "New Products".
            $data += ['master_categories_id' => $category, 'products_date_added' => '2000-01-01 00:00:00'];
            zen_db_perform(TABLE_PRODUCTS, $data);
            $sampleId = (int)$db->insert_ID();
            $db->Execute("INSERT INTO " . TABLE_PRODUCTS_TO_CATEGORIES . " (products_id, categories_id) VALUES (" . $sampleId . ", " . $category . ")");
            $db->Execute("REPLACE INTO " . TABLE_ZENX_SAMPLE_PRODUCTS . " (products_id, sample_id) VALUES (" . $productsId . ", " . $sampleId . ")");
        }
        $prefix = self::setting('ZENX_SAMPLE_NAME_PREFIX', 'Sample: ');
        if ($prefix !== '' && substr($prefix, -1) !== ' ') $prefix .= ' ';
        $names = $db->Execute("SELECT language_id, products_name FROM " . TABLE_PRODUCTS_DESCRIPTION . " WHERE products_id = " . $productsId);
        foreach ($names as $row) {
            $where = " WHERE products_id = " . $sampleId . " AND language_id = " . (int)$row['language_id'];
            $db->Execute("DELETE FROM " . TABLE_PRODUCTS_DESCRIPTION . $where);
            zen_db_perform(TABLE_PRODUCTS_DESCRIPTION, [
                'products_id' => $sampleId, 'language_id' => (int)$row['language_id'],
                'products_name' => mb_substr($prefix . $row['products_name'], 0, 191),
                'products_description' => '',
                'products_url' => '',
            ]);
        }
        if (function_exists('zen_update_products_price_sorter')) zen_update_products_price_sorter($sampleId);
        return $sampleId;
    }

    /** Sample lines in the cart: cart id => quantity. */
    public static function cartSamples(): array
    {
        $lines = [];
        foreach ((array)($_SESSION['cart']->contents ?? []) as $uprid => $line) {
            if (self::isSample((int)$uprid)) $lines[$uprid] = (float)($line['qty'] ?? 0);
        }
        return $lines;
    }

    /** One of each sample, and no more than the maximum per order. */
    public static function enforceLimits(): bool
    {
        $changed = false;
        $count = 0;
        foreach (self::cartSamples() as $uprid => $qty) {
            if ($count >= self::maxQty()) {
                $_SESSION['cart']->remove($uprid);
                $changed = true;
                continue;
            }
            $count++;
            if ($qty > 1) {
                $_SESSION['cart']->update_quantity($uprid, 1);
                $changed = true;
            }
        }
        return $changed;
    }

    /** Puts checkout samples on the same work list as sample requests. */
    public static function queueOrder(int $ordersId): void
    {
        global $db;
        $lines = $db->Execute("SELECT op.products_id AS sample_id, op.final_price, op.products_quantity, z.products_id"
            . " FROM " . TABLE_ORDERS_PRODUCTS . " op JOIN " . TABLE_ZENX_SAMPLE_PRODUCTS . " z ON z.sample_id = op.products_id"
            . " WHERE op.orders_id = " . $ordersId);
        if ($lines->EOF) return;
        $order = $db->Execute("SELECT * FROM " . TABLE_ORDERS . " WHERE orders_id = " . $ordersId);
        if ($order->EOF) return;
        $o = $order->fields;
        foreach ($lines as $line) {
            $product = self::product((int)$line['products_id']);
            if ($product === null) continue;
            $price = (float)$line['final_price'];
            $qty = max(1, (int)$line['products_quantity']);
            zen_db_perform(TABLE_ZENX_SAMPLE_ORDERS, [
                'customers_id' => (int)$o['customers_id'],
                'customer_name' => $o['delivery_name'] !== '' ? $o['delivery_name'] : $o['customers_name'],
                'customer_email' => $o['customers_email_address'],
                'customer_phone' => (string)$o['customers_telephone'],
                'address1' => (string)$o['delivery_street_address'],
                'city' => (string)$o['delivery_city'],
                'state' => (string)$o['delivery_state'],
                'postcode' => (string)$o['delivery_postcode'],
                'country' => (string)$o['delivery_country'],
                'fulfillment' => 'ship',
                'status' => 'new',
                'sample_price' => $price,
                'qty' => $qty,
                'total' => $price * $qty,
                'notes' => 'Checked out on order #' . $ordersId . ' (' . $o['payment_method'] . ').',
                'admin_notes' => '',
                'ip_address' => (string)($o['ip_address'] ?? ''),
                'user_agent' => '',
                'date_added' => 'now()',
                'date_modified' => 'now()',
            ]);
            $id = (int)$db->insert_ID();
            zen_db_perform(TABLE_ZENX_SAMPLE_ORDER_ITEMS, [
                'sample_order_id' => $id,
                'products_id' => (int)$product['products_id'],
                'products_name' => (string)$product['products_name'],
                'products_model' => (string)($product['products_model'] ?? ''),
                'manufacturers_id' => (int)($product['manufacturers_id'] ?? 0),
                'manufacturers_name' => (string)($product['manufacturers_name'] ?? ''),
                'qty' => $qty,
                'price' => $price,
            ]);
        }
    }

    /** Footer script: build the sample button above Add to Cart. */
    public static function renderButton(): string
    {
        if (!self::enabled()) return '';
        $page = $GLOBALS['current_page_base'] ?? ($_GET['main_page'] ?? '');
        if ($page !== 'product_info') return '';
        $pid = (int)($_GET['products_id'] ?? 0);
        $product = self::product($pid);
        if ($product === null || self::isSample($pid) || !self::eligible($product)) return '';
        $cart = self::canUseCart($product);
        $price = $cart ? self::rate((int)($product['manufacturers_id'] ?? 0))['price'] : self::samplePrice();
        $label = self::setting('ZENX_SAMPLE_BUTTON_TEXT', 'Order a Sample') ?: 'Order a Sample';
        global $currencies;
        $sub = $price > 0
            ? $currencies->format($price) . ' per sample'
            : 'Free sample';
        $note = trim(self::setting('ZENX_SAMPLE_SHIPPING_NOTE', ''));
        if ($note !== '') $sub .= ' ' . $note;
        $url = zen_href_link(FILENAME_ZENX_SAMPLE_ORDER, 'products_id=' . $pid, 'SSL');
        if ($cart) {
            $url = zen_href_link(FILENAME_ZENX_SAMPLE_ORDER, 'products_id=' . $pid . '&action=cart', 'SSL');
        }
        $config = ['url' => $url, 'label' => $label, 'sub' => $sub,
            'token' => $cart ? (string)($_SESSION['securityToken'] ?? '') : ''];
        return '<script>(function(){var c='
            . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ';'
            . 'function add(){if(document.getElementById("zenxSampleOrderBtn"))return;'
            . 'var a=document.createElement(c.token?"button":"a");a.id="zenxSampleOrderBtn";'
            . 'if(c.token){a.type="submit";}else{a.href=c.url;}'
            . 'a.className="btn btn-outline-primary zenx-sample-order-btn";'
            . 'a.style.cssText="display:inline-flex;flex-direction:column;align-items:center;gap:0;margin:0.5rem 0.5rem 0.5rem 0;padding:0.45rem 1rem;line-height:1.25";'
            . 'var s=document.createElement("span");s.textContent=c.label;a.appendChild(s);'
            . 'var t=document.createElement("small");t.textContent=c.sub;t.style.opacity="0.8";a.appendChild(t);'
            . 'var qty=document.getElementById("zenxQty")||document.querySelector(\'input[name="cart_quantity"]\');'
            . 'var anchor=qty?(qty.closest("form")||qty.parentElement):document.querySelector("h1");'
            // Cart samples are posted, so the button gets its own small form.
            . 'var el=a;if(c.token){el=document.createElement("form");el.method="post";el.action=c.url;'
            . 'var h=document.createElement("input");h.type="hidden";h.name="securityToken";h.value=c.token;el.appendChild(h);el.appendChild(a);}'
            . 'if(anchor&&anchor.parentElement){anchor.parentElement.insertBefore(el,anchor);}else{document.body.appendChild(el);}}'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",add);}else{add();}})();</script>' . "\n";
    }

    /* ---- Branded customer email/form header (shared zenX design) ----
     * Light background, store name/address/phone at left, logo or navy
     * title banner at right, accent-colour headings and product table.
     * Store-neutral: every value comes from store constants/settings.
     * The store email template shell already carries the identity/logo
     * header above zen_mail() messages, so those fragments start at the
     * navy title (no duplicate header); direct mail and print slips
     * pass $withLogo = true for the full header. */
    public static function brandedStoreInfo(): array
    {
        $name = defined('STORE_NAME') && trim((string)STORE_NAME) !== ''
            ? trim((string)STORE_NAME) : 'Store';
        $phone = '';
        foreach (['STORE_PHONE', 'STORE_TELEPHONE_CUSTSERVICE', 'STORE_TELEPHONE_CUST_SERVICE'] as $const) {
            if (defined($const) && trim((string)constant($const)) !== '') {
                $phone = trim((string)constant($const));
                break;
            }
        }
        $address = [];
        if (defined('STORE_NAME_ADDRESS')) {
            $raw = str_replace(['<br>', '<br/>', '<br />'], "\n", (string)STORE_NAME_ADDRESS);
            foreach (preg_split('/\R/', strip_tags($raw)) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') continue;
                // Drop the store-name line and any phone-only line; both
                // are shown separately in the header.
                if ($address === [] && !preg_match('/\d/', $line)) continue;
                if ($phone !== '' && preg_replace('/\D+/', '', $line) === preg_replace('/\D+/', '', $phone)) continue;
                if (preg_match('/^[\d\s()+\-.]+$/', $line) && strlen(preg_replace('/\D+/', '', $line)) >= 7) {
                    if ($phone === '') $phone = $line;
                    continue;
                }
                $address[] = $line;
            }
        }
        return ['name' => $name, 'address' => $address, 'phone' => $phone];
    }

    public static function brandedLogoUrl(): string
    {
        $base = '';
        foreach (['HTTPS_CATALOG_SERVER', 'HTTP_CATALOG_SERVER', 'HTTPS_SERVER', 'HTTP_SERVER'] as $const) {
            if (defined($const) && trim((string)constant($const)) !== '') {
                $base = rtrim(trim((string)constant($const)), '/');
                break;
            }
        }
        if ($base === '') return '';
        $catalog = defined('DIR_WS_CATALOG') ? (string)DIR_WS_CATALOG : '/';
        $file = defined('EMAIL_LOGO_FILENAME') && trim((string)EMAIL_LOGO_FILENAME) !== ''
            ? trim((string)EMAIL_LOGO_FILENAME) : 'header.jpg';
        $prefix = trim($catalog, '/');
        return $base . '/' . ($prefix !== '' ? $prefix . '/' : '') . 'email/' . $file;
    }

    public static function brandedHeaderHtml(string $title, bool $withLogo = false): string
    {
        $info = self::brandedStoreInfo();
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $accent = self::emailAccent();
        $left = '<div style="font-size:20px;font-weight:bold;color:' . $accent . ';line-height:1.2">'
            . $e($info['name']) . '</div>';
        foreach ($info['address'] as $line) {
            $left .= '<div style="font-size:12px;color:#555555;line-height:1.45">' . $e($line) . '</div>';
        }
        if ($info['phone'] !== '') {
            $left .= '<div style="font-size:12px;color:#555555;line-height:1.45">' . $e($info['phone']) . '</div>';
        }
        $logo = $withLogo ? self::brandedLogoUrl() : '';
        if ($logo !== '') {
            $right = '<img src="' . $e($logo) . '" alt="' . $e($info['name'])
                . '" style="max-width:220px;max-height:64px;border:0">';
        } else {
            $right = '<div style="display:inline-block;background:' . $accent . ';color:#ffffff;'
                . 'font-size:13px;font-weight:bold;letter-spacing:1px;padding:8px 14px;border-radius:4px">'
                . $e(strtoupper($title)) . '</div>';
        }
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
            . 'style="border-collapse:collapse;background:#ffffff"><tr>'
            . '<td align="left" valign="top" style="font-family:Arial,Helvetica,sans-serif;padding:0 12px 10px 0">'
            . $left . '</td>'
            . '<td align="right" valign="top" style="font-family:Arial,Helvetica,sans-serif;padding:0 0 10px 0">'
            . $right . '</td></tr></table>'
            . '<div style="border-top:3px solid ' . $accent . ';margin:0 0 16px 0"></div>';
    }

    /**
     * Branded HTML body. $paragraphs: plain-text paragraphs (URLs are
     * linkified). $items: rows with name/model/qty/amount keys (model and
     * amount columns appear only when a row carries them). $links:
     * label => URL navy buttons.
     */
    public static function brandedEmailHtml(string $title, array $paragraphs, array $items = [], array $links = [], bool $withLogo = false): string
    {
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $accent = self::emailAccent();
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222222;'
            . 'background:#ffffff;max-width:680px;margin:0 auto;padding:8px 4px">'
            . ($withLogo ? self::brandedHeaderHtml($title, true) : '')
            . '<h2 style="font-size:18px;color:' . $accent . ';margin:0 0 12px 0">' . $e($title) . '</h2>';
        foreach ($paragraphs as $para) {
            $para = trim((string)$para);
            if ($para === '') continue;
            $safe = nl2br($e($para));
            $safe = preg_replace_callback('#https?://[^\s<]+#', static function ($m) use ($accent) {
                $url = rtrim($m[0], '.,)');
                return '<a href="' . $url . '" style="color:' . $accent . '">' . $url . '</a>'
                    . substr($m[0], strlen($url));
            }, $safe);
            $html .= '<p style="font-size:14px;line-height:1.55;margin:0 0 12px 0">' . $safe . '</p>';
        }
        if ($items !== []) {
            $hasModel = false;
            $hasAmount = false;
            foreach ($items as $it) {
                if (trim((string)($it['model'] ?? '')) !== '') $hasModel = true;
                if (trim((string)($it['amount'] ?? '')) !== '') $hasAmount = true;
            }
            $th = 'background:' . $accent . ';color:#ffffff;font-size:12px;text-align:left;padding:8px 10px';
            $html .= '<table width="100%" cellpadding="0" cellspacing="0" '
                . 'style="border-collapse:collapse;border:1px solid #d7e0ea;margin:4px 0 16px 0"><tr>'
                . '<th style="' . $th . '">Item</th>'
                . ($hasModel ? '<th style="' . $th . '">Model</th>' : '')
                . '<th style="' . $th . ';text-align:right">Qty</th>'
                . ($hasAmount ? '<th style="' . $th . ';text-align:right">Amount</th>' : '')
                . '</tr>';
            $i = 0;
            foreach ($items as $it) {
                $bg = ($i++ % 2 === 1) ? 'background:#f2f6fa;' : '';
                $td = $bg . 'font-size:13px;padding:8px 10px;border-top:1px solid #d7e0ea;vertical-align:top';
                $html .= '<tr><td style="' . $td . '">' . $e($it['name'] ?? '') . '</td>'
                    . ($hasModel ? '<td style="' . $td . '">' . $e($it['model'] ?? '') . '</td>' : '')
                    . '<td style="' . $td . ';text-align:right">' . $e($it['qty'] ?? '') . '</td>'
                    . ($hasAmount ? '<td style="' . $td . ';text-align:right">' . $e($it['amount'] ?? '') . '</td>' : '')
                    . '</tr>';
            }
            $html .= '</table>';
        }
        foreach ($links as $label => $url) {
            if (trim((string)$url) === '') continue;
            $html .= '<p style="margin:0 0 12px 0"><a href="' . $e($url) . '" '
                . 'style="display:inline-block;background:' . $accent . ';color:#ffffff;text-decoration:none;'
                . 'font-size:14px;font-weight:bold;padding:10px 18px;border-radius:4px">'
                . $e($label) . '</a></p>';
        }
        $info = self::brandedStoreInfo();
        $html .= '<div style="border-top:1px solid #d7e0ea;margin-top:18px;padding-top:10px;'
            . 'font-size:12px;color:#666666">Thank you,<br>' . $e($info['name'])
            . ($info['phone'] !== '' ? ' &middot; ' . $e($info['phone']) : '')
            . '</div></div>';
        return $html;
    }

}
