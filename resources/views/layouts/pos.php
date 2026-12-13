<?php
/**
 * Full-screen layout for the counter: no back-office sidebar, a slim top bar
 * with the register, shift, clock, current user and the lock button.
 *
 * @var \App\Modules\Tenancy\Domain\Restaurant $restaurant
 */
$user = auth();
$jsData = [];
foreach (['js.network_error', 'js.confirm_title', 'js.confirm', 'js.cancel', 'js.reason', 'js.saved'] as $key) {
    $jsData[$key] = __($key);
}
?>
<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" data-theme="<?= e(theme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(__('nav.pos')) ?> · <?= e($restaurant->name) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?php if (brand_css_url() !== null): ?><link rel="stylesheet" href="<?= e(brand_css_url()) ?>"><?php endif ?>
    <link rel="stylesheet" href="<?= e(asset('css/pos.css')) ?>">
    <link rel="icon" href="<?= e(brand_logo_url() ?? asset('img/favicon.svg')) ?>">
</head>
<body class="pos-body" data-full-page>
<?php
// The icon sprite inline: icons drawn by the POS script keep working without a connection.
$sprite = (string) @file_get_contents(app()->basePath . '/public/assets/img/icons.svg');
echo preg_replace('/^<svg [^>]*>/', '<svg xmlns="http://www.w3.org/2000/svg" class="sprite" aria-hidden="true" focusable="false">', $sprite, 1);
?>
<header class="pbar">
    <div class="pbar__brand">
        <?php if (brand_logo_url() !== null): ?>
            <img class="pbar__logo" src="<?= e(brand_logo_url()) ?>" alt="">
        <?php else: ?>
            <span class="pbar__mark" aria-hidden="true"><?= e($restaurant->initials()) ?></span>
        <?php endif ?>
        <span class="pbar__name"><?= e($restaurant->name) ?></span>
    </div>
    <nav class="pbar__tabs" role="tablist" aria-label="<?= e(__('pos.views')) ?>">
        <button type="button" role="tab" class="pbar__tab" data-view="order" aria-selected="true"><?= icon('receipt', 'icon--sm') ?><span><?= e(__('pos.view_order')) ?></span></button>
        <button type="button" role="tab" class="pbar__tab" data-view="tables" aria-selected="false"><?= icon('armchair', 'icon--sm') ?><span><?= e(__('pos.view_tables')) ?></span><span class="pbar__count" data-count="tables" hidden></span></button>
        <button type="button" role="tab" class="pbar__tab" data-view="tickets" aria-selected="false"><?= icon('clock', 'icon--sm') ?><span><?= e(__('pos.view_tickets')) ?></span><span class="pbar__count" data-count="tickets" hidden></span></button>
    </nav>
    <div class="pbar__end">
        <?= $this->yield('status') ?>
        <time class="pbar__clock num" id="pos-clock" aria-live="off"></time>
        <details class="pbar__menu">
            <summary class="pbar__user">
                <span class="avatar" aria-hidden="true"><?= e($user?->initials() ?? '') ?></span>
                <span class="pbar__user-name"><?= e($user?->name ?? '') ?></span>
            </summary>
            <div class="pbar__dropdown">
                <a href="<?= e(url('/orders')) ?>" data-full><?= icon('receipt', 'icon--sm') ?><?= e(__('nav.orders')) ?></a>
                <?php if (can('kitchen.view')): ?><a href="<?= e(url('/kitchen')) ?>" data-full><?= icon('chef-hat', 'icon--sm') ?><?= e(__('nav.kitchen')) ?></a><?php endif ?>
                <a href="<?= e(url('/shift')) ?>" data-full><?= icon('wallet', 'icon--sm') ?><?= e(__('shifts.title')) ?></a>
                <button type="button" id="pos-printer"><?= icon('printer', 'icon--sm') ?><span><?= e(__('pos.printer_title')) ?> · <span id="pos-printer-status"></span></span></button>
                <?php if (can('dashboard.view')): ?><a href="<?= e(url('/dashboard')) ?>" data-full><?= icon('layout-dashboard', 'icon--sm') ?><?= e(__('pos.back_office')) ?></a><?php endif ?>
                <form method="post" action="<?= e(url('/locale')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="locale" value="<?= is_rtl() ? 'en' : 'ar' ?>">
                    <button type="submit" lang="<?= is_rtl() ? 'en' : 'ar' ?>"><?= icon('languages', 'icon--sm') ?><?= is_rtl() ? 'English' : 'العربية' ?></button>
                </form>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit"><?= icon('log-out', 'icon--sm icon--flip') ?><?= e(__('nav.logout')) ?></button>
                </form>
            </div>
        </details>
        <form method="post" action="<?= e(url('/lock/now')) ?>">
            <?= csrf_field() ?>
            <button class="pbar__lock" type="submit" title="<?= e(__('nav.lock')) ?>" aria-label="<?= e(__('nav.lock')) ?>"><?= icon('lock') ?></button>
        </form>
    </div>
</header>
<?= $this->content() ?>
<?= json_script('flash', ['success' => flash('success'), 'error' => flash('error')]) ?>
<?= json_script('i18n', $jsData + ($jsStrings ?? [])) ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/vendor/qrcode.js')) ?>" defer></script>
<script src="<?= e(asset('js/escpos.js')) ?>" defer></script>
<script src="<?= e(asset('js/pos.js')) ?>" defer></script>
</body>
</html>
