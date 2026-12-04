<?php
// One sourcing request: details, the customer's other requests, status + staff notes.
require_once __DIR__ . '/ai_admin_lib.php';

$ref = strtoupper(trim((string) ($_GET['ref'] ?? '')));
if (!valid_reference($ref, 'ABS')) {
    http_response_code(404);
    exit('Ombi halipatikani.');
}

$saved_error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_post();
    [$code] = ai_admin_call('POST', '/sourcing/' . rawurlencode($ref), [], [
        'status' => (string) ($_POST['status'] ?? ''),
        'staff_notes' => mb_substr((string) ($_POST['staff_notes'] ?? ''), 0, 5000),
    ]);
    $saved_error = ai_error($code);
    if ($saved_error === null) {
        header('Location: ai_request.php?ref=' . urlencode($ref) . '&saved=1', true, 303);
        exit;
    }
}

[$code, $item] = ai_admin_call('GET', '/sourcing/' . rawurlencode($ref));
if ($code === 404 && is_array($item) && ($item['detail'] ?? '') === 'Sourcing request not found') {
    http_response_code(404);
    exit('Ombi halipatikani.');
}
$error = ai_error($code);

page_start("Ombi $ref", 'ai_requests.php');
?>
<p><a href="ai_requests.php">← Maombi yote</a></p>
<?php error_box($saved_error); error_box($error); ?>
<?php if (!$error): ?>
    <?php if (isset($_GET['saved'])): ?>
        <div class="alert alert-success">Imehifadhiwa. Mteja sasa anaona: “<?= h($item['customer_sees']) ?>”.</div>
    <?php endif; ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3"><div class="card-body">
                <h5 class="card-title"><?= h($item['reference']) ?> <?= status_badge($item['status'], AI_SOURCING_LABELS) ?></h5>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Bidhaa</dt><dd class="col-sm-8 pre"><?= h($item['product_description']) ?></dd>
                    <dt class="col-sm-4">Link</dt>
                    <dd class="col-sm-8">
                        <?php foreach ($item['product_links'] as $link): $href = web_link($link); ?>
                            <div class="pre"><?php if ($href): ?><a href="<?= h($href) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= h($link) ?></a><?php else: ?><?= h($link) ?><?php endif; ?></div>
                        <?php endforeach; ?>
                        <?= $item['product_links'] ? '' : '—' ?>
                    </dd>
                    <dt class="col-sm-4">Idadi</dt><dd class="col-sm-8"><?= h($item['quantity'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Usafirishaji</dt><dd class="col-sm-8"><?= label(AI_SHIPPING_LABELS, $item['shipping_preference']) ?></dd>
                    <dt class="col-sm-4">Maelezo ya mteja</dt><dd class="col-sm-8 pre"><?= h($item['customer_notes'] ?? '—') ?></dd>
                    <dt class="col-sm-4">Lugha</dt><dd class="col-sm-8"><?= $item['language'] === 'sw' ? 'Kiswahili' : 'Kiingereza' ?></dd>
                    <dt class="col-sm-4">Limepokelewa</dt><dd class="col-sm-8"><?= h($item['created_at_eat']) ?></dd>
                    <dt class="col-sm-4">Limesasishwa</dt><dd class="col-sm-8"><?= h($item['updated_at_eat']) ?></dd>
                </dl>
            </div></div>
            <form method="post" class="card"><div class="card-body">
                <h5 class="card-title">Badilisha hali</h5>
                <?= csrf_field() ?>
                <label class="form-label fw-semibold" for="status">Hali</label>
                <select class="form-select mb-3" id="status" name="status">
                    <?php foreach ($item['status_options'] as $option): ?>
                        <option value="<?= h($option['value']) ?>" <?= $option['value'] === $item['status'] ? 'selected' : '' ?>>
                            <?= label(AI_SOURCING_LABELS, $option['value']) ?> — mteja anaona “<?= h($option['customer_sees']) ?>”
                        </option>
                    <?php endforeach; ?>
                </select>
                <label class="form-label fw-semibold" for="staff_notes">Maelezo ya wafanyakazi <span class="text-muted fw-normal">(mteja hayaoni)</span></label>
                <textarea class="form-control mb-3" id="staff_notes" name="staff_notes" rows="4" maxlength="5000"><?= h($item['staff_notes'] ?? '') ?></textarea>
                <button class="btn btn-primary"><i class="fas fa-save me-1"></i> Hifadhi</button>
            </div></form>
        </div>
        <div class="col-lg-5">
            <?php include __DIR__ . '/ai_customer_card.php'; ?>
        </div>
    </div>
<?php endif; ?>
<?php page_end();
