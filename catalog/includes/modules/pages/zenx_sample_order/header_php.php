<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
/**
 * zenX Sample Orders page.
 * URL: index.php?main_page=zenx_sample_order&products_id=NNN
 */
$zco_notifier->notify('NOTIFY_HEADER_START_ZENX_SAMPLE_ORDER');

require_once dirname(__DIR__, 3) . '/classes/ZenxSampleOrdersManager.php';

$zenx_so_enabled = ZenxSampleOrdersManager::enabled();
$zenx_so_success = isset($_GET['action']) && $_GET['action'] === 'success';
$zenx_so_ref = preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['ref'] ?? ''));
$zenx_so_price = ZenxSampleOrdersManager::samplePrice();
$zenx_so_max = ZenxSampleOrdersManager::maxQty();
$zenx_so_allow_pickup = ZenxSampleOrdersManager::setting('ZENX_SAMPLE_ALLOW_PICKUP', '1') === '1';
$zenx_so_intro = ZenxSampleOrdersManager::setting('ZENX_SAMPLE_INTRO',
    'Tell us where to send your sample and we will get it ordered for you.');
$zenx_so_pid = (int)($_POST['products_id'] ?? $_GET['products_id'] ?? $_GET['pID'] ?? 0);
$zenx_so_product = ZenxSampleOrdersManager::product($zenx_so_pid);
if ($zenx_so_product !== null && !ZenxSampleOrdersManager::eligible($zenx_so_product)) {
    $zenx_so_product = null;
    $zenx_so_enabled = false;
}

$zenx_so_values = [
    'customer_name' => '', 'customer_email' => '', 'customer_phone' => '',
    'address1' => '', 'city' => '', 'state' => '', 'postcode' => '',
    'country' => '', 'fulfillment' => 'ship', 'qty' => '1', 'notes' => '',
];
if (!empty($_SESSION['customer_id']) && function_exists('zen_is_logged_in') && zen_is_logged_in()) {
    $c = $db->Execute("SELECT customers_firstname, customers_lastname,"
        . " customers_email_address, customers_telephone, customers_default_address_id"
        . " FROM " . TABLE_CUSTOMERS
        . " WHERE customers_id = " . (int)$_SESSION['customer_id'] . " LIMIT 1");
    if (!$c->EOF) {
        $zenx_so_values['customer_name'] = trim($c->fields['customers_firstname'] . ' ' . $c->fields['customers_lastname']);
        $zenx_so_values['customer_email'] = (string)$c->fields['customers_email_address'];
        $zenx_so_values['customer_phone'] = (string)$c->fields['customers_telephone'];
        $addressId = (int)$c->fields['customers_default_address_id'];
        if ($addressId > 0) {
            $a = $db->Execute("SELECT entry_street_address, entry_city, entry_state,"
                . " entry_postcode, entry_country_id FROM " . TABLE_ADDRESS_BOOK
                . " WHERE address_book_id = " . $addressId
                . " AND customers_id = " . (int)$_SESSION['customer_id'] . " LIMIT 1");
            if (!$a->EOF) {
                $zenx_so_values['address1'] = (string)$a->fields['entry_street_address'];
                $zenx_so_values['city'] = (string)$a->fields['entry_city'];
                $zenx_so_values['state'] = (string)$a->fields['entry_state'];
                $zenx_so_values['postcode'] = (string)$a->fields['entry_postcode'];
                $country = $db->Execute("SELECT countries_name FROM " . TABLE_COUNTRIES
                    . " WHERE countries_id = " . (int)$a->fields['entry_country_id'] . " LIMIT 1");
                if (!$country->EOF) $zenx_so_values['country'] = (string)$country->fields['countries_name'];
            }
        }
    }
}

