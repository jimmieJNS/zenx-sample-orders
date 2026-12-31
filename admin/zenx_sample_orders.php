<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
require('includes/application_top.php');

$statuses = [
    'new' => 'New', 'ordered' => 'Ordered from Supplier', 'shipped' => 'Shipped',
    'ready' => 'Ready for Pickup', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
];
if (defined('ZENX_SAMPLE_STATUS_LABELS')) {
    foreach (explode(',', (string)ZENX_SAMPLE_STATUS_LABELS) as $pair) {
        $parts = explode('|', $pair, 2);
        if (count($parts) === 2 && isset($statuses[trim($parts[0])]) && trim($parts[1]) !== '') {
            $statuses[trim($parts[0])] = trim($parts[1]);
        }
    }
}
$settingDefs = [
    'ZENX_SAMPLE_ENABLED' => ['Sample Orders Enabled', 'checkbox', 'Show the sample button and accept sample orders.', 'Yes'],
    'ZENX_SAMPLE_BUTTON_TEXT' => ['Button Text', 'text', 'Text on the product-page button.', 'Order a Sample'],
    'ZENX_SAMPLE_PRICE' => ['Sample Price Each (0 = free)', 'number', 'Charged per sample. The store contacts the customer about payment; this module does not take payment.', '0'],
    'ZENX_SAMPLE_MAX_QTY' => ['Maximum Samples Per Order', 'number', '1 to 50.', '5'],
    'ZENX_SAMPLE_CATEGORY_IDS' => ['Eligible Category IDs', 'text', 'Blank = all products. Comma-separated category IDs; subcategories are included.', '(blank — all products)'],
    'ZENX_SAMPLE_MANUFACTURER_IDS' => ['Eligible Manufacturer IDs', 'text', 'Blank = all manufacturers. Comma-separated manufacturer IDs. If both lists are filled, a product must match both.', '(blank — all manufacturers)'],
    'ZENX_SAMPLE_ALLOW_PICKUP' => ['Allow Pickup', 'checkbox', 'Let customers choose pickup instead of shipping.', 'Yes'],
    'ZENX_SAMPLE_INTRO' => ['Form Intro Text', 'text', 'Shown at the top of the sample order form.', 'Tell us where to send your sample and we will get it ordered for you.'],
    'ZENX_SAMPLE_NOTIFY_STORE' => ['Email Store on New Sample Order', 'checkbox', 'Off by default; nothing is emailed until this is on.', 'No'],
    'ZENX_SAMPLE_NOTIFY_EMAIL' => ['Store Notification Email', 'text', 'Blank = store owner email.', '(blank — store owner email)'],
    'ZENX_SAMPLE_NOTIFY_CUSTOMER' => ['Email Customer Confirmation', 'checkbox', 'Off by default; nothing is emailed until this is on.', 'No'],
];
$settingDefs += [
    'ZENX_SAMPLE_MODE' => ['How samples are ordered', 'mode', 'Request form: you get a request and no payment is taken. Add to cart: the sample goes through checkout, so shipping is quoted and paid. Set sample weights on the Cart samples tab first; a product without one keeps the request form.', 'Request form'],
    'ZENX_SAMPLE_SHIPPING_NOTE' => ['Words after the price on the button', 'text', 'For example "plus shipping". Blank = nothing.', '(blank)'],
    'ZENX_SAMPLE_NAME_PREFIX' => ['Cart samples: words before the product name', 'text', 'For example "Sample: ".', 'Sample: '],
    'ZENX_SAMPLE_CATEGORY_NAME' => ['Cart samples: name of the hidden category that holds them', 'text', 'Used when the category is first created.', 'Samples'],
    'ZENX_SAMPLE_STATUS_LABELS' => ['Status labels', 'text', 'key|Label pairs, comma separated. Keys (new, ordered, shipped, ready, completed, cancelled) stay the same; only the words change.', 'new|New,ordered|Ordered from Supplier,shipped|Shipped,ready|Ready for Pickup,completed|Completed,cancelled|Cancelled'],
    'ZENX_SAMPLE_RATE_LIMIT_PER_HOUR' => ['Requests allowed per hour per visitor/email', 'number', '0 = no limit.', '5'],
    'ZENX_SAMPLE_PER_PAGE' => ['Admin list: sample orders per page', 'number', '5 to 200. The list pages through every request; nothing is hidden by a cap.', '25'],
    'ZENX_SAMPLE_EMAIL_ACCENT_COLOR' => ['Email accent colour', 'text', 'Hex colour for email headings, table header and buttons.', '#173f63'],
    'ZENX_SAMPLE_SUCCESS_TEXT' => ['Thank-you wording after a request', 'text', 'Shown on the form after a sample request is received.', 'Thank you — we received your sample order.'],
    'ZENX_SAMPLE_SUBMIT_TEXT' => ['Form submit button wording', 'text', 'Text on the sample form submit button.', 'Order My Sample'],
];
$message = '';
$tab = in_array($_GET['tab'] ?? '', ['settings', 'cart'], true) ? $_GET['tab'] : 'orders';
$detailId = (int)($_GET['id'] ?? 0);

