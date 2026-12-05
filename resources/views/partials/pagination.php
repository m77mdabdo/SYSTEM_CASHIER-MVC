<?php /** @var \App\Core\Support\Paginator $page */ ?>
<?php if ($page->total > 0): ?>
<nav class="pagination" aria-label="pagination">
    <span><?= e(__('common.showing', ['from' => $page->from(), 'to' => $page->to(), 'total' => $page->total])) ?></span>
    <span class="row">
        <?php $query = $query ?? []; ?>
        <?php if ($page->hasPrevious()): ?>
            <a class="btn btn--sm" href="<?= e(url($path, $query + ['page' => $page->page - 1])) ?>"><?= icon('chevron-right', 'icon--sm' . (is_rtl() ? '' : ' icon--flip')) ?><?= e(__('common.previous')) ?></a>
        <?php endif ?>
        <?php if ($page->hasNext()): ?>
            <a class="btn btn--sm" href="<?= e(url($path, $query + ['page' => $page->page + 1])) ?>"><?= e(__('common.next')) ?><?= icon('chevron-left', 'icon--sm' . (is_rtl() ? '' : ' icon--flip')) ?></a>
        <?php endif ?>
    </span>
</nav>
<?php endif ?>
