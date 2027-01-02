<?php
if (!function_exists('render_empty_state')) {
    function render_empty_state(array $options = []): void
    {
        $icon      = (string) ($options['icon'] ?? '📭');
        $title     = (string) ($options['title'] ?? 'Belum ada data');
        $desc      = (string) ($options['description'] ?? '');
        $ctaLabel  = (string) ($options['cta_label'] ?? '');
        $ctaUrl    = (string) ($options['cta_url'] ?? '');
        $ctaClass  = (string) ($options['cta_class'] ?? 'btn btn-primary btn-sm');
        $compact   = !empty($options['compact']);
        $extraCls  = trim((string) ($options['class'] ?? ''));

        $classes = trim('dash-empty' . ($compact ? ' is-compact' : '') . ($extraCls !== '' ? ' ' . $extraCls : ''));
?>
        <div class="<?= htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') ?>">
            <div class="dash-empty-icon" aria-hidden="true"><?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?></div>
            <p class="dash-empty-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></p>
            <?php if ($desc !== ''): ?>
                <p class="dash-empty-desc"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($ctaLabel !== '' && $ctaUrl !== ''): ?>
                <a href="<?= htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= htmlspecialchars($ctaClass, ENT_QUOTES, 'UTF-8') ?> dash-empty-cta">
                    <?= htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endif; ?>
        </div>
<?php
    }
}