$setting = static function (string $key, string $default = '') use ($db): string {
    $r = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION
        . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
    return $r->EOF ? $default : (string)$r->fields['configuration_value'];
};
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$ref = static fn($id) => 'SO-' . str_pad((string)(int)$id, 4, '0', STR_PAD_LEFT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_rates'])) {
        $tab = 'cart';
        foreach ((array)($_POST['rate'] ?? []) as $makerId => $row) {
            $row = array_map(static fn($v) => trim((string)$v), (array)$row);
            $db->Execute("DELETE FROM " . TABLE_ZENX_SAMPLE_RATES . " WHERE manufacturers_id = " . (int)$makerId);
            if (implode('', $row) === '') continue;
            $data = ['manufacturers_id' => (int)$makerId,
                'price' => ($row['price'] ?? '') === '' ? 'null' : max(0, (float)$row['price'])];
            foreach (['weight', 'length', 'width', 'height'] as $field) $data[$field] = max(0, (float)($row[$field] ?? 0));
            zen_db_perform(TABLE_ZENX_SAMPLE_RATES, $data);
        }
        $message = 'Cart sample prices and sizes saved.';
    } elseif (isset($_POST['save_settings'])) {
        $tab = 'settings';
        foreach ($settingDefs as $key => [$title, $type, $help, $default]) {
            $value = $type === 'checkbox'
                ? (!empty($_POST[$key]) ? '1' : '0')
                : trim((string)($_POST[$key] ?? ''));
            if ($key === 'ZENX_SAMPLE_PRICE') $value = (string)max(0, (float)$value);
            if ($key === 'ZENX_SAMPLE_MAX_QTY') $value = (string)max(1, min(50, (int)$value));
            if ($key === 'ZENX_SAMPLE_BUTTON_TEXT' && $value === '') $value = 'Order a Sample';
            if ($key === 'ZENX_SAMPLE_MODE') $value = $value === 'cart' ? 'cart' : 'request';
            if ($key === 'ZENX_SAMPLE_RATE_LIMIT_PER_HOUR') $value = (string)max(0, min(1000, (int)$value));
            if ($key === 'ZENX_SAMPLE_PER_PAGE') $value = (string)max(5, min(200, (int)$value));
            if ($key === 'ZENX_SAMPLE_EMAIL_ACCENT_COLOR' && !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) $value = '#173f63';
            if ($key === 'ZENX_SAMPLE_SUBMIT_TEXT' && $value === '') $value = 'Order My Sample';
            if ($key === 'ZENX_SAMPLE_SUCCESS_TEXT' && $value === '') $value = 'Thank you — we received your sample order.';
            $db->Execute("UPDATE " . TABLE_CONFIGURATION
                . " SET configuration_value = '" . $db->prepare_input($value) . "'"
                . " WHERE configuration_key = '" . $db->prepare_input($key) . "'");
        }
        $message = 'Settings saved.';
    } elseif (isset($_POST['save_order'])) {
        $id = (int)($_POST['sample_order_id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'new');
        if ($id > 0 && isset($statuses[$status])) {
            $db->Execute("UPDATE " . TABLE_ZENX_SAMPLE_ORDERS
                . " SET status = '" . $db->prepare_input($status) . "'"
                . ", admin_notes = '" . $db->prepare_input(trim((string)($_POST['admin_notes'] ?? ''))) . "'"
                . ", date_modified = now() WHERE sample_order_id = " . $id);
            $detailId = $id;
            $message = 'Sample order ' . $ref($id) . ' saved.';
        }
    }
}

$counts = array_fill_keys(array_keys($statuses), 0);
$r = $db->Execute("SELECT status, COUNT(*) AS c FROM " . TABLE_ZENX_SAMPLE_ORDERS . " GROUP BY status");
while (!$r->EOF) {
    if (isset($counts[$r->fields['status']])) $counts[$r->fields['status']] = (int)$r->fields['c'];
    $r->MoveNext();
}

// Working list = open requests, most recent first. Closed (completed /
 // cancelled) requests live on their own tab; nothing is deleted or hidden
 // by a cap — every list pages through all matching requests.
$openStatuses = ['new', 'ordered', 'shipped', 'ready'];
$closedStatuses = ['completed', 'cancelled'];
$counts['open'] = array_sum(array_intersect_key($counts, array_flip($openStatuses)));
$counts['closed'] = array_sum(array_intersect_key($counts, array_flip($closedStatuses)));
$counts['all'] = $counts['open'] + $counts['closed'];

$filterStatus = (string)($_GET['status'] ?? 'open');
if (!isset($statuses[$filterStatus]) && !in_array($filterStatus, ['open', 'closed', 'all'], true)) {
    $filterStatus = 'open';
}
$search = trim((string)($_GET['search'] ?? ''));
$validDate = static fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)
    && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : '';
