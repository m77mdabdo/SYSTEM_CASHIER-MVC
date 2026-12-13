<?php
/** @var \App\Core\Support\Paginator<\App\Modules\Customers\Domain\Customer> $page */
$this->extend('layouts/app');
?>
<?php $this->section('title') ?><?= e(__('customers.title')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('customers.title'), 'subtitle' => __('customers.subtitle')]) ?>
<div class="card">
    <form class="card__head filters" method="get" action="<?= e(url('/customers')) ?>" role="search">
        <div class="field grow">
            <label class="visually-hidden" for="q"><?= e(__('common.search')) ?></label>
            <input class="input" id="q" type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('customers.search_placeholder')) ?>">
        </div>
        <button class="btn" type="submit"><?= e(__('common.search')) ?></button>
    </form>
    <?php if ($page->items === []): ?>
        <div class="empty"><?= icon('user') ?><h3><?= e(__($search !== '' ? 'customers.no_results' : 'customers.empty')) ?></h3><?php if ($search === ''): ?><p><?= e(__('customers.empty_hint')) ?></p><?php endif ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('customers.customer')) ?></th>
                    <th class="num"><?= e(__('customers.visits')) ?></th>
                    <th class="num"><?= e(__('customers.spent')) ?></th>
                    <th class="num"><?= e(__('customers.last_visit')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($page->items as $customer): ?>
                    <tr>
                        <td>
                            <a class="cell-title link" href="<?= e(url('/customers/' . $customer->id)) ?>"><?= e($customer->name ?? __('customers.no_name')) ?></a><br>
                            <bdi class="cell-sub ltr"><?= e($customer->phone) ?></bdi>
                        </td>
                        <td class="num"><?= e(number_format($customer->visits)) ?></td>
                        <td class="num cell-title"><?= e(money($customer->spentMinor)) ?></td>
                        <td class="num muted"><?= $customer->lastVisit !== null ? e(local_time($customer->lastVisit, 'Y-m-d')) : '—' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', ['page' => $page, 'path' => '/customers', 'query' => array_filter(['q' => $search])]) ?>
    <?php endif ?>
</div>
