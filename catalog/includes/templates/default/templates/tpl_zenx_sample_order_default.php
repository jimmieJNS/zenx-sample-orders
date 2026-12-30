<?php
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
/** zenX Sample Orders form (Bootstrap utility classes; no template edits). */
if (!defined('IS_ADMIN_FLAG')) { die('Illegal Access'); }
$zenx_so_e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$v = $zenx_so_values ?? [];
$productUrl = !empty($zenx_so_product)
    ? zen_href_link(zen_get_info_page((int)$zenx_so_product['products_id']),
        'products_id=' . (int)$zenx_so_product['products_id']) : '';
?>
<div class="centerColumn" id="zenxSampleOrder">
  <h1 class="h2 fw-bold mb-3">Order a Sample</h1>

  <?php if (!empty($zenx_so_success)) { ?>
    <div class="alert alert-success" role="status">
      <?= $zenx_so_e(defined('ZENX_SAMPLE_SUCCESS_TEXT') && trim((string)ZENX_SAMPLE_SUCCESS_TEXT) !== '' ? ZENX_SAMPLE_SUCCESS_TEXT : TEXT_SUCCESS) ?>
      <?php if (!empty($zenx_so_ref)) { ?>Your sample order reference is <strong><?= $zenx_so_e($zenx_so_ref) ?></strong>.<?php } ?>
    </div>
    <?php if (!empty($zenx_so_product)) { ?>
      <p><a class="btn btn-primary" href="<?= $zenx_so_e($productUrl) ?>">Back to <?= $zenx_so_e($zenx_so_product['products_name']) ?></a></p>
    <?php } ?>
  <?php } elseif (empty($zenx_so_enabled)) { ?>
    <div class="alert alert-warning" role="status"><?= $zenx_so_e(TEXT_UNAVAILABLE) ?></div>
  <?php } elseif (empty($zenx_so_product)) { ?>
    <div class="alert alert-warning" role="status"><?= $zenx_so_e(TEXT_NO_PRODUCT) ?></div>
  <?php } else { ?>

    <?php if (!empty($zenx_so_intro)) { ?><p><?= $zenx_so_e($zenx_so_intro) ?></p><?php } ?>

    <div class="card mb-4">
      <div class="card-body d-flex gap-3 align-items-center">
        <?php if (!empty($zenx_so_product['products_image'])) { ?>
          <img src="<?= $zenx_so_e(DIR_WS_IMAGES . $zenx_so_product['products_image']) ?>"
               alt="<?= $zenx_so_e($zenx_so_product['products_name']) ?>"
               class="img-thumbnail" style="max-width:96px;max-height:96px;object-fit:contain">
        <?php } ?>
        <div>
          <div class="text-muted small">Sample of</div>
          <a class="fw-bold" href="<?= $zenx_so_e($productUrl) ?>"><?= $zenx_so_e($zenx_so_product['products_name']) ?></a>
          <?php if (!empty($zenx_so_product['products_model'])) { ?>
            <div class="text-muted small">Model: <?= $zenx_so_e($zenx_so_product['products_model']) ?></div>
          <?php } ?>
          <?php if (!empty($zenx_so_product['manufacturers_name'])) { ?>
            <div class="text-muted small"><?= $zenx_so_e($zenx_so_product['manufacturers_name']) ?></div>
          <?php } ?>
          <div class="mt-1">
            <?php if (($zenx_so_price ?? 0) > 0) { ?>
              <strong>$<?= number_format((float)$zenx_so_price, 2) ?> per sample.</strong>
              The store will contact you about payment.
            <?php } else { ?>
              <strong>Free sample.</strong>
            <?php } ?>
          </div>
        </div>
      </div>
    </div>

    <?php if ($messageStack->size('zenx_sample_order') > 0) { echo $messageStack->output('zenx_sample_order'); } ?>

    <?php echo zen_draw_form('zenx_sample_order', zen_href_link(FILENAME_ZENX_SAMPLE_ORDER,
        'action=send&products_id=' . (int)$zenx_so_product['products_id'], 'SSL'), 'post',
        'class="zenx-sample-order-form" novalidate'); ?>
    <input type="hidden" name="products_id" value="<?= (int)$zenx_so_product['products_id'] ?>">
    <div class="visually-hidden" aria-hidden="true">
      <label>Website <input type="text" name="zenx_so_website" value="" tabindex="-1" autocomplete="off"></label>
      <label>Leave empty <input type="text" name="<?= $zenx_so_e($_SESSION['antispam_fieldname'] ?? 'should_be_empty') ?>" value="" tabindex="-1" autocomplete="off"></label>
    </div>

    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label" for="zenx-so-qty">How many samples?</label>
        <select class="form-select" id="zenx-so-qty" name="qty">
          <?php for ($i = 1; $i <= (int)($zenx_so_max ?? 5); $i++) { ?>
            <option value="<?= $i ?>"<?= (string)($v['qty'] ?? '1') === (string)$i ? ' selected' : '' ?>><?= $i ?></option>
          <?php } ?>
        </select>
      </div>
      <div class="col-md-8">
        <span class="form-label d-block">Delivery</span>
        <label class="me-3"><input type="radio" name="fulfillment" value="ship"<?= ($v['fulfillment'] ?? 'ship') !== 'pickup' ? ' checked' : '' ?>> Ship it to me</label>
        <?php if (!empty($zenx_so_allow_pickup)) { ?>
          <label><input type="radio" name="fulfillment" value="pickup"<?= ($v['fulfillment'] ?? '') === 'pickup' ? ' checked' : '' ?>> I will pick it up</label>
        <?php } ?>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="zenx-so-name">Your Full Name <span class="text-danger" aria-hidden="true">*</span></label>
        <input class="form-control" type="text" id="zenx-so-name" name="customer_name" required maxlength="128"
               autocomplete="name" value="<?= $zenx_so_e($v['customer_name'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="zenx-so-email">Email Address <span class="text-danger" aria-hidden="true">*</span></label>
        <input class="form-control" type="email" id="zenx-so-email" name="customer_email" required maxlength="192"
               autocomplete="email" value="<?= $zenx_so_e($v['customer_email'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="zenx-so-phone">Phone</label>
        <input class="form-control" type="tel" id="zenx-so-phone" name="customer_phone" maxlength="64"
               autocomplete="tel" value="<?= $zenx_so_e($v['customer_phone'] ?? '') ?>">
      </div>
      <div class="col-12">
        <label class="form-label" for="zenx-so-address">Street Address</label>
        <input class="form-control" type="text" id="zenx-so-address" name="address1" maxlength="255"
               autocomplete="street-address" value="<?= $zenx_so_e($v['address1'] ?? '') ?>">
        <div class="form-text">Required for shipping. Leave blank for pickup.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="zenx-so-city">City</label>
        <input class="form-control" type="text" id="zenx-so-city" name="city" maxlength="128"
               autocomplete="address-level2" value="<?= $zenx_so_e($v['city'] ?? '') ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="zenx-so-state">State</label>
        <input class="form-control" type="text" id="zenx-so-state" name="state" maxlength="128"
               autocomplete="address-level1" value="<?= $zenx_so_e($v['state'] ?? '') ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="zenx-so-postcode">ZIP / Postcode</label>
        <input class="form-control" type="text" id="zenx-so-postcode" name="postcode" maxlength="32"
               autocomplete="postal-code" value="<?= $zenx_so_e($v['postcode'] ?? '') ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label" for="zenx-so-country">Country</label>
        <input class="form-control" type="text" id="zenx-so-country" name="country" maxlength="128"
               autocomplete="country-name" value="<?= $zenx_so_e($v['country'] ?? '') ?>">
      </div>
      <div class="col-12">
        <label class="form-label" for="zenx-so-notes">Notes</label>
        <textarea class="form-control" id="zenx-so-notes" name="notes" rows="4" maxlength="5000"
                  placeholder="Anything we should know about your sample?"><?= $zenx_so_e($v['notes'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button type="submit" class="btn btn-primary"><?= $zenx_so_e(defined('ZENX_SAMPLE_SUBMIT_TEXT') && trim((string)ZENX_SAMPLE_SUBMIT_TEXT) !== '' ? ZENX_SAMPLE_SUBMIT_TEXT : 'Order My Sample') ?></button>
      <a class="btn btn-outline-secondary" href="<?= $zenx_so_e($productUrl) ?>">Back to Product</a>
    </div>
    </form>
  <?php } ?>
</div>
