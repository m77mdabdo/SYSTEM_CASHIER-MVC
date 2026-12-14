<?php $this->extend('layouts/auth') ?>
<?php $this->section('title') ?><?= e(__('auth.login_title')) ?><?php $this->end() ?>
<div class="auth__title">
    <h1><?= e(__('auth.login_title')) ?></h1>
    <p><?= e(__('auth.login_subtitle')) ?></p>
</div>
<form class="auth__panel form" method="post" action="<?= e(url('/login')) ?>" novalidate>
    <?= csrf_field() ?>
    <?= $this->partial('partials/field', ['name' => 'email', 'label' => __('attributes.email'), 'type' => 'email', 'attrs' => 'autocomplete="username" required autofocus inputmode="email" dir="ltr"']) ?>
    <?= $this->partial('partials/field', ['name' => 'password', 'label' => __('attributes.password'), 'type' => 'password', 'attrs' => 'autocomplete="current-password" required dir="ltr"']) ?>
    <button class="btn btn--primary btn--lg btn--block" type="submit"><?= e(__('auth.login_button')) ?></button>
</form>
<p class="auth__foot"><a class="link" href="<?= e(url('/forgot-password')) ?>"><?= e(__('auth.forgot_link')) ?></a></p>
<?php if ($paired): ?>
    <p class="auth__foot"><a class="link" href="<?= e(url('/lock')) ?>"><?= e(__('auth.use_pin')) ?></a></p>
<?php endif ?>
<?php if (config('app.registration', true)): ?>
    <p class="auth__foot"><?= e(__('auth.no_account')) ?> <a class="link" href="<?= e(url('/register')) ?>"><?= e(__('auth.register_link')) ?></a></p>
<?php endif ?>
<?php if (config('app.demo') || config('app.env') !== 'production'): ?>
    <section class="demo-box" aria-labelledby="demo-title">
        <div class="demo-box__head">
            <h2 id="demo-title"><?= e(__('auth.demo_title')) ?></h2>
            <p><?= e(__('auth.demo_hint')) ?></p>
        </div>
        <ul class="demo-box__list">
            <?php foreach (['owner', 'manager', 'cashier', 'kitchen'] as $role): ?>
                <li>
                    <span class="demo-box__role"><?= e(__('roles.' . $role)) ?></span>
                    <bdi class="demo-box__email ltr"><?= e($role) ?>@demo.test</bdi>
                    <button class="btn btn--sm" type="button" data-demo-login="<?= e($role) ?>@demo.test"><?= e(__('auth.demo_enter')) ?></button>
                </li>
            <?php endforeach ?>
        </ul>
        <p class="demo-box__foot">
            <?= e(__('auth.demo_password')) ?> <bdi class="ltr" data-demo-password>Demo@12345</bdi>
            · <?= e(__('auth.pin')) ?> <bdi class="ltr">2468</bdi>
        </p>
        <?php if (config('app.demo')): ?>
            <p class="demo-box__foot"><?= e(__('auth.demo_reset')) ?></p>
        <?php endif ?>
    </section>
<?php endif ?>
