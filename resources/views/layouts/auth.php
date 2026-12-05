<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= $this->yield('title') ?> · <?= e(config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
</head>
<body data-full-page>
<main class="auth">
    <div class="auth__card">
        <div class="auth__top">
            <span class="brand" aria-label="<?= e(config('app.name')) ?>">
                <span class="brand__mark" aria-hidden="true"><?= icon('receipt') ?></span>
                <span class="brand__name"><?= e(config('app.name')) ?></span>
            </span>
            <form method="post" action="<?= e(url('/locale')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="locale" value="<?= is_rtl() ? 'en' : 'ar' ?>">
                <button class="btn btn--ghost btn--sm" type="submit" lang="<?= is_rtl() ? 'en' : 'ar' ?>"><?= is_rtl() ? 'English' : 'العربية' ?></button>
            </form>
        </div>
        <?= $this->content() ?>
    </div>
</main>
<?= json_script('flash', ['success' => flash('success'), 'error' => flash('error')]) ?>
<?= json_script('i18n', ['js.network_error' => __('js.network_error')]) ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
