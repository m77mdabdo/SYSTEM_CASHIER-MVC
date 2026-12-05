<?php $tone = ['pending' => 'info', 'preparing' => 'warn', 'ready' => 'ok', 'completed' => '', 'cancelled' => 'danger'][$status->value] ?? ''; ?>
<span class="badge <?= $tone !== '' ? 'badge--' . $tone : '' ?>"><?= e(__('orders.status_' . $status->value)) ?></span>