$fromDate = $validDate($_GET['from'] ?? '');
$toDate = $validDate($_GET['to'] ?? '');
$perPageSetting = max(5, min(200, (int)$setting('ZENX_SAMPLE_PER_PAGE', '25')));
$perPage = in_array((int)($_GET['per_page'] ?? 0), [10, 25, 50, 100], true)
    ? (int)$_GET['per_page'] : $perPageSetting;
$page = max(1, (int)($_GET['page'] ?? 1));
$listParams = ['tab' => 'orders', 'status' => $filterStatus];
if ($search !== '') $listParams['search'] = $search;
if ($fromDate !== '') $listParams['from'] = $fromDate;
if ($toDate !== '') $listParams['to'] = $toDate;
if (isset($_GET['per_page'])) $listParams['per_page'] = $perPage;
$pager = static function (int $total, int $shown) use ($e, $listParams, $page, $perPage): string {
    $pages = max(1, (int)ceil($total / $perPage));
    $from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
    $to = $total === 0 ? 0 : $from + $shown - 1;
    $html = '<nav class="zenx-so-pager" aria-label="Sample orders pages">'
        . '<span>Showing ' . $from . '&ndash;' . $to . ' of ' . $total
        . ' &middot; Page ' . $page . ' of ' . $pages . '</span> ';
    $link = static function (int $p, string $label, bool $current = false) use ($e, $listParams): string {
        if ($current) return '<strong aria-current="page">' . $e($label) . '</strong> ';
        return '<a href="' . zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS,
            http_build_query($listParams + ['page' => $p])) . '">' . $e($label) . '</a> ';
    };
    if ($page > 1) $html .= $link($page - 1, '‹ Prev');
    $lo = max(1, min($page - 2, $pages - 4));
    for ($p = $lo; $p <= min($pages, $lo + 4); $p++) $html .= $link($p, (string)$p, $p === $page);
    if ($page < $pages) $html .= $link($page + 1, 'Next ›');
    return $html . '</nav>';
};

