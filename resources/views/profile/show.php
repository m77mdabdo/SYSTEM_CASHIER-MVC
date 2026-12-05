<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('profile.title')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('profile.title'), 'subtitle' => $user->email]) ?>
<div class="card card__body">
    <form method="post" action="<?= e(url('/profile')) ?>" data-full class="form-section" novalidate>
        <?= csrf_field() ?>
        <div class="form-section__intro">
            <h2><?= e(__('profile.preferences')) ?></h2>
            <p><?= e(__('profile.preferences_hint')) ?></p>
        </div>
        <div class="form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $user->name, 'attrs' => 'required maxlength="120"']) ?>
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'locale', 'label' => __('settings.locale'), 'type' => 'select', 'options' => ['ar' => 'العربية', 'en' => 'English'], 'value' => $user->locale ?? app(\App\Core\I18n\Translator::class)->locale()]) ?>
                <?= $this->partial('partials/field', ['name' => 'theme', 'label' => __('profile.theme'), 'type' => 'select', 'options' => ['system' => __('profile.theme_system'), 'light' => __('profile.theme_light'), 'dark' => __('profile.theme_dark')], 'value' => $user->theme]) ?>
            </div>
            <div class="form-actions"><button class="btn btn--primary" type="submit"><?= e(__('common.save')) ?></button></div>
        </div>
    </form>
    <form method="post" action="<?= e(url('/profile/password')) ?>" data-full class="form-section" novalidate>
        <?= csrf_field() ?>
        <div class="form-section__intro">
            <h2><?= e(__('profile.password')) ?></h2>
            <p><?= e(__('profile.password_hint')) ?></p>
        </div>
        <div class="form">
            <?= $this->partial('partials/field', ['name' => 'current_password', 'label' => __('profile.current_password'), 'type' => 'password', 'attrs' => 'required autocomplete="current-password" dir="ltr"']) ?>
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'password', 'label' => __('profile.new_password'), 'type' => 'password', 'attrs' => 'required minlength="8" autocomplete="new-password" dir="ltr"']) ?>
                <?= $this->partial('partials/field', ['name' => 'password_confirmation', 'label' => __('attributes.password_confirmation'), 'type' => 'password', 'attrs' => 'required autocomplete="new-password" dir="ltr"']) ?>
            </div>
            <div class="form-actions"><button class="btn" type="submit"><?= e(__('profile.change_password')) ?></button></div>
        </div>
    </form>
    <form method="post" action="<?= e(url('/profile/pin')) ?>" data-full class="form-section" novalidate>
        <?= csrf_field() ?>
        <div class="form-section__intro">
            <h2><?= e(__('profile.pin')) ?></h2>
            <p><?= e(__($hasPin ? 'profile.pin_hint_set' : 'profile.pin_hint')) ?></p>
        </div>
        <div class="form">
            <?= $this->partial('partials/field', ['name' => 'pin_password', 'label' => __('profile.current_password'), 'type' => 'password', 'attrs' => 'required autocomplete="current-password" dir="ltr"']) ?>
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'pin', 'label' => __('profile.new_pin'), 'type' => 'password', 'attrs' => 'required inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off" dir="ltr"']) ?>
                <?= $this->partial('partials/field', ['name' => 'pin_confirmation', 'label' => __('profile.confirm_pin'), 'type' => 'password', 'attrs' => 'required inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off" dir="ltr"']) ?>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit"><?= e(__($hasPin ? 'profile.change_pin' : 'profile.set_pin')) ?></button>
                <?php if ($hasPin): ?>
                    <button class="btn btn--ghost" type="submit" form="remove-pin"><?= e(__('profile.remove_pin')) ?></button>
                <?php endif ?>
            </div>
        </div>
    </form>
    <?php if ($hasPin): ?>
        <form method="post" action="<?= e(url('/profile/pin/delete')) ?>" id="remove-pin" data-full hidden><?= csrf_field() ?></form>
    <?php endif ?>
</div>
