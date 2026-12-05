<?php
/** @var \App\Modules\Terminals\Domain\Device $device */
/** @var \App\Modules\Tenancy\Domain\Restaurant $restaurant */
/** @var list<\App\Modules\Users\Domain\User> $staff */
$this->extend('layouts/auth');
$current = null;
foreach ($staff as $member) {
    if ($member->id === $selected) {
        $current = $member;
    }
}
?>
<?php $this->section('title') ?><?= e(__('auth.lock_title')) ?><?php $this->end() ?>
<div class="auth__title">
    <h1><?= e($restaurant->name) ?></h1>
    <p><bdi><?= e($device->name) ?></bdi><?php if ($device->registerName !== null): ?> · <bdi><?= e($device->registerName) ?></bdi><?php endif ?></p>
</div>

<?php if ($current === null): ?>
    <?php if ($staff === []): ?>
        <div class="auth__panel empty-note"><?= e(__('auth.lock_no_staff')) ?></div>
    <?php else: ?>
        <ul class="staff-pick" aria-label="<?= e(__('auth.lock_pick')) ?>">
            <?php foreach ($staff as $member): ?>
                <li>
                    <a class="staff-pick__item" href="<?= e(url('/lock?user=' . $member->id)) ?>">
                        <span class="avatar avatar--lg" aria-hidden="true"><?= e($member->initials()) ?></span>
                        <span class="staff-pick__name"><bdi><?= e($member->name) ?></bdi></span>
                        <span class="staff-pick__role"><?= e(__('roles.' . $member->role->value)) ?></span>
                    </a>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
<?php else: ?>
    <form class="auth__panel pin-pad" method="post" action="<?= e(url('/lock')) ?>" data-pin-pad novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= e((string) $current->id) ?>">
        <div class="pin-pad__who">
            <span class="avatar avatar--lg" aria-hidden="true"><?= e($current->initials()) ?></span>
            <div>
                <div class="who__name"><bdi><?= e($current->name) ?></bdi></div>
                <a class="link small" href="<?= e(url('/lock')) ?>"><?= e(__('auth.lock_not_you')) ?></a>
            </div>
        </div>
        <?= $this->partial('partials/field', ['name' => 'pin', 'label' => __('auth.pin'), 'type' => 'password', 'attrs' => 'required autofocus inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off" dir="ltr"']) ?>
        <div class="pin-pad__keys" dir="ltr">
            <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $digit): ?>
                <button class="pin-pad__key" type="button" data-key="<?= $digit ?>"><?= $digit ?></button>
            <?php endforeach ?>
            <button class="pin-pad__key pin-pad__key--muted" type="button" data-key="back" aria-label="<?= e(__('auth.pin_backspace')) ?>"><?= icon('delete') ?></button>
            <button class="pin-pad__key" type="button" data-key="0">0</button>
            <button class="pin-pad__key pin-pad__key--go" type="submit" aria-label="<?= e(__('auth.login_button')) ?>"><?= icon('check') ?></button>
        </div>
    </form>
<?php endif ?>
<p class="auth__foot"><a class="link" href="<?= e(url('/login')) ?>"><?= e(__('auth.lock_use_password')) ?></a></p>
