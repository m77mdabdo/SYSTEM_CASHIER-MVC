<?php
$this->extend('layouts/app');
$editing = $user !== null;
$roleOptions = [];
foreach ($roles as $role) {
    $roleOptions[$role->value] = __('roles.' . $role->value) . ' — ' . __('staff.role_hint_' . $role->value);
}
?>
<?php $this->section('title') ?><?= e(__($editing ? 'staff.edit' : 'staff.add')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __($editing ? 'staff.edit' : 'staff.add'), 'subtitle' => $editing ? $user->name : __('staff.add_subtitle')]) ?>
<form class="card" method="post" action="<?= e(url($editing ? '/staff/' . $user->id : '/staff')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="card__body form">
        <div class="form-grid">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $user?->name, 'attrs' => 'required maxlength="120"']) ?>
            <?= $this->partial('partials/field', ['name' => 'email', 'label' => __('attributes.email'), 'type' => 'email', 'value' => $user?->email, 'attrs' => 'required autocomplete="off"']) ?>
            <?= $this->partial('partials/field', ['name' => 'role', 'label' => __('attributes.role'), 'type' => 'select', 'options' => $roleOptions, 'value' => $user?->role->value ?? 'cashier']) ?>
            <?= $this->partial('partials/field', [
                'name' => 'password', 'label' => __('attributes.password'), 'type' => 'password',
                'attrs' => ($editing ? '' : 'required ') . 'minlength="8" autocomplete="new-password"',
                'hint' => $editing ? __('staff.password_keep') : __('staff.password_hint'),
            ]) ?>
        </div>
        <?php if ($editing): ?>
            <input type="hidden" name="is_active" value="0">
            <label class="switch">
                <input type="checkbox" name="is_active" value="1" <?= old('is_active', $user->isActive ? '1' : '0') === '1' ? 'checked' : '' ?>>
                <span class="switch__track"></span><?= e(__('staff.can_sign_in')) ?>
            </label>
            <?php if (error('role')): ?><p class="field__error"><?= e(error('role')) ?></p><?php endif ?>
        <?php endif ?>
    </div>
    <div class="card__foot form-actions">
        <a class="btn" href="<?= e(url('/staff')) ?>"><?= e(__('common.cancel')) ?></a>
        <button class="btn btn--primary" type="submit"><?= e(__($editing ? 'common.save_changes' : 'staff.add')) ?></button>
    </div>
</form>