$orders = [];
$totalOrders = 0;
if ($tab === 'orders' && $detailId <= 0) {
    $where = [];
    if (isset($statuses[$filterStatus])) {
        $where[] = "o.status = '" . $db->prepare_input($filterStatus) . "'";
    } elseif ($filterStatus === 'open' || $filterStatus === 'closed') {
        $set = $filterStatus === 'open' ? $openStatuses : $closedStatuses;
        $where[] = "o.status IN ('" . implode("','", $set) . "')";
    }
    if ($search !== '') {
        $like = "'%" . $db->prepare_input($search) . "%'";
        $where[] = "(o.customer_name LIKE $like OR o.customer_email LIKE $like"
            . " OR i.products_name LIKE $like OR i.products_model LIKE $like"
            . (preg_match('/\d/', $search) ? " OR o.sample_order_id = " . (int)preg_replace('/\D+/', '', $search) : '') . ")";
    }
    if ($fromDate !== '') $where[] = "o.date_added >= '" . $fromDate . " 00:00:00'";
    if ($toDate !== '') $where[] = "o.date_added <= '" . $toDate . " 23:59:59'";
    $from = " FROM " . TABLE_ZENX_SAMPLE_ORDERS . " o"
        . " LEFT JOIN " . TABLE_ZENX_SAMPLE_ORDER_ITEMS . " i ON i.sample_order_id = o.sample_order_id"
        . ($where ? " WHERE " . implode(' AND ', $where) : '');
    $r = $db->Execute("SELECT COUNT(DISTINCT o.sample_order_id) AS c" . $from);
    $totalOrders = $r->EOF ? 0 : (int)$r->fields['c'];
    $page = min($page, max(1, (int)ceil($totalOrders / $perPage)));
    // Page by request id first so a multi-item request is one list row.
    $ids = [];
    $r = $db->Execute("SELECT DISTINCT o.sample_order_id" . $from
        . " ORDER BY o.sample_order_id DESC LIMIT " . $perPage
        . " OFFSET " . (($page - 1) * $perPage));
    while (!$r->EOF) { $ids[] = (int)$r->fields['sample_order_id']; $r->MoveNext(); }
    if ($ids !== []) {
        $byId = [];
        $r = $db->Execute("SELECT o.*, i.products_name, i.products_model, i.manufacturers_name"
            . " FROM " . TABLE_ZENX_SAMPLE_ORDERS . " o"
            . " LEFT JOIN " . TABLE_ZENX_SAMPLE_ORDER_ITEMS . " i ON i.sample_order_id = o.sample_order_id"
            . " WHERE o.sample_order_id IN (" . implode(',', $ids) . ")"
            . " ORDER BY o.sample_order_id DESC, i.sample_order_item_id ASC");
        while (!$r->EOF) {
            $id = (int)$r->fields['sample_order_id'];
            if (!isset($byId[$id])) $byId[$id] = $r->fields;
            $r->MoveNext();
        }
        foreach ($ids as $id) if (isset($byId[$id])) $orders[] = $byId[$id];
    }
}

