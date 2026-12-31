<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
return [
    'pluginVersion' => 'v1.1.3',
    'pluginName' => 'zenX Sample Orders',
    'pluginDescription' => 'Let customers order a sample from a product page. Adds an Order a Sample button to eligible products, a sample request form (ship or pickup, quantity limit, free or priced samples), and a Customers > zenX Sample Orders admin queue with statuses and notes. Eligibility can be limited by category and/or manufacturer. Works with any template.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'minZcVersion' => '2.0.0',
    'zcVersions' => ['v200','v201','v202','v210','v211','v220','v221','v222','v223'],
    'changelog' => 'v1.1.3 2026-12-30: admin list pagination - the working list opens on Open requests (New / Ordered / Shipped / Ready), most recent first, with Closed / Archived (Completed / Cancelled), each status and All as counted tiles; search plus received-date range; per-page setting (default 25, 10/25/50/100 in the filter) replaces the old most-recent cap, so every request is reachable by paging and nothing is deleted. Installer adds the per-page setting. v1.1.2 2026-12-30: hardcoded-audit: status labels, per-hour request limit, admin list limit, email accent colour, thank-you wording and submit-button wording are settings (defaults unchanged, shown beside fields). Installer adds six settings. v1.1.1 2026-12-30: Branded sample-order notification emails (store + customer): store header, navy product table with quantity and sample charge; plain-text part unchanged. Notifications require SEND_EMAILS=true. No settings or data changes. v1.1.0 2026-12-30: optional add-to-cart samples so checkout quotes shipping, with price, weight and size per manufacturer; request form stays the default. v1.0.0 2026-12-30: initial release. Product-page sample button, sample order form, admin queue with statuses/notes, category/manufacturer eligibility, quantity limit, free or priced samples, optional email notifications.',
    'pluginGroups' => [],
];
