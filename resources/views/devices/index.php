<?php
/** @var list<\App\Modules\Terminals\Domain\Register> $registers */
/** @var list<\App\Modules\Terminals\Domain\Device> $devices */
/** @var \App\Modules\Terminals\Domain\Device|null $current */
$this->extend('layouts/app');
$registerOptions = ['' => __('terminals.no_register')];
foreach ($registers as $register) {
    if ($register->isActive) {
        $registerOptions[(string) $register->id] = $register->name;
    }
}
?>
<?php $this->section('title') ?><?= e(__('nav.devices')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('terminals.title'), 'subtitle' => __('terminals.subtitle')]) ?>

<div class="grid-3">
    <div class="stack">
        <section class="card">
            <div class="card__head"><h2><?= e(__('terminals.devices')) ?></h2></div>
            <?php if ($devices === []): ?>
                <div class="empty"><h3><?= e(__('terminals.no_devices')) ?></h3><p><?= e(__('terminals.no_devices_hint')) ?></p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr>
                            <th><?= e(__('attributes.name')) ?></th>
                            <th><?= e(__('terminals.register')) ?></th>
                            <th><?= e(__('terminals.last_seen')) ?></th>
                            <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($devices as $device): ?>
                            <tr>
                                <td class="cell-title">
                                    <bdi><?= e($device->name) ?></bdi>
                                    <?php if ($current !== null && $current->id === $device->id): ?>
                                        <span class="badge badge--accent"><?= e(__('terminals.this_device')) ?></span>
                                    <?php endif ?>
                                </td>
                                <td><?= $device->registerName !== null ? '<bdi>' . e($device->registerName) . '</bdi>' : '<span class="muted">—</span>' ?></td>
                                <td class="muted"><?= $device->lastSeenAt !== null ? e(local_time($device->lastSeenAt)) : '—' ?></td>
                                <td class="actions">
                                    <form method="post" action="<?= e(url('/devices/' . $device->id . '/revoke')) ?>" data-confirm="<?= e(__('terminals.revoke_confirm')) ?>" data-confirm-label="<?= e(__('terminals.revoke')) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--sm btn--danger" type="submit"><?= e(__('terminals.revoke')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            <?php endif ?>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('terminals.registers')) ?></h2></div>
            <?php if ($registers === []): ?>
                <div class="empty"><h3><?= e(__('terminals.no_registers')) ?></h3><p><?= e(__('terminals.registers_hint')) ?></p></div>
            <?php else: ?>
                <ul class="rows">
                    <?php foreach ($registers as $register): ?>
                        <li>
                            <form class="row-form" method="post" action="<?= e(url('/devices/registers/' . $register->id)) ?>" novalidate>
                                <?= csrf_field() ?>
                                <label class="visually-hidden" for="register-<?= $register->id ?>"><?= e(__('attributes.name')) ?></label>
                                <input class="input" id="register-<?= $register->id ?>" name="name" value="<?= e($register->name) ?>" required maxlength="60">
                                <label class="checkbox"><input type="checkbox" name="is_active" value="1" <?= $register->isActive ? 'checked' : '' ?>> <?= e(__('common.active')) ?></label>
                                <button class="btn btn--sm" type="submit"><?= e(__('common.save')) ?></button>
                            </form>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </section>
    </div>

    <div class="stack">
        <?php if ($current === null): ?>
            <form class="card" method="post" action="<?= e(url('/devices/pair')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="card__head"><h2><?= e(__('terminals.pair_title')) ?></h2></div>
                <div class="card__body form">
                    <p class="muted small"><?= e(__('terminals.pair_hint')) ?></p>
                    <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="60"', 'hint' => __('terminals.name_hint')]) ?>
                    <?= $this->partial('partials/field', ['name' => 'register_id', 'label' => __('terminals.register'), 'type' => 'select', 'options' => $registerOptions, 'value' => '']) ?>
                    <button class="btn btn--primary btn--block" type="submit"><?= e(__('terminals.pair')) ?></button>
                </div>
            </form>
        <?php else: ?>
            <form class="card" method="post" action="<?= e(url('/devices/' . $current->id)) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="card__head"><h2><?= e(__('terminals.this_device')) ?></h2></div>
                <div class="card__body form">
                    <p class="muted small"><?= e(__('terminals.paired_hint')) ?></p>
                    <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $current->name, 'attrs' => 'required maxlength="60"']) ?>
                    <?= $this->partial('partials/field', ['name' => 'register_id', 'label' => __('terminals.register'), 'type' => 'select', 'options' => $registerOptions, 'value' => (string) $current->registerId]) ?>
                    <button class="btn btn--block" type="submit"><?= e(__('common.save')) ?></button>
                </div>
            </form>
        <?php endif ?>

        <form class="card" method="post" action="<?= e(url('/devices/registers')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="card__head"><h2><?= e(__('terminals.add_register')) ?></h2></div>
            <div class="card__body form">
                <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="60"', 'hint' => __('terminals.register_hint')]) ?>
                <button class="btn btn--block" type="submit"><?= e(__('common.add')) ?></button>
            </div>
        </form>
    </div>
</div>
