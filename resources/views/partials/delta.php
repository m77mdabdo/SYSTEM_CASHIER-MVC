<?php /** @var array{percent: ?float, direction: string} $change */ ?>
<?php if ($change['percent'] !== null): ?>
    <span class="delta delta--<?= e($change['direction']) ?>"><bdi class="ltr"><?= $change['percent'] > 0 ? '+' : '' ?><?= e($change['percent']) ?>%</bdi></span> <?= e($label) ?>
<?php else: ?>
    <?= e($empty ?? '') ?>
<?php endif ?>
