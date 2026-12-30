<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
$define = [
    'NAVBAR_TITLE' => 'Order a Sample',
    'HEADING_TITLE' => 'Order a Sample',
    'TEXT_SUCCESS' => 'Thank you — we received your sample order.',
    'TEXT_UNAVAILABLE' => 'Sample orders are not available right now. Please contact the store for help.',
    'TEXT_NO_PRODUCT' => 'Please open Order a Sample from a product page so we know which sample you want, or contact the store for help.',
    'TEXT_ALREADY_IN_CART' => 'That sample is already in your cart.',
    'TEXT_SAMPLE_LIMIT' => 'You can order up to %d samples at a time.',
];
return $define;