require DIR_WS_MODULES . zen_get_module_directory('require_languages.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'send') {
    foreach (array_keys($zenx_so_values) as $field) {
        $zenx_so_values[$field] = trim(strip_tags((string)($_POST[$field] ?? '')));
    }
    if (!$zenx_so_allow_pickup) $zenx_so_values['fulfillment'] = 'ship';
    if (!in_array($zenx_so_values['fulfillment'], ['ship', 'pickup'], true)) {
        $zenx_so_values['fulfillment'] = 'ship';
    }
    $errors = [];

    if (!isset($_POST['securityToken'])
        || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        $errors[] = 'Your session expired. Please review the form and submit again.';
    }
    $antiSpamFieldName = $_SESSION['antispam_fieldname'] ?? 'should_be_empty';
    if (!empty($_POST['zenx_so_website']) || !empty($_POST[$antiSpamFieldName])) {
        $errors[] = 'Your submission could not be accepted. Please contact the store for help.';
    }
    if (!$zenx_so_enabled) $errors[] = TEXT_UNAVAILABLE;
    if ($zenx_so_product === null) $errors[] = TEXT_NO_PRODUCT;
    if (strlen($zenx_so_values['customer_name']) < 2 || strlen($zenx_so_values['customer_name']) > 128
        || preg_match('~https?://~i', $zenx_so_values['customer_name'])) {
        $errors[] = 'Please enter your full name.';
    }
    if (!zen_validate_email($zenx_so_values['customer_email'])) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($zenx_so_values['customer_phone'] !== ''
        && (strlen(preg_replace('/\D+/', '', $zenx_so_values['customer_phone'])) < 7
            || strlen($zenx_so_values['customer_phone']) > 64)) {
        $errors[] = 'Please enter a valid phone number, or leave it blank.';
    }
    $qty = (int)$zenx_so_values['qty'];
    if ($qty < 1 || $qty > $zenx_so_max) {
        $errors[] = 'Please choose between 1 and ' . $zenx_so_max . ' samples.';
    }
    if ($zenx_so_values['fulfillment'] === 'ship') {
        if ($zenx_so_values['address1'] === '' || $zenx_so_values['city'] === ''
            || $zenx_so_values['state'] === '' || $zenx_so_values['postcode'] === '') {
            $errors[] = 'Please enter the full shipping address, or choose pickup.';
        }
    }
    foreach (['address1' => 255, 'city' => 128, 'state' => 128, 'postcode' => 32,
              'country' => 128, 'notes' => 5000] as $field => $maxLen) {
        if (strlen($zenx_so_values[$field]) > $maxLen) {
            $errors[] = 'One of the fields is too long. Please shorten it and try again.';
            break;
        }
    }

    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($errors === []
        && ZenxSampleOrdersManager::rateLimitExceeded($ip, $zenx_so_values['customer_email'])) {
        $errors[] = 'We have received several sample orders from you recently. Please wait a bit, or contact the store for help.';
    }

    if ($errors !== []) {
        foreach ($errors as $msg) $messageStack->add('zenx_sample_order', $msg, 'error');
    } else {
        $data = $zenx_so_values + [
            'qty' => $qty,
            'customers_id' => !empty($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : null,
            'ip_address' => $ip,
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ];
        $id = ZenxSampleOrdersManager::insert($data, $zenx_so_product);
        if ($id > 0) {
            ZenxSampleOrdersManager::sendNotifications($id, $data, $zenx_so_product);
            $zco_notifier->notify('NOTIFY_ZENX_SAMPLE_ORDER_SUBMITTED', $id, $data);
            zen_redirect(zen_href_link(FILENAME_ZENX_SAMPLE_ORDER,
                'action=success&ref=' . ZenxSampleOrdersManager::reference($id)
                . '&products_id=' . (int)$zenx_so_product['products_id'], 'SSL'));
        }
        $messageStack->add('zenx_sample_order',
            'Your sample order could not be saved. Please contact the store for help.', 'error');
    }
}

// Cart samples: the product-page button posts here.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'cart'
    && isset($_POST['securityToken'])
    && hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])
    && $zenx_so_product !== null && $zenx_so_enabled
    && ZenxSampleOrdersManager::canUseCart($zenx_so_product)) {
    $inCart = ZenxSampleOrdersManager::cartSamples();
    $existing = ZenxSampleOrdersManager::sampleIdFor((int)$zenx_so_product['products_id']);
    if ($existing > 0 && isset($inCart[$existing])) {
        $messageStack->add_session('shopping_cart', TEXT_ALREADY_IN_CART, 'caution');
    } elseif (count($inCart) >= $zenx_so_max) {
        $messageStack->add_session('shopping_cart', sprintf(TEXT_SAMPLE_LIMIT, $zenx_so_max), 'caution');
    } else {
        $sampleId = ZenxSampleOrdersManager::sampleProduct((int)$zenx_so_product['products_id']);
        if ($sampleId > 0) $_SESSION['cart']->add_cart($sampleId, 1);
    }
    zen_redirect(zen_href_link(FILENAME_SHOPPING_CART, '', 'SSL'));
}

$breadcrumb->add(NAVBAR_TITLE);
$zco_notifier->notify('NOTIFY_HEADER_END_ZENX_SAMPLE_ORDER');
