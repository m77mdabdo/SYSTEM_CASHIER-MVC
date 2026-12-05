<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= $this->yield('title') ?> · <?= e(config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
</head>
<body>
<div class="auth">
    <section class="auth__aside">
        <div class="brand">
            <span class="brand__mark" aria-hidden="true"><?= icon('flame') ?></span>
            <span class="brand__name"><?= e(config('app.name')) ?></span>
        </div>
        <div class="auth__pitch">
            <h2><?= e(__('auth.pitch_title')) ?></h2>
            <p><?= e(__('auth.pitch_body')) ?></p>
        </div>
        <ul class="auth__points">
            <li><?= icon('monitor') ?><?= e(__('auth.point_pos')) ?></li>
            <li><?= icon('chef-hat') ?><?= e(__('auth.point_kitchen')) ?></li>
            <li><?= icon('chart-column') ?><?= e(__('auth.point_reports')) ?></li>
        </ul>
    </section>
    <main class="auth__panel">
        <div class="auth__form">
            <div class="auth__switch">
                <span class="brand__mark" aria-hidden="true"><?= icon('flame') ?></span>
                <form method="post" action="<?= e(url('/locale')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="locale" value="<?= is_rtl() ? 'en' : 'ar' ?>">
                    <button class="btn btn--ghost btn--sm" type="submit"><?= icon('languages', 'icon--sm') ?><?= is_rtl() ? 'English' : 'العربية' ?></button>
                </form>
            </div>
            <?= $this->content() ?>
        </div>
    </main>
</div>
<?= json_script('flash', ['success' => flash('success'), 'error' => flash('error')]) ?>
<?= json_script('i18n', ['js.network_error' => __('js.network_error')]) ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
