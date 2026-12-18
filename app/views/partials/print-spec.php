<?php
/** @var array $spec one order_print_specs row */
$rows = [
    'Finished size' => $spec['finished_size'], 'Paper or material' => $spec['material'], 'Colours' => $spec['colour_mode'],
    'Sides' => $spec['sides'] === null ? null : ($spec['sides'] === 'double' ? 'Double-sided' : 'Single-sided'),
    'Finish' => $spec['finish'], 'Quantity' => $spec['quantity'] === null ? null : number_format((int) $spec['quantity']),
    'Bleed' => $spec['bleed_mm'] === null ? null : rtrim(rtrim((string) $spec['bleed_mm'], '0'), '.') . ' mm',
];
?>
<dl class="row small mb-1">
    <?php foreach ($rows as $text => $value): ?>
        <?php if ($value !== null && $value !== ''): ?><dt class="col-sm-4"><?= esc($text) ?></dt><dd class="col-sm-8"><?= esc((string) $value) ?></dd><?php endif; ?>
    <?php endforeach; ?>
</dl>
<?php if ($spec['notes'] !== null): ?><p class="small mb-0"><?= nl2br(esc($spec['notes'])) ?></p><?php endif; ?>
