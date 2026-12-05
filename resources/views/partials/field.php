<?php
/**
 * @var string      $name
 * @var string      $label
 * @var string|null $type     input type (text, email, password, number) or "select" / "textarea"
 * @var mixed       $value
 * @var array<string,string>|null $options for selects (value => label)
 */
$type ??= 'text';
$fieldId = 'f-' . str_replace(['[', ']', '.'], '-', $name);
$err = error($name);
$attrs ??= '';
$hint ??= null;
$addon ??= null;
$current = (string) old($name, $value ?? '');
?>
<div class="field <?= $err ? 'has-error' : '' ?> <?= e($class ?? '') ?>">
    <label class="label" for="<?= e($fieldId) ?>"><?= e($label) ?></label>
    <?php if ($type === 'select'): ?>
        <select class="select" id="<?= e($fieldId) ?>" name="<?= e($name) ?>" <?= $attrs ?>>
            <?php foreach ($options as $optionValue => $optionLabel): ?>
                <option value="<?= e($optionValue) ?>" <?= (string) $optionValue === $current ? 'selected' : '' ?>><?= e($optionLabel) ?></option>
            <?php endforeach ?>
        </select>
    <?php elseif ($type === 'textarea'): ?>
        <textarea class="textarea" id="<?= e($fieldId) ?>" name="<?= e($name) ?>" <?= $attrs ?>><?= e($current) ?></textarea>
    <?php else: ?>
        <div class="<?= $addon ? 'input-group' : '' ?>">
            <input class="input" id="<?= e($fieldId) ?>" type="<?= e($type) ?>" name="<?= e($name) ?>"
                   value="<?= $type === 'password' ? '' : e($current) ?>" <?= $attrs ?>
                   <?= $err ? 'aria-invalid="true" aria-describedby="' . e($fieldId) . '-err"' : '' ?>>
            <?php if ($addon): ?><span class="input-group__addon"><?= e($addon) ?></span><?php endif ?>
        </div>
    <?php endif ?>
    <?php if ($err): ?><p class="field__error" id="<?= e($fieldId) ?>-err"><?= e($err) ?></p><?php elseif ($hint): ?><p class="hint"><?= e($hint) ?></p><?php endif ?>
</div>
