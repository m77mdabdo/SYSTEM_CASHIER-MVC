<?php
/** @var \App\Core\View\View $this */
$user = auth();
$nav = [
    ['label' => null, 'items' => [
        ['/dashboard', 'layout-dashboard', 'nav.dashboard', 'dashboard.view'],
        ['/pos', 'monitor', 'nav.pos', 'pos.use'],
        ['/orders', 'receipt', 'nav.orders', 'orders.view'],
        ['/kitchen', 'chef-hat', 'nav.kitchen', 'kitchen.view'],
    ]],
    ['label' => 'nav.group_menu', 'items' => [
        ['/catalog/items', 'utensils', 'nav.items', 'catalog.manage'],
        ['/catalog/categories', 'layers', 'nav.categories', 'catalog.manage'],
        ['/tables', 'armchair', 'nav.tables', 'tables.manage'],
    ]],
    ['label' => 'nav.group_business', 'items' => [
        ['/reports', 'chart-column', 'nav.reports', 'reports.view'],
        ['/staff', 'users', 'nav.staff', 'users.manage'],
        ['/settings', 'settings', 'nav.settings', 'settings.manage'],
        ['/audit', 'shield-check', 'nav.audit', 'audit.view'],
    ]],
];
?>
<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="color-scheme" content="light">
    <title><?= $this->yield('title') ?> · <?= e(tenant()->hasRestaurant() ? tenant()->restaurant()->name : config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?= $this->yield('styles') ?>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
</head>
<body class="<?= e($this->yield('body_class')) ?>">
<div class="shell">
    <aside class="sidebar" aria-label="<?= e(__('nav.main')) ?>">
        <a class="brand" href="<?= e(url('/')) ?>">
            <span class="brand__mark" aria-hidden="true"><?= icon('flame') ?></span>
            <span>
                <span class="brand__name"><?= e(config('app.name')) ?></span><br>
                <span class="brand__tenant"><?= e(tenant()->hasRestaurant() ? tenant()->restaurant()->name : '') ?></span>
            </span>
        </a>
        <nav class="nav">
            <?php foreach ($nav as $group): ?>
                <?php $visible = array_filter($group['items'], static fn (array $i): bool => can($i[3])) ?>
                <?php if ($visible === []) continue ?>
                <?php if ($group['label'] !== null): ?><p class="nav__label"><?= e(__($group['label'])) ?></p><?php endif ?>
                <?php foreach ($visible as [$href, $iconName, $label]): ?>
                    <a class="nav__link <?= active($href) ?>" href="<?= e(url($href)) ?>" <?= active($href) ? 'aria-current="page"' : '' ?>>
                        <?= icon($iconName) ?><span><?= e(__($label)) ?></span>
                    </a>
                <?php endforeach ?>
            <?php endforeach ?>
        </nav>
        <?php if ($user !== null): ?>
            <div class="sidebar__foot">
                <div class="who">
                    <span class="avatar" aria-hidden="true"><?= e(mb_substr($user->name, 0, 1)) ?></span>
                    <span class="grow">
                        <span class="who__name"><?= e($user->name) ?></span><br>
                        <span class="who__role"><?= e(__('roles.' . $user->role->value)) ?></span>
                    </span>
                    <form method="post" action="<?= e(url('/logout')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--ghost btn--icon btn--sm" type="submit" title="<?= e(__('nav.logout')) ?>" aria-label="<?= e(__('nav.logout')) ?>"><?= icon('log-out', 'icon--flip') ?></button>
                    </form>
                </div>
            </div>
        <?php endif ?>
    </aside>

    <div class="main">
        <header class="topbar">
            <button class="btn btn--ghost btn--icon menu-toggle" type="button" data-toggle-sidebar aria-label="<?= e(__('nav.menu')) ?>"><?= icon('menu') ?></button>
            <div class="topbar__title"><?= $this->yield('title') ?></div>
            <div class="topbar__actions">
                <?= $this->yield('actions') ?>
                <form method="post" action="<?= e(url('/locale')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="locale" value="<?= is_rtl() ? 'en' : 'ar' ?>">
                    <button class="btn btn--ghost btn--sm" type="submit" lang="<?= is_rtl() ? 'en' : 'ar' ?>"><?= icon('languages', 'icon--sm') ?><?= is_rtl() ? 'English' : 'العربية' ?></button>
                </form>
            </div>
        </header>
        <main class="content <?= e($this->yield('content_class')) ?>" id="main">
            <?= $this->content() ?>
        </main>
    </div>
</div>
<?= json_script('i18n', (static function (): array {
    $keys = ['js.network_error', 'js.confirm_title', 'js.confirm', 'js.cancel', 'js.reason', 'js.saved'];
    $out = [];
    foreach ($keys as $key) {
        $out[$key] = __($key);
    }
    return $out;
})() + (isset($jsStrings) ? $jsStrings : [])) ?>
<?= json_script('flash', ['success' => flash('success'), 'error' => flash('error')]) ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?= $this->yield('scripts') ?>
</body>
</html>
