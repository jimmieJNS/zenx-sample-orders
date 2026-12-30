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
        $since = date('Y-m-d H:i:s', time() - 3600);
        $r = $db->Execute("SELECT COUNT(*) AS c FROM " . TABLE_ZENX_SAMPLE_ORDERS
            . " WHERE date_added >= '" . $db->prepare_input($since) . "'"
            . " AND (ip_address = '" . $db->prepare_input($ip) . "'"
            . " OR customer_email = '" . $db->prepare_input($email) . "')");
        return !$r->EOF && (int)$r->fields['c'] >= 5;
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
        if (defined('SEND_EMAILS') && SEND_EMAILS !== 'true') return;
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
        $storeName = defined('STORE_NAME') ? STORE_NAME : 'Store';
        $from = defined('EMAIL_FROM') && EMAIL_FROM !== '' ? EMAIL_FROM
            : (defined('STORE_OWNER_EMAIL_ADDRESS') ? STORE_OWNER_EMAIL_ADDRESS : '');

        if (self::setting('ZENX_SAMPLE_NOTIFY_STORE', '0') === '1') {
            $to = self::setting('ZENX_SAMPLE_NOTIFY_EMAIL', '');
            if ($to === '' && defined('STORE_OWNER_EMAIL_ADDRESS')) $to = STORE_OWNER_EMAIL_ADDRESS;
            if ($to !== '' && $from !== '') {
                zen_mail($storeName, $to, 'New sample order ' . self::reference($id),
                    $body, $storeName, $from, [], 'zenx_sample_order');
            }
        }
        if (self::setting('ZENX_SAMPLE_NOTIFY_CUSTOMER', '0') === '1' && $from !== '') {
            zen_mail($data['customer_name'], $data['customer_email'],
                'Your sample order ' . self::reference($id),
                "Thank you. We received your sample order.\n\n" . $body,
                $storeName, $from, [], 'zenx_sample_order');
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
        if ($product === null || !self::eligible($product)) return '';
        $price = self::samplePrice();
        $label = self::setting('ZENX_SAMPLE_BUTTON_TEXT', 'Order a Sample') ?: 'Order a Sample';
        $sub = $price > 0
            ? '$' . number_format($price, 2) . ' per sample'
            : 'Free sample';
        $url = zen_href_link(FILENAME_ZENX_SAMPLE_ORDER, 'products_id=' . $pid, 'SSL');
        $config = ['url' => $url, 'label' => $label, 'sub' => $sub];
        return '<script>(function(){var c='
            . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ';'
            . 'function add(){if(document.getElementById("zenxSampleOrderBtn"))return;'
            . 'var a=document.createElement("a");a.id="zenxSampleOrderBtn";a.href=c.url;'
            . 'a.className="btn btn-outline-primary zenx-sample-order-btn";'
            . 'a.style.cssText="display:inline-flex;flex-direction:column;align-items:center;gap:0;margin:0.5rem 0.5rem 0.5rem 0;padding:0.45rem 1rem;line-height:1.25";'
            . 'var s=document.createElement("span");s.textContent=c.label;a.appendChild(s);'
            . 'var t=document.createElement("small");t.textContent=c.sub;t.style.opacity="0.8";a.appendChild(t);'
            . 'var qty=document.getElementById("zenxQty")||document.querySelector(\'input[name="cart_quantity"]\');'
            . 'var anchor=qty?(qty.closest("form")||qty.parentElement):document.querySelector("h1");'
            . 'if(anchor&&anchor.parentElement){anchor.parentElement.insertBefore(a,anchor);}else{document.body.appendChild(a);}}'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",add);}else{add();}})();</script>' . "\n";
    }
}
