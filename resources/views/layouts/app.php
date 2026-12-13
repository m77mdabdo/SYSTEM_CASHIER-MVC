<?php
/** @var \App\Core\View\View $this */
$user = auth();
$restaurant = tenant()->hasRestaurant() ? tenant()->restaurant() : null;
$nav = [
    ['label' => null, 'items' => [
        ['/dashboard', 'layout-dashboard', 'nav.dashboard', 'dashboard.view', false],
        ['/pos', 'monitor', 'nav.pos', 'pos.use', true],
        ['/orders', 'receipt', 'nav.orders', 'orders.view', false],
        ['/kitchen', 'chef-hat', 'nav.kitchen', 'kitchen.view', true],
    ]],
    ['label' => 'nav.group_menu', 'items' => [
        ['/catalog/items', 'utensils', 'nav.items', 'catalog.manage', false],
        ['/catalog/categories', 'layers', 'nav.categories', 'catalog.manage', false],
        ['/catalog/modifiers', 'list-plus', 'nav.modifiers', 'catalog.manage', false],
        ['/catalog/stations', 'flame', 'nav.stations', 'catalog.manage', false],
        ['/inventory', 'package', 'nav.inventory', 'inventory.manage', false],
        ['/tables', 'armchair', 'nav.tables', 'tables.manage', false],
    ]],
    ['label' => 'nav.group_business', 'items' => [
        ['/customers', 'user', 'nav.customers', 'customers.manage', false],
        ['/reports', 'chart-column', 'nav.reports', 'reports.view', false],
        ['/shifts', 'wallet', 'nav.shifts', 'reports.view', false],
        ['/staff', 'users', 'nav.staff', 'users.manage', false],
        ['/devices', 'tablet', 'nav.devices', 'devices.manage', false],
        ['/settings', 'settings', 'nav.settings', 'settings.manage', false],
        ['/audit', 'shield-check', 'nav.audit', 'audit.view', false],
    ]],
];
$jsKeys = ['js.network_error', 'js.confirm_title', 'js.confirm', 'js.cancel', 'js.reason', 'js.saved'];
$jsData = [];
foreach ($jsKeys as $key) {
    $jsData[$key] = __($key);
}
?>
<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" data-theme="<?= e(theme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= $this->yield('title') ?> · <?= e($restaurant?->name ?? config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?php if (brand_css_url() !== null): ?><link rel="stylesheet" href="<?= e(brand_css_url()) ?>"><?php endif ?>
    <?= $this->yield('styles') ?>
    <link rel="icon" href="<?= e(brand_logo_url() ?? asset('img/favicon.svg')) ?>">
</head>
<body class="<?= e($this->yield('body_class')) ?>" <?= $this->hasSection('full_page') ? 'data-full-page' : '' ?>>
<div class="nav-progress" aria-hidden="true"></div>
<div class="shell">
    <aside class="sidebar" aria-label="<?= e(__('nav.main')) ?>">
        <a class="brand" href="<?= e(url('/')) ?>">
            <?php if (brand_logo_url() !== null): ?>
                <img class="brand__logo" src="<?= e(brand_logo_url()) ?>" alt="">
            <?php else: ?>
                <span class="brand__mark" aria-hidden="true"><?= e($restaurant?->initials() ?? 'P') ?></span>
            <?php endif ?>
            <span class="brand__text">
                <span class="brand__name"><?= e($restaurant?->name ?? config('app.name')) ?></span>
                <span class="brand__sub"><?= e(config('app.name')) ?></span>
            </span>
        </a>
        <nav class="nav" data-nav>
            <?php foreach ($nav as $group): ?>
                <?php $visible = array_filter($group['items'], static fn (array $i): bool => can($i[3])) ?>
                <?php if ($visible === []) continue ?>
                <?php if ($group['label'] !== null): ?><p class="nav__label"><?= e(__($group['label'])) ?></p><?php endif ?>
                <?php foreach ($visible as [$href, $iconName, $label, , $fullPage]): ?>
                    <a class="nav__link <?= active($href) ?>" href="<?= e(url($href)) ?>" <?= active($href) ? 'aria-current="page"' : '' ?> <?= $fullPage ? 'data-full' : '' ?>>
                        <?= icon($iconName) ?><span><?= e(__($label)) ?></span>
                    </a>
                <?php endforeach ?>
            <?php endforeach ?>
        </nav>
        <?php if ($user !== null): ?>
            <div class="sidebar__foot">
                <a class="who" href="<?= e(url('/profile')) ?>">
                    <span class="avatar" aria-hidden="true"><?= e($user->initials()) ?></span>
                    <span class="grow">
                        <span class="who__name"><?= e($user->name) ?></span><br>
                        <span class="who__role"><?= e(__('roles.' . $user->role->value)) ?></span>
                    </span>
                </a>
                <?php if (app(\App\Core\Http\Request::class)->cookie(\App\Modules\Terminals\Services\TerminalService::COOKIE) !== null): ?>
                    <form method="post" action="<?= e(url('/lock/now')) ?>" data-full>
                        <?= csrf_field() ?>
                        <button class="nav__link" type="submit"><?= icon('lock') ?><span><?= e(__('nav.lock')) ?></span></button>
                    </form>
                <?php endif ?>
                <form method="post" action="<?= e(url('/logout')) ?>" data-full>
                    <?= csrf_field() ?>
                    <button class="nav__link" type="submit"><?= icon('log-out', 'icon--flip') ?><span><?= e(__('nav.logout')) ?></span></button>
                </form>
            </div>
        <?php endif ?>
    </aside>

    <div class="main" data-main>
        <header class="topbar">
            <button class="btn btn--ghost btn--icon menu-toggle" type="button" data-toggle-sidebar aria-label="<?= e(__('nav.menu')) ?>"><?= icon('menu') ?></button>
            <div class="topbar__title"><?= $this->yield('title') ?></div>
            <div class="topbar__actions">
                <?= $this->yield('actions') ?>
                <form method="post" action="<?= e(url('/locale')) ?>" data-full>
                    <?= csrf_field() ?>
                    <input type="hidden" name="locale" value="<?= is_rtl() ? 'en' : 'ar' ?>">
                    <button class="btn btn--ghost btn--sm" type="submit" lang="<?= is_rtl() ? 'en' : 'ar' ?>"><?= is_rtl() ? 'English' : 'العربية' ?></button>
                </form>
            </div>
        </header>
        <main class="content <?= e($this->yield('content_class')) ?>" id="main">
            <?= $this->content() ?>
        </main>
        <?= json_script('flash', ['success' => flash('success'), 'error' => flash('error')]) ?>
    </div>
</div>
<?= json_script('i18n', $jsData + ($jsStrings ?? [])) ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?= $this->yield('scripts') ?>
</body>
</html>
