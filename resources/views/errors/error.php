<?php $this->extend('layouts/bare') ?>
<?php $this->section('title') ?><?= e(__('errors.title', ['status' => $status])) ?><?php $this->end() ?>
<main class="error-page">
    <p class="error-page__code"><?= e($status) ?></p>
    <h1 class="error-page__message"><?= e($message) ?></h1>
    <a class="btn btn--primary" href="<?= e(url('/')) ?>"><?= e(__('errors.back_home')) ?></a>
    <?php if (! empty($debug)): ?>
        <pre class="error-page__debug"><?= e(get_class($debug) . ': ' . $debug->getMessage() . "\n" . $debug->getFile() . ':' . $debug->getLine()) ?></pre>
    <?php endif ?>
</main>
