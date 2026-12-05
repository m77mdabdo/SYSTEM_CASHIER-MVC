<?php $this->extend('layouts/bare') ?>
<?php $this->section('title') ?><?= e(__('errors.title', ['status' => $status])) ?><?php $this->end() ?>
<main class="error-page">
    <span class="stub stub--lg"><span class="stub__label"><?= e(__('errors.code')) ?></span><span class="stub__number"><?= e($status) ?></span></span>
    <h1 class="error-page__message"><?= e($message) ?></h1>
    <a class="btn" href="<?= e(url('/')) ?>"><?= e(__('errors.back_home')) ?></a>
    <?php if (! empty($debug)): ?>
        <pre class="error-page__debug"><?= e(get_class($debug) . ': ' . $debug->getMessage() . "\n" . $debug->getFile() . ':' . $debug->getLine()) ?></pre>
    <?php endif ?>
</main>
