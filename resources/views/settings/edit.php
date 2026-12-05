<?php
$this->extend('layouts/app');
$currencyOptions = [];
foreach ($currencies as $code) { $currencyOptions[$code] = $code . ' — ' . __('currency.' . $code); }
$tzOptions = array_combine($timezones, $timezones);
?>
<?php $this->section('title') ?><?= e(__('nav.settings')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('settings.title'), 'subtitle' => __('settings.subtitle')]) ?>
<form method="post" action="<?= e(url('/settings')) ?>" class="stack" novalidate>
    <?= csrf_field() ?>
    <section class="card">
        <div class="card__head"><h2><?= e(__('settings.profile')) ?></h2></div>
        <div class="card__body form-grid">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.restaurant_name'), 'value' => $restaurant->name, 'attrs' => 'required maxlength="120"']) ?>
            <?= $this->partial('partials/field', ['name' => 'phone', 'label' => __('settings.phone'), 'value' => $restaurant->phone, 'attrs' => 'maxlength="32" dir="ltr" inputmode="tel"']) ?>
            <?= $this->partial('partials/field', ['name' => 'address', 'label' => __('settings.address'), 'value' => $restaurant->address, 'attrs' => 'maxlength="255"', 'class' => 'span-2']) ?>
        </div>
    </section>
    <section class="card">
        <div class="card__head"><h2><?= e(__('settings.tax')) ?></h2></div>
        <div class="card__body form">
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'vat_number', 'label' => __('settings.vat_number'), 'value' => $restaurant->vatNumber, 'attrs' => 'maxlength="15" dir="ltr" inputmode="numeric"', 'hint' => __('settings.vat_hint')]) ?>
                <?= $this->partial('partials/field', ['name' => 'tax_rate', 'label' => __('settings.tax_rate'), 'value' => $restaurant->taxRatePercent(), 'attrs' => 'required inputmode="decimal"', 'addon' => '%']) ?>
                <?= $this->partial('partials/field', ['name' => 'currency', 'label' => __('settings.currency'), 'type' => 'select', 'options' => $currencyOptions, 'value' => $restaurant->currency]) ?>
            </div>
            <input type="hidden" name="prices_include_tax" value="0">
            <label class="switch">
                <input type="checkbox" name="prices_include_tax" value="1" <?= old('prices_include_tax', $restaurant->pricesIncludeTax ? '1' : '0') === '1' ? 'checked' : '' ?>>
                <span class="switch__track"></span><?= e(__('settings.prices_include_tax')) ?>
            </label>
            <p class="hint"><?= e(__('settings.tax_change_note')) ?></p>
        </div>
    </section>
    <section class="card">
        <div class="card__head"><h2><?= e(__('settings.regional')) ?></h2></div>
        <div class="card__body form-grid">
            <?= $this->partial('partials/field', ['name' => 'timezone', 'label' => __('settings.timezone'), 'type' => 'select', 'options' => $tzOptions, 'value' => $restaurant->timezone]) ?>
            <?= $this->partial('partials/field', ['name' => 'locale', 'label' => __('settings.locale'), 'type' => 'select', 'options' => ['ar' => 'العربية', 'en' => 'English'], 'value' => $restaurant->locale]) ?>
            <?= $this->partial('partials/field', ['name' => 'receipt_footer', 'label' => __('settings.receipt_footer'), 'type' => 'textarea', 'value' => $restaurant->receiptFooter, 'attrs' => 'maxlength="255" rows="2"', 'class' => 'span-2']) ?>
        </div>
        <div class="card__foot form-actions">
            <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
        </div>
    </section>
</form>
