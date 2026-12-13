<?php $this->extend('layouts/auth') ?>
<?php $this->section('title') ?><?= e(__('auth.forgot_title')) ?><?php $this->end() ?>
<div class="auth__title">
    <h1><?= e(__('auth.forgot_title')) ?></h1>
    <p><?= e(__('auth.forgot_subtitle')) ?></p>
</div>
<form class="auth__panel form" method="post" action="<?= e(url('/forgot-password')) ?>" novalidate>
    <?= csrf_field() ?>
    <?= $this->partial('partials/field', ['name' => 'email', 'label' => __('attributes.email'), 'type' => 'email', 'attrs' => 'autocomplete="username" required autofocus inputmode="email" dir="ltr"']) ?>
    <button class="btn btn--primary btn--lg btn--block" type="submit"><?= e(__('auth.forgot_button')) ?></button>
</form>
<p class="auth__foot"><a class="link" href="<?= e(url('/login')) ?>"><?= e(__('auth.back_to_login')) ?></a></p>
