<?php $this->extend('layouts/auth') ?>
<?php $this->section('title') ?><?= e(__('auth.login_title')) ?><?php $this->end() ?>
<div>
    <h1><?= e(__('auth.login_title')) ?></h1>
    <p class="muted"><?= e(__('auth.login_subtitle')) ?></p>
</div>
<form class="form" method="post" action="<?= e(url('/login')) ?>" novalidate>
    <?= csrf_field() ?>
    <?= $this->partial('partials/field', ['name' => 'email', 'label' => __('attributes.email'), 'type' => 'email', 'attrs' => 'autocomplete="username" required autofocus inputmode="email"']) ?>
    <?= $this->partial('partials/field', ['name' => 'password', 'label' => __('attributes.password'), 'type' => 'password', 'attrs' => 'autocomplete="current-password" required']) ?>
    <button class="btn btn--primary btn--lg btn--block" type="submit"><?= e(__('auth.login_button')) ?></button>
</form>
<p class="muted small"><?= e(__('auth.no_account')) ?> <a class="cell-title" href="<?= e(url('/register')) ?>"><?= e(__('auth.register_link')) ?></a></p>
<?php if (config('app.env') !== 'production'): ?>
    <div class="demo-box">
        <strong><?= e(__('auth.demo_title')) ?></strong><br>
        <span class="ltr">owner@demo.test · manager@demo.test · cashier@demo.test · kitchen@demo.test</span><br>
        <?= e(__('auth.demo_password')) ?> <span class="ltr">Demo@12345</span>
    </div>
<?php endif ?>
