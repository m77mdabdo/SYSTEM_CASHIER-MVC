<?php $ratio = $max > 0 ? max(0, min(1, $value / $max)) : 0; ?>
<svg class="meter" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true">
    <rect class="meter__track" x="0" y="0" width="100" height="6" rx="3"/>
    <rect class="meter__fill" x="0" y="0" width="<?= e(round($ratio * 100, 1)) ?>" height="6" rx="3"/>
</svg>
