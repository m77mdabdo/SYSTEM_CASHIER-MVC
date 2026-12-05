<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('nav.audit')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('audit.title'), 'subtitle' => __('audit.subtitle')]) ?>
<div class="card">
    <?php if ($page->items === []): ?>
        <div class="empty"><?= icon('shield-check') ?><h3><?= e(__('audit.empty')) ?></h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('audit.when')) ?></th>
                    <th><?= e(__('audit.who')) ?></th>
                    <th><?= e(__('audit.action')) ?></th>
                    <th><?= e(__('audit.details')) ?></th>
                    <th><?= e(__('audit.ip')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($page->items as $row): ?>
                    <?php $meta = $row['meta'] ? (array) json_decode((string) $row['meta'], true) : []; ?>
                    <tr>
                        <td class="num muted"><?= e(local_time($row['created_at'])) ?></td>
                        <td class="cell-title"><?= e($row['user_name'] ?? __('common.none')) ?></td>
                        <td><?= e(__('audit.action_' . str_replace('.', '_', $row['action']))) ?> <span class="cell-sub">#<?= e($row['subject_id']) ?></span></td>
                        <td class="small">
                            <?php foreach ($meta as $key => $value): ?>
                                <span class="badge badge--plain badge--muted"><?= e($key) ?>: <?= e(is_scalar($value) ? $value : json_encode($value)) ?></span>
                            <?php endforeach ?>
                        </td>
                        <td class="num muted small"><?= e($row['ip'] ?? '') ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', ['page' => $page, 'path' => '/audit']) ?>
    <?php endif ?>
</div>
