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
<?php if (config('app.env') !== 'production'): ?>
    <div class="demo-box">
        <?= e(__('auth.demo_title')) ?>:
        <bdi class="ltr">owner@demo.test · cashier@demo.test · kitchen@demo.test</bdi> — <?= e(__('auth.demo_password')) ?> <bdi class="ltr">Demo@12345</bdi> · <?= e(__('auth.pin')) ?> <bdi class="ltr">2468</bdi>
    </div>
<?php endif ?>