$detail = null; $detailItems = [];
if ($detailId > 0) {
    $r = $db->Execute("SELECT * FROM " . TABLE_ZENX_SAMPLE_ORDERS
        . " WHERE sample_order_id = " . $detailId . " LIMIT 1");
    if (!$r->EOF) {
        $detail = $r->fields;
        $items = $db->Execute("SELECT * FROM " . TABLE_ZENX_SAMPLE_ORDER_ITEMS
            . " WHERE sample_order_id = " . $detailId . " ORDER BY sample_order_item_id");
        while (!$items->EOF) { $detailItems[] = $items->fields; $items->MoveNext(); }
    }
}
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-so-tabs{display:flex;gap:.5rem;margin:1rem 0}.zenx-so-tabs a{padding:.5rem 1rem;border:1px solid #888;border-radius:.5rem;text-decoration:none}
.zenx-so-tabs a.active{font-weight:700}.zenx-so-tiles{display:flex;flex-wrap:wrap;gap:.75rem;margin:1rem 0}
.zenx-so-tile{border:1px solid #888;border-radius:.75rem;padding:.75rem 1rem;min-width:9rem;text-decoration:none}
.zenx-so-tile b{display:block;font-size:1.4rem}
.zenx-so-tile.active{font-weight:700;outline:2px solid currentColor}
.zenx-so-pager{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;margin:.75rem 0}
.zenx-so-pager a{padding:.35rem .7rem;border:1px solid #888;border-radius:.5rem;text-decoration:none}
</style>
</head>
<body>
<?php require(DIR_WS_INCLUDES . 'header.php'); ?>
<div class="container-fluid">
  <h1>zenX Sample Orders</h1>
  <p>Sample requests from product pages. Work them here: order the sample
     from the supplier, then mark it shipped or ready for pickup.</p>
  <?php if ($message !== '') { ?><div class="alert alert-success"><?php echo $e($message); ?></div><?php } ?>

  <nav class="zenx-so-tabs" aria-label="Sample orders sections">
    <a href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS, 'tab=orders'); ?>"
       class="<?php echo $tab === 'orders' ? 'active' : ''; ?>">Sample Orders (<?php echo (int)$counts['open']; ?> open)</a>
    <a href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS, 'tab=settings'); ?>"
       class="<?php echo $tab === 'settings' ? 'active' : ''; ?>">Settings</a>
    <a href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS, 'tab=cart'); ?>"
       class="<?php echo $tab === 'cart' ? 'active' : ''; ?>">Cart samples</a>
  </nav>

  <?php if ($tab === 'settings') { ?>
    <h2>Settings</h2>
    <?php echo zen_draw_form('zenx_sample_settings', FILENAME_ZENX_SAMPLE_ORDERS, 'tab=settings', 'post'); ?>
    <?php foreach ($settingDefs as $key => [$title, $type, $help, $default]) { ?>
      <p>
        <?php if ($type === 'mode') { ?>
          <label><?php echo $e($title); ?><br>
          <select name="<?php echo $e($key); ?>">
            <option value="request">Request form</option>
            <option value="cart"<?php echo $setting($key) === 'cart' ? ' selected' : ''; ?>>Add to cart and check out</option>
          </select></label>
        <?php } elseif ($type === 'checkbox') { ?>
          <label><input type="checkbox" name="<?php echo $e($key); ?>" value="1"<?php echo $setting($key) === '1' ? ' checked' : ''; ?>>
          <?php echo $e($title); ?></label>
        <?php } else { ?>
          <label><?php echo $e($title); ?><br>
          <input type="<?php echo $type === 'number' ? 'number' : 'text'; ?>"
                 <?php echo $key === 'ZENX_SAMPLE_PRICE' ? 'step="0.01" min="0"' : ''; ?>
                 <?php echo $key === 'ZENX_SAMPLE_MAX_QTY' ? 'min="1" max="50"' : ''; ?>
                 name="<?php echo $e($key); ?>" size="60"
                 value="<?php echo $e($setting($key)); ?>"></label>
        <?php } ?>
        <br><small><?php echo $e($help); ?> Default: <?php echo $e($default); ?></small>
      </p>
    <?php } ?>
    <p><button type="submit" name="save_settings" value="1" class="btn btn-primary">Save settings</button></p>
    </form>
    <p>Eligibility tip: leave both ID lists blank to offer samples on every
       product, or fill in the category and/or manufacturer IDs that offer
       samples. Category IDs include their subcategories.</p>

  <?php } elseif ($tab === 'cart') {
      $rates = [];
      foreach ($db->Execute("SELECT * FROM " . TABLE_ZENX_SAMPLE_RATES) as $rate) $rates[(int)$rate['manufacturers_id']] = $rate;
      $makers = [0 => 'All manufacturers (used where a row below is blank)'];
      $only = array_filter(array_map('intval', preg_split('/[^0-9]+/', $setting('ZENX_SAMPLE_MANUFACTURER_IDS'))));
      foreach ($db->Execute("SELECT manufacturers_id, manufacturers_name FROM " . TABLE_MANUFACTURERS . " ORDER BY manufacturers_name") as $maker) {
          if (!$only || in_array((int)$maker['manufacturers_id'], $only, true)) {
              $makers[(int)$maker['manufacturers_id']] = $maker['manufacturers_name'] . ' (ID ' . (int)$maker['manufacturers_id'] . ')';
          }
      }
  ?>
    <h2>Cart samples</h2>
    <p>Used when samples are ordered through the cart. Enter the weight and size of the sample piece as you ship it.
       Type 0 as the price for a free sample (checkout still charges shipping). A blank price uses <b>Sample Price Each</b>
       from Settings. Products with options, and products with no weight or no price, keep the request form.</p>
    <?php echo zen_draw_form('zenx_sample_rates', FILENAME_ZENX_SAMPLE_ORDERS, 'tab=cart', 'post'); ?>
    <table class="table table-striped">
      <tr><th>Manufacturer</th><th>Price</th><th>Weight</th><th>Length</th><th>Width</th><th>Height</th></tr>
      <?php foreach ($makers as $makerId => $name) { ?>
      <tr><td><?php echo $e($name); ?></td>
        <?php foreach (['price', 'weight', 'length', 'width', 'height'] as $field) {
            $value = $rates[$makerId][$field] ?? null;
            $show = $value === null || ($field !== 'price' && (float)$value == 0) ? '' : (string)(float)$value; ?>
        <td><input type="number" step="0.01" min="0" class="form-control" name="rate[<?php echo (int)$makerId; ?>][<?php echo $field; ?>]"
                   value="<?php echo $e($show); ?>" aria-label="<?php echo $e($name . ' ' . $field); ?>"></td>
        <?php } ?></tr>
      <?php } ?>
    </table>
    <p><button type="submit" name="save_rates" value="1" class="btn btn-primary">Save cart samples</button></p>
    </form>

  <?php } elseif ($detail !== null) { ?>
    <p><a href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS, 'tab=orders'); ?>">&larr; Back to sample orders</a></p>
    <h2>Sample Order <?php echo $e($ref($detail['sample_order_id'])); ?></h2>
    <table class="table table-striped">
      <tr><th>Status</th><td><?php echo $e($statuses[$detail['status']] ?? $detail['status']); ?></td></tr>
      <tr><th>Received</th><td><?php echo $e($detail['date_added']); ?></td></tr>
      <tr><th>Customer</th><td><?php echo $e($detail['customer_name']); ?><br>
        <?php echo $e($detail['customer_email']); ?><br><?php echo $e($detail['customer_phone']); ?></td></tr>
      <tr><th>Fulfillment</th><td><?php echo $detail['fulfillment'] === 'pickup' ? 'Pickup' : 'Ship'; ?></td></tr>
      <?php if ($detail['fulfillment'] !== 'pickup') { ?>
      <tr><th>Ship to</th><td><?php echo $e(trim($detail['address1'] . ', ' . $detail['city'] . ', '
          . $detail['state'] . ' ' . $detail['postcode'] . ' ' . $detail['country'], ', ')); ?></td></tr>
      <?php } ?>
      <tr><th>Sample charge</th><td><?php echo (float)$detail['total'] > 0
          ? '$' . number_format((float)$detail['total'], 2) : 'Free'; ?></td></tr>
      <tr><th>Customer notes</th><td><?php echo nl2br($e($detail['notes'])); ?></td></tr>
    </table>
    <h3>Samples</h3>
    <table class="table table-striped">
      <tr><th>Product</th><th>Model</th><th>Manufacturer</th><th>Qty</th><th>Price</th></tr>
      <?php foreach ($detailItems as $item) { ?>
      <tr><td><?php echo $e($item['products_name']); ?> (#<?php echo (int)$item['products_id']; ?>)</td>
          <td><?php echo $e($item['products_model']); ?></td>
          <td><?php echo $e($item['manufacturers_name']); ?></td>
          <td><?php echo (int)$item['qty']; ?></td>
          <td><?php echo (float)$item['price'] > 0 ? '$' . number_format((float)$item['price'], 2) : 'Free'; ?></td></tr>
      <?php } ?>
    </table>
    <?php echo zen_draw_form('zenx_sample_order_edit', FILENAME_ZENX_SAMPLE_ORDERS,
        'tab=orders&id=' . (int)$detail['sample_order_id'], 'post'); ?>
      <input type="hidden" name="sample_order_id" value="<?php echo (int)$detail['sample_order_id']; ?>">
      <p><label>Status<br>
        <select name="status">
          <?php foreach ($statuses as $value => $label) { ?>
            <option value="<?php echo $e($value); ?>"<?php echo $detail['status'] === $value ? ' selected' : ''; ?>><?php echo $e($label); ?></option>
          <?php } ?>
        </select></label></p>
      <p><label>Admin notes<br>
        <textarea name="admin_notes" rows="4" cols="70"><?php echo $e($detail['admin_notes']); ?></textarea></label></p>
      <p><button type="submit" name="save_order" value="1" class="btn btn-primary">Save sample order</button></p>
    </form>

  <?php } else { ?>
    <div class="zenx-so-tiles">
      <?php foreach (['open' => 'Open'] + $statuses + ['closed' => 'Closed / Archived', 'all' => 'All'] as $value => $label) { ?>
        <a class="zenx-so-tile<?php echo $filterStatus === $value ? ' active' : ''; ?>"
           href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS,
            'tab=orders&status=' . $value); ?>"><b><?php echo (int)$counts[$value]; ?></b><?php echo $e($label); ?></a>
      <?php } ?>
    </div>
    <?php echo zen_draw_form('zenx_sample_search', FILENAME_ZENX_SAMPLE_ORDERS, '', 'get'); ?>
      <input type="hidden" name="tab" value="orders">
      <label>Search <input type="text" name="search" value="<?php echo $e($search); ?>"
             placeholder="Name, email, product, model, or SO number"></label>
      <label>Status
        <select name="status">
          <?php foreach (['open' => 'Open', 'closed' => 'Closed / Archived', 'all' => 'All'] + $statuses as $value => $label) { ?>
            <option value="<?php echo $e($value); ?>"<?php echo $filterStatus === $value ? ' selected' : ''; ?>><?php echo $e($label); ?> (<?php echo (int)$counts[$value]; ?>)</option>
          <?php } ?>
        </select></label>
      <label>Received from <input type="date" name="from" value="<?php echo $e($fromDate); ?>"></label>
      <label>to <input type="date" name="to" value="<?php echo $e($toDate); ?>"></label>
      <label>Per page
        <select name="per_page">
          <?php foreach (array_unique([$perPageSetting, 10, 25, 50, 100]) as $n) { ?>
            <option value="<?php echo (int)$n; ?>"<?php echo $perPage === (int)$n ? ' selected' : ''; ?>><?php echo (int)$n; ?></option>
          <?php } ?>
        </select></label>
      <button type="submit" class="btn btn-primary">Search</button>
      <a class="btn btn-outline-secondary" href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS, 'tab=orders'); ?>">Clear</a>
    </form>

    <h2>Sample orders (<?php echo (int)$totalOrders; ?>)</h2>
    <?php echo $pager($totalOrders, count($orders)); ?>
    <?php if ($orders === []) { ?>
      <p>No sample orders match. Open requests show here by default; finished
         ones are under Closed / Archived. When a customer orders a sample
         from a product page, it will show up here as New.</p>
    <?php } else { ?>
    <table class="table table-striped">
      <tr><th>Reference</th><th>Received</th><th>Customer</th><th>Sample</th><th>Qty</th><th>Delivery</th><th>Status</th><th></th></tr>
      <?php foreach ($orders as $order) { ?>
      <tr>
        <td><?php echo $e($ref($order['sample_order_id'])); ?></td>
        <td><?php echo $e($order['date_added']); ?></td>
        <td><?php echo $e($order['customer_name']); ?><br><small><?php echo $e($order['customer_email']); ?></small></td>
        <td><?php echo $e($order['products_name']); ?>
          <?php if (!empty($order['products_model'])) { ?><br><small><?php echo $e($order['products_model']); ?></small><?php } ?></td>
        <td><?php echo (int)$order['qty']; ?></td>
        <td><?php echo $order['fulfillment'] === 'pickup' ? 'Pickup' : 'Ship'; ?></td>
        <td><?php echo $e($statuses[$order['status']] ?? $order['status']); ?></td>
        <td><a class="btn btn-outline-primary" href="<?php echo zen_href_link(FILENAME_ZENX_SAMPLE_ORDERS,
            'tab=orders&id=' . (int)$order['sample_order_id']); ?>">Open</a></td>
      </tr>
      <?php } ?>
    </table>
    <?php echo $pager($totalOrders, count($orders)); ?>
    <?php } ?>
  <?php } ?>
</div>
<?php require(DIR_WS_INCLUDES . 'footer.php'); ?>
</body>
</html>
<?php require(DIR_WS_INCLUDES . 'application_bottom.php'); ?>
