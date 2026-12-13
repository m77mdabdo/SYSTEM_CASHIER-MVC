<?php
$this->extend('layouts/app');
$currencyOptions = [];
foreach ($currencies as $code) { $currencyOptions[$code] = $code . ' — ' . __('currency.' . $code); }
$tzOptions = array_combine($timezones, $timezones);
$cutoffOptions = [];
foreach (range(0, 8) as $h) {
    $cutoffOptions[(string) $h] = $h === 0 ? __('settings.day_cutoff_midnight') : sprintf('%02d:00', $h);
}
$accent = $restaurant->accentColor ?? \App\Modules\Branding\Services\BrandService::DEFAULT_ACCENT;
?>
<?php $this->section('title') ?><?= e(__('nav.settings')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('settings.title'), 'subtitle' => __('settings.subtitle')]) ?>
<div class="card card__body">
    <form method="post" action="<?= e(url('/settings/brand')) ?>" enctype="multipart/form-data" data-full class="form-section" novalidate>
        <?= csrf_field() ?>
        <div class="form-section__intro">
            <h2><?= e(__('settings.brand')) ?></h2>
            <p><?= e(__('settings.brand_hint')) ?></p>
        </div>
        <div class="form">
            <div class="field <?= error('accent_color') ? 'has-error' : '' ?>">
                <label class="label" for="accent_text"><?= e(__('settings.accent')) ?></label>
                <div class="row row--tight">
                    <input class="input input--color" type="color" value="<?= e($accent) ?>" data-mirror="accent_text" aria-label="<?= e(__('settings.accent')) ?>">
                    <input class="input grow" id="accent_text" name="accent_color" value="<?= e(old('accent_color', $restaurant->accentColor ?? '')) ?>" placeholder="<?= e(\App\Modules\Branding\Services\BrandService::DEFAULT_ACCENT) ?>" dir="ltr" maxlength="7">
                </div>
                <?php if (error('accent_color')): ?><p class="field__error"><?= e(error('accent_color')) ?></p><?php else: ?><p class="hint"><?= e(__('settings.accent_hint')) ?></p><?php endif ?>
            </div>
            <div class="field <?= error('logo') ? 'has-error' : '' ?>">
                <span class="label"><?= e(__('settings.logo')) ?></span>
                <div class="row">
                    <?php if (brand_logo_url() !== null): ?>
                        <img class="brand__logo avatar--lg" src="<?= e(brand_logo_url()) ?>" alt="">
                    <?php else: ?>
                        <span class="brand__mark avatar--lg" aria-hidden="true"><?= e($restaurant->initials()) ?></span>
                    <?php endif ?>
                    <input class="input grow" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                </div>
                <?php if (error('logo')): ?><p class="field__error"><?= e(error('logo')) ?></p><?php else: ?><p class="hint"><?= e(__('settings.logo_hint')) ?></p><?php endif ?>
                <?php if ($restaurant->logoPath !== null): ?>
                    <label class="checkbox small"><input type="checkbox" name="remove_logo" value="1"> <?= e(__('settings.remove_logo')) ?></label>
                <?php endif ?>
            </div>
            <div class="form-actions"><button class="btn btn--primary" type="submit"><?= e(__('common.save')) ?></button></div>
        </div>
    </form>

    <form method="post" action="<?= e(url('/settings')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-section">
            <div class="form-section__intro">
                <h2><?= e(__('settings.profile')) ?></h2>
                <p><?= e(__('settings.profile_hint')) ?></p>
            </div>
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.restaurant_name'), 'value' => $restaurant->name, 'attrs' => 'required maxlength="120"']) ?>
                <?= $this->partial('partials/field', ['name' => 'phone', 'label' => __('settings.phone'), 'value' => $restaurant->phone, 'attrs' => 'maxlength="32" dir="ltr" inputmode="tel"']) ?>
                <?= $this->partial('partials/field', ['name' => 'address', 'label' => __('settings.address'), 'value' => $restaurant->address, 'attrs' => 'maxlength="255"', 'class' => 'span-2']) ?>
            </div>
        </div>
        <div class="form-section">
            <div class="form-section__intro">
                <h2><?= e(__('settings.tax')) ?></h2>
                <p><?= e(__('settings.tax_change_note')) ?></p>
            </div>
            <div class="form">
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
            </div>
        </div>
        <div class="form-section">
            <div class="form-section__intro">
                <h2><?= e(__('settings.regional')) ?></h2>
                <p><?= e(__('settings.regional_hint')) ?></p>
            </div>
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'timezone', 'label' => __('settings.timezone'), 'type' => 'select', 'options' => $tzOptions, 'value' => $restaurant->timezone]) ?>
                <?= $this->partial('partials/field', ['name' => 'day_cutoff_hour', 'label' => __('settings.day_cutoff'), 'type' => 'select', 'options' => $cutoffOptions, 'value' => (string) $restaurant->dayCutoffHour, 'hint' => __('settings.day_cutoff_hint')]) ?>
                <?= $this->partial('partials/field', ['name' => 'locale', 'label' => __('settings.locale'), 'type' => 'select', 'options' => ['ar' => 'العربية', 'en' => 'English'], 'value' => $restaurant->locale]) ?>
                <?= $this->partial('partials/field', ['name' => 'receipt_footer', 'label' => __('settings.receipt_footer'), 'type' => 'textarea', 'value' => $restaurant->receiptFooter, 'attrs' => 'maxlength="255" rows="2"', 'class' => 'span-2']) ?>
            </div>
        </div>
        <div class="form-section">
            <div class="form-section__intro">
                <h2><?= e(__('settings.printer')) ?></h2>
                <p><?= e(__('settings.printer_hint')) ?></p>
            </div>
            <div class="stack">
                <div class="form-grid">
                    <?= $this->partial('partials/field', ['name' => 'receipt_width', 'label' => __('settings.receipt_width'), 'type' => 'select', 'options' => ['80' => __('settings.width_80'), '58' => __('settings.width_58')], 'value' => (string) $restaurant->receiptWidth]) ?>
                </div>
                <input type="hidden" name="auto_print" value="0">
                <label class="switch">
                    <input type="checkbox" name="auto_print" value="1" <?= old('auto_print', $restaurant->autoPrint ? '1' : '0') === '1' ? 'checked' : '' ?>>
                    <span class="switch__track"></span><?= e(__('settings.auto_print')) ?>
                </label>
                <p class="small muted"><?= e(__('settings.auto_print_hint')) ?></p>
            </div>
        </div>
        <div class="form-actions"><button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button></div>
    </form>
</div>
