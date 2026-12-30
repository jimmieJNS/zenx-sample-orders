<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
if (!defined('FILENAME_ZENX_SAMPLE_ORDERS')) define('FILENAME_ZENX_SAMPLE_ORDERS', 'zenx_sample_orders');
if (!defined('TABLE_ZENX_SAMPLE_ORDERS')) define('TABLE_ZENX_SAMPLE_ORDERS', DB_PREFIX . 'zenx_sample_orders');
if (!defined('TABLE_ZENX_SAMPLE_ORDER_ITEMS')) define('TABLE_ZENX_SAMPLE_ORDER_ITEMS', DB_PREFIX . 'zenx_sample_order_items');
if (!defined('TABLE_ZENX_SAMPLE_RATES')) define('TABLE_ZENX_SAMPLE_RATES', DB_PREFIX . 'zenx_sample_rates');
if (!defined('TABLE_ZENX_SAMPLE_PRODUCTS')) define('TABLE_ZENX_SAMPLE_PRODUCTS', DB_PREFIX . 'zenx_sample_products');
