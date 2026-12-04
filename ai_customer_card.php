<?php
// Customer card for ai_request.php and ai_case.php. Expects $item from the AI staff API.
// Only works when included by those pages (after the admin login check).
if (!defined('AI_ADMIN_TIMEOUT_SECONDS')) {
    http_response_code(404);
    exit;
}
if (!isset($item['customer'])) {
    return;
}
$customer = $item['customer'];
$wa = ltrim($customer['phone'], '+');
?>
<div class="card"><div class="card-body">
    <h5 class="card-title">Mteja</h5>
    <dl class="row mb-0">
        <dt class="col-sm-4">Jina</dt><dd class="col-sm-8"><?= h($customer['name']) ?></dd>
        <dt class="col-sm-4">Simu</dt>
        <dd class="col-sm-8"><a href="tel:<?= h($customer['phone']) ?>"><?= h($customer['phone']) ?></a>
            · <a href="https://wa.me/<?= h(rawurlencode($wa)) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a></dd>
        <dt class="col-sm-4">Email</dt><dd class="col-sm-8"><?= h($customer['email'] ?? '—') ?></dd>
        <dt class="col-sm-4">Lugha</dt><dd class="col-sm-8"><?= $customer['preferred_language'] === 'sw' ? 'Kiswahili' : 'Kiingereza' ?></dd>
    </dl>
    <?php $history = $item['history'] ?? ['sourcing' => [], 'cases' => []]; ?>
    <?php if ($history['sourcing'] || $history['cases']): ?>
        <h6 class="mt-3">Maombi mengine ya mteja huyu</h6>
        <ul class="mb-0">
            <?php foreach ($history['sourcing'] as $other): ?>
                <li><a href="ai_request.php?ref=<?= h(urlencode($other['reference'])) ?>"><?= h($other['reference']) ?></a>
                    <?= status_badge($other['status'], AI_SOURCING_LABELS) ?> <small class="text-muted"><?= h($other['created_at_eat']) ?></small></li>
            <?php endforeach; ?>
            <?php foreach ($history['cases'] as $other): ?>
                <li><a href="ai_case.php?ref=<?= h(urlencode($other['reference'])) ?>"><?= h($other['reference']) ?></a>
                    <?= label(AI_REASON_LABELS, $other['reason']) ?> <?= status_badge($other['status'], AI_CASE_LABELS) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div></div>
