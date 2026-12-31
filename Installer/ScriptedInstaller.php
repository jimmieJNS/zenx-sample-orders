<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    public static function settingDefs(): array
    {
        return [
            'ZENX_SAMPLE_ENABLED' => ['Sample Orders Enabled (1=yes, 0=no)', '1'],
            'ZENX_SAMPLE_BUTTON_TEXT' => ['Button Text', 'Order a Sample'],
            'ZENX_SAMPLE_PRICE' => ['Sample Price Each (0 = free)', '0'],
            'ZENX_SAMPLE_MAX_QTY' => ['Maximum Samples Per Order', '5'],
            'ZENX_SAMPLE_CATEGORY_IDS' => ['Eligible Category IDs (blank = all, comma separated; subcategories included)', ''],
            'ZENX_SAMPLE_MANUFACTURER_IDS' => ['Eligible Manufacturer IDs (blank = all, comma separated)', ''],
            'ZENX_SAMPLE_ALLOW_PICKUP' => ['Allow Pickup (1=yes, 0=ship only)', '1'],
            'ZENX_SAMPLE_INTRO' => ['Form Intro Text', 'Tell us where to send your sample and we will get it ordered for you.'],
            'ZENX_SAMPLE_NOTIFY_STORE' => ['Email Store on New Sample Order (1=yes, 0=no)', '0'],
            'ZENX_SAMPLE_NOTIFY_EMAIL' => ['Store Notification Email (blank = store owner email)', ''],
            'ZENX_SAMPLE_NOTIFY_CUSTOMER' => ['Email Customer Confirmation (1=yes, 0=no)', '0'],
            'ZENX_SAMPLE_MODE' => ['How samples are ordered (request = request form, cart = add to cart and check out)', 'request'],
            'ZENX_SAMPLE_SHIPPING_NOTE' => ['Words added after the price on the button, such as plus shipping (blank = none)', ''],
            'ZENX_SAMPLE_NAME_PREFIX' => ['Cart samples: words before the product name', 'Sample: '],
            'ZENX_SAMPLE_CATEGORY_NAME' => ['Cart samples: name of the hidden category that holds them', 'Samples'],
            'ZENX_SAMPLE_STATUS_LABELS' => ['Status labels (key|Label, comma separated; keys stay the same)', 'new|New,ordered|Ordered from Supplier,shipped|Shipped,ready|Ready for Pickup,completed|Completed,cancelled|Cancelled'],
            'ZENX_SAMPLE_RATE_LIMIT_PER_HOUR' => ['Sample requests allowed per hour per visitor/email (0 = no limit)', '5'],
            'ZENX_SAMPLE_ADMIN_LIST_LIMIT' => ['Admin sample orders list: most recent shown (superseded by per-page in v1.1.3)', '200'],
            'ZENX_SAMPLE_PER_PAGE' => ['Admin sample orders list: requests per page', '25'],
            'ZENX_SAMPLE_EMAIL_ACCENT_COLOR' => ['Email accent colour (hex, e.g. #173f63)', '#173f63'],
            'ZENX_SAMPLE_SUCCESS_TEXT' => ['Thank-you wording after a sample request', 'Thank you — we received your sample order.'],
            'ZENX_SAMPLE_SUBMIT_TEXT' => ['Form submit button wording', 'Order My Sample'],
        ];
    }

    protected function executeInstall()
    {
        global $db;
        $this->executeInstallerSql(
            'CREATE TABLE IF NOT EXISTS ' . DB_PREFIX . 'zenx_sample_orders (
                sample_order_id int NOT NULL AUTO_INCREMENT,
                customers_id int NOT NULL DEFAULT 0,
                customer_name varchar(128) NOT NULL DEFAULT \'\',
                customer_email varchar(192) NOT NULL DEFAULT \'\',
                customer_phone varchar(64) NOT NULL DEFAULT \'\',
                address1 varchar(255) NOT NULL DEFAULT \'\',
                city varchar(128) NOT NULL DEFAULT \'\',
                state varchar(128) NOT NULL DEFAULT \'\',
                postcode varchar(32) NOT NULL DEFAULT \'\',
                country varchar(128) NOT NULL DEFAULT \'\',
                fulfillment varchar(16) NOT NULL DEFAULT \'ship\',
                status varchar(32) NOT NULL DEFAULT \'new\',
                sample_price decimal(12,4) NOT NULL DEFAULT 0,
                qty int NOT NULL DEFAULT 1,
                total decimal(12,4) NOT NULL DEFAULT 0,
                notes text,
                admin_notes text,
                ip_address varchar(64) NOT NULL DEFAULT \'\',
                user_agent varchar(255) NOT NULL DEFAULT \'\',
                date_added datetime NULL DEFAULT NULL,
                date_modified datetime NULL DEFAULT NULL,
                PRIMARY KEY (sample_order_id),
                KEY idx_status (status),
                KEY idx_email (customer_email),
                KEY idx_date (date_added)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4'
        );
        $this->executeInstallerSql(
            'CREATE TABLE IF NOT EXISTS ' . DB_PREFIX . 'zenx_sample_order_items (
                sample_order_item_id int NOT NULL AUTO_INCREMENT,
                sample_order_id int NOT NULL,
                products_id int NOT NULL DEFAULT 0,
                products_name varchar(255) NOT NULL DEFAULT \'\',
                products_model varchar(64) NOT NULL DEFAULT \'\',
                manufacturers_id int NOT NULL DEFAULT 0,
                manufacturers_name varchar(128) NOT NULL DEFAULT \'\',
                qty int NOT NULL DEFAULT 1,
                price decimal(12,4) NOT NULL DEFAULT 0,
                PRIMARY KEY (sample_order_item_id),
                KEY idx_order (sample_order_id),
                KEY idx_product (products_id)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4'
        );

        // Price, weight and size of a cart sample, per manufacturer (0 = everyone else).
        $this->executeInstallerSql(
            'CREATE TABLE IF NOT EXISTS ' . DB_PREFIX . 'zenx_sample_rates (
                manufacturers_id int NOT NULL,
                price decimal(12,4) NULL DEFAULT NULL,
                weight decimal(12,4) NOT NULL DEFAULT 0,
                length decimal(12,4) NOT NULL DEFAULT 0,
                width decimal(12,4) NOT NULL DEFAULT 0,
                height decimal(12,4) NOT NULL DEFAULT 0,
                PRIMARY KEY (manufacturers_id)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4'
        );
        // Which hidden sample product belongs to which product.
        $this->executeInstallerSql(
            'CREATE TABLE IF NOT EXISTS ' . DB_PREFIX . 'zenx_sample_products (
                products_id int NOT NULL,
                sample_id int NOT NULL,
                PRIMARY KEY (products_id),
                KEY idx_sample (sample_id)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4'
        );

        $group = $this->getOrCreateConfigGroupId('zenX Sample Orders', 'zenX Sample Orders settings');
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Customers > zenX Sample Orders > Settings.',
                'configuration_group_id' => $group,
                'sort_order' => $sort++,
            ]);
        }
        // Settings live on the module page; hide the raw group from Configuration.
        $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET visible = 0"
            . " WHERE configuration_group_id = " . (int)$group);

        zen_deregister_admin_pages(['customersZenxSampleOrders']);
        zen_register_admin_page('customersZenxSampleOrders', 'BOX_CUSTOMERS_ZENX_SAMPLE_ORDERS',
            'FILENAME_ZENX_SAMPLE_ORDERS', '', 'customers', 'Y', 930);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'customersZenxSampleOrders')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        global $db;
        zen_deregister_admin_pages(['customersZenxSampleOrders']);
        // Stop selling cart samples; old orders still point at them.
        $exists = $db->Execute("SHOW TABLES LIKE '" . DB_PREFIX . "zenx_sample_products'");
        if (!$exists->EOF) {
            $db->Execute("UPDATE " . TABLE_PRODUCTS . " p JOIN " . DB_PREFIX . "zenx_sample_products z"
                . " ON z.sample_id = p.products_id SET p.products_status = 0");
        }
        $keys = array_keys(self::settingDefs());
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
        } else {
            $list = implode("','", array_map(static fn($k) => $db->prepare_input($k), $keys));
            $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key IN ('" . $list . "')");
        }
        // Delete the group only when empty. Sample order tables are kept on
        // purpose (customer request history); see INSTRUCTIONS to purge.
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Sample Orders'"
            . " AND NOT EXISTS (SELECT 1 FROM " . TABLE_CONFIGURATION
            . " WHERE " . TABLE_CONFIGURATION . ".configuration_group_id = "
            . TABLE_CONFIGURATION_GROUP . ".configuration_group_id)");
        parent::executeUninstall();
    }
}
