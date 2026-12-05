<?php /** @var list<\App\Modules\Shifts\Domain\CashMovement> $movements */ ?>
<div class="table-wrap">
    <table class="table">
        <thead><tr>
            <th><?= e(__('shifts.time')) ?></th>
            <th><?= e(__('shifts.reason')) ?></th>
            <th><?= e(__('shifts.by')) ?></th>
            <th class="num"><?= e(__('shifts.amount')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($movements as $movement): ?>
            <tr>
                <td class="num muted"><?= e(local_time($movement->createdAt, 'H:i')) ?></td>
                <td><bdi><?= e($movement->reason) ?></bdi></td>
                <td class="muted"><bdi><?= e($movement->userName) ?></bdi></td>
                <td class="num"><bdi dir="ltr"><?= $movement->isIn() ? '+' : '−' ?><?= e(money($movement->amountMinor, false)) ?></bdi></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
