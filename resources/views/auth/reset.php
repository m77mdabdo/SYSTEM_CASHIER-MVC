<?php $this->extend('layouts/auth') ?>
<?php $this->section('title') ?><?= e(__('auth.reset_title')) ?><?php $this->end() ?>
<div class="auth__title">
    <h1><?= e(__('auth.reset_title')) ?></h1>
    <p><?= e(__($valid ? 'auth.reset_subtitle' : 'auth.reset_invalid')) ?></p>
</div>
<?php if ($valid): ?>
    <form class="auth__panel form" method="post" action="<?= e(url('/reset-password/' . $token)) ?>" novalidate>
        <?= csrf_field() ?>
        <?= $this->partial('partials/field', ['name' => 'password', 'label' => __('attributes.password'), 'type' => 'password', 'attrs' => 'required minlength="8" autocomplete="new-password" autofocus dir="ltr"']) ?>
        <?= $this->partial('partials/field', ['name' => 'password_confirmation', 'label' => __('attributes.password_confirmation'), 'type' => 'password', 'attrs' => 'required autocomplete="new-password" dir="ltr"']) ?>
        <button class="btn btn--primary btn--lg btn--block" type="submit"><?= e(__('auth.reset_button')) ?></button>
    </form>
    <p class="auth__foot"><a class="link" href="<?= e(url('/login')) ?>"><?= e(__('auth.back_to_login')) ?></a></p>
<?php else: ?>
    <p class="auth__foot"><a class="btn btn--primary btn--block" href="<?= e(url('/forgot-password')) ?>"><?= e(__('auth.forgot_button')) ?></a></p>
<?php endif ?>
