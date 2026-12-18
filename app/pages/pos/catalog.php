<?php

declare(strict_types=1);

$categories = Catalog::categoriesWithItems();
$pricingHelp = [
    'fixed' => 'Set price. Order directly.',
    'indicative' => 'Starting price. We confirm the final price in a quotation.',
    'negotiated' => 'Priced for each job. Request a quotation.',
];

View::start('Services and prices', ['area' => 'public']);
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <h1 class="h2">Services and prices</h1>
        <p class="text-body-secondary mb-0">Prices are in Kenya shillings. Some services have a set price; others depend on the job, so we send you a quotation first.</p>
    </div>
    <a class="btn btn-outline-primary" href="/pos/order">Something else? Request a quote</a>
</div>

<?php if ($categories === []): ?>
    <p>Our catalog is being updated. <a href="/pos/order">Tell us what you need</a> and we will send a quotation.</p>
<?php endif; ?>
<?php foreach ($categories as $category): ?>
    <section class="mb-5" aria-labelledby="cat-<?= (int) $category['id'] ?>">
        <h2 class="h4" id="cat-<?= (int) $category['id'] ?>"><?= esc($category['name']) ?></h2>
        <?php if ($category['description'] !== null): ?><p class="text-body-secondary"><?= esc($category['description']) ?></p><?php endif; ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
            <?php foreach ($category['items'] as $item): ?>
                <div class="col">
                    <article class="card h-100"><div class="card-body d-flex flex-column">
                        <h3 class="h5"><?= esc($item['name']) ?></h3>
                        <p class="text-body-secondary small flex-grow-1"><?= esc((string) $item['description']) ?></p>
                        <p class="fw-semibold mb-1"><?= esc(Catalog::priceLabel($item)) ?></p>
                        <p class="small text-body-secondary"><?= esc($pricingHelp[Catalog::isDirectOrderable($item) ? 'fixed' : ($item['pricing_type'] === 'fixed' ? 'negotiated' : $item['pricing_type'])]) ?></p>
                        <a class="btn btn-<?= Catalog::isDirectOrderable($item) ? 'primary' : 'outline-primary' ?>" href="/pos/order?item=<?= (int) $item['id'] ?>">
                            <?= Catalog::isDirectOrderable($item) ? 'Order' : 'Request a quote' ?>
                        </a>
                    </div></article>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
<?php View::end(); ?>
