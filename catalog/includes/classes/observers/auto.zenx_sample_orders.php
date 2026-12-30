<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
class zcObserverZenxSampleOrders extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_FOOTER_END', 'NOTIFY_HEADER_START_SHOPPING_CART',
            'NOTIFY_HEADER_START_CHECKOUT_SHIPPING', 'NOTIFY_HEADER_START_CHECKOUT_CONFIRMATION',
            'NOTIFY_HEADER_START_CHECKOUT_ONE', 'NOTIFY_HEADER_START_CHECKOUT_ONE_CONFIRMATION',
            'NOTIFY_CHECKOUT_PROCESS_AFTER_ORDER_CREATE_ADD_PRODUCTS', 'NOTIFY_SEARCH_WHERE_STRING']);
    }
    public function update(&$class, $eventID, $p1 = null, &$p2 = null)
    {
        global $db;
        require_once dirname(__DIR__) . '/ZenxSampleOrdersManager.php';
        // Not upgraded yet: leave the store alone.
        if (!defined('TABLE_ZENX_SAMPLE_PRODUCTS') || !defined('ZENX_SAMPLE_MODE')) {
            if ($eventID === 'NOTIFY_FOOTER_END') echo ZenxSampleOrdersManager::renderButton();
            return;
        }
        if ($eventID === 'NOTIFY_FOOTER_END') {
            echo ZenxSampleOrdersManager::renderButton();
        } elseif ($eventID === 'NOTIFY_SEARCH_WHERE_STRING') {
            // Hidden sample products are only reached from their own button.
            $p2 .= " AND p.products_id NOT IN (SELECT sample_id FROM " . TABLE_ZENX_SAMPLE_PRODUCTS . ")";
        } elseif ($eventID === 'NOTIFY_CHECKOUT_PROCESS_AFTER_ORDER_CREATE_ADD_PRODUCTS') {
            $ordersId = (int)$p1;
            if ($ordersId > 0) ZenxSampleOrdersManager::queueOrder($ordersId);
        } elseif (ZenxSampleOrdersManager::enforceLimits()) {
            global $messageStack;
            $messageStack->add_session('shopping_cart', 'Sample quantities were adjusted: one of each sample, up to '
                . ZenxSampleOrdersManager::maxQty() . ' samples per order.', 'caution');
            zen_redirect(zen_href_link(FILENAME_SHOPPING_CART, '', 'SSL'));
        }
    }
}
