<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('nav.staff')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('staff.title'),
    'subtitle' => __('staff.subtitle'),
    'actions' => '<a class="btn btn--primary" href="' . e(url('/staff/create')) . '">' . icon('plus') . e(__('staff.add')) . '</a>',
]) ?>
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= e(__('attributes.name')) ?></th>
                <th><?= e(__('attributes.role')) ?></th>
                <th><?= e(__('staff.status')) ?></th>
                <th><?= e(__('staff.last_login')) ?></th>
                <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td>
                        <div class="row">
                            <span class="avatar" aria-hidden="true"><?= e(mb_substr($user->name, 0, 1)) ?></span>
                            <span>
                                <span class="cell-title"><?= e($user->name) ?></span><?= $user->id === $actor->id ? ' <span class="badge badge--plain badge--muted">' . e(__('staff.you')) . '</span>' : '' ?><br>
                                <span class="cell-sub ltr"><?= e($user->email) ?></span>
                            </span>
                        </div>
                    </td>
                    <td><?= e(__('roles.' . $user->role->value)) ?></td>
                    <td><span class="badge <?= $user->isActive ? 'badge--success' : 'badge--muted' ?>"><?= e(__($user->isActive ? 'common.active' : 'common.inactive')) ?></span></td>
                    <td class="muted num"><?= $user->lastLoginAt ? e(local_time($user->lastLoginAt)) : e(__('common.none')) ?></td>
                    <td class="actions">
                        <?php if ($policy->manage($actor, $user)): ?>
                            <a class="btn btn--sm" href="<?= e(url('/staff/' . $user->id . '/edit')) ?>"><?= icon('pencil', 'icon--sm') ?><?= e(__('common.edit')) ?></a>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
