<?php $this->extend('layouts/auth') ?>
<?php $this->section('title') ?><?= e(__('auth.register_title')) ?><?php $this->end() ?>
<div>
    <h1><?= e(__('auth.register_title')) ?></h1>
    <p class="muted"><?= e(__('auth.register_subtitle')) ?></p>
</div>
<form class="form" method="post" action="<?= e(url('/register')) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="locale" value="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>">
    <?= $this->partial('partials/field', ['name' => 'restaurant_name', 'label' => __('attributes.restaurant_name'), 'attrs' => 'required autofocus maxlength="120"']) ?>
    <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.your_name'), 'attrs' => 'required maxlength="120" autocomplete="name"']) ?>
    <?= $this->partial('partials/field', ['name' => 'email', 'label' => __('attributes.email'), 'type' => 'email', 'attrs' => 'required autocomplete="email" inputmode="email"']) ?>
    <div class="form-grid">
        <?= $this->partial('partials/field', ['name' => 'password', 'label' => __('attributes.password'), 'type' => 'password', 'attrs' => 'required minlength="8" autocomplete="new-password"']) ?>
        <?= $this->partial('partials/field', ['name' => 'password_confirmation', 'label' => __('attributes.password_confirmation'), 'type' => 'password', 'attrs' => 'required autocomplete="new-password"']) ?>
    </div>
    <button class="btn btn--accent btn--lg btn--block" type="submit"><?= e(__('auth.register_button')) ?></button>
</form>
<p class="muted small"><?= e(__('auth.have_account')) ?> <a class="cell-title" href="<?= e(url('/login')) ?>"><?= e(__('auth.login_link')) ?></a></p>
