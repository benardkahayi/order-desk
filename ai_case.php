<?php
// One support case: details, the chat before the handoff, status + staff notes.
require_once __DIR__ . '/ai_admin_lib.php';

$ref = strtoupper(trim((string) ($_GET['ref'] ?? '')));
if (!valid_reference($ref, 'ABH')) {
    http_response_code(404);
    exit('Ombi halipatikani.');
}

$saved_error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_post();
    [$code] = ai_admin_call('POST', '/cases/' . rawurlencode($ref), [], [
        'status' => (string) ($_POST['status'] ?? ''),
        'staff_notes' => mb_substr((string) ($_POST['staff_notes'] ?? ''), 0, 5000),
    ]);
    $saved_error = ai_error($code);
    if ($saved_error === null) {
        header('Location: ai_case.php?ref=' . urlencode($ref) . '&saved=1', true, 303);
        exit;
    }
}

[$code, $item] = ai_admin_call('GET', '/cases/' . rawurlencode($ref));
if ($code === 404 && is_array($item) && ($item['detail'] ?? '') === 'Support case not found') {
    http_response_code(404);
    exit('Ombi halipatikani.');
}
$error = ai_error($code);

page_start("Msaada $ref", 'ai_cases.php');
?>
<p><a href="ai_cases.php">← Maombi yote ya msaada</a></p>
<?php error_box($saved_error); error_box($error); ?>
<?php if (!$error): ?>
    <?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Imehifadhiwa.</div><?php endif; ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3"><div class="card-body">
                <h5 class="card-title"><?= h($item['reference']) ?> <?= reason_badge($item['reason'], (bool) $item['priority']) ?>
                    <?= status_badge($item['status'], AI_CASE_LABELS) ?></h5>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Maelezo</dt><dd class="col-sm-8 pre"><?= h($item['summary']) ?></dd>
                    <dt class="col-sm-4">Lugha</dt><dd class="col-sm-8"><?= $item['language'] === 'sw' ? 'Kiswahili' : 'Kiingereza' ?></dd>
                    <dt class="col-sm-4">Limepokelewa</dt><dd class="col-sm-8"><?= h($item['created_at_eat']) ?></dd>
                    <dt class="col-sm-4">Limesasishwa</dt><dd class="col-sm-8"><?= h($item['updated_at_eat']) ?></dd>
                </dl>
            </div></div>
            <form method="post" class="card mb-3"><div class="card-body">
                <h5 class="card-title">Badilisha hali</h5>
                <?= csrf_field() ?>
                <label class="form-label fw-semibold" for="status">Hali</label>
                <select class="form-select mb-3" id="status" name="status">
                    <?php foreach (['open', 'in_progress', 'resolved'] as $option): ?>
                        <option value="<?= h($option) ?>" <?= $option === $item['status'] ? 'selected' : '' ?>><?= label(AI_CASE_LABELS, $option) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="form-label fw-semibold" for="staff_notes">Maelezo ya wafanyakazi <span class="text-muted fw-normal">(mteja hayaoni)</span></label>
                <textarea class="form-control mb-3" id="staff_notes" name="staff_notes" rows="4" maxlength="5000"><?= h($item['staff_notes'] ?? '') ?></textarea>
                <button class="btn btn-primary"><i class="fas fa-save me-1"></i> Hifadhi</button>
            </div></form>
            <div class="card"><div class="card-body">
                <h5 class="card-title">Mazungumzo na AI kabla ya kuomba mhudumu</h5>
                <?php if (!empty($item['transcript'])): ?>
                    <?php foreach ($item['transcript'] as $message): $is_ai = $message['role'] === 'Assistant'; ?>
                        <div class="msg <?= $is_ai ? 'ai' : '' ?>"><b><?= $is_ai ? 'Msaidizi wa AI' : 'Mteja' ?></b><span class="pre"><?= h($message['text']) ?></span></div>
                    <?php endforeach; ?>
                <?php elseif (!empty($item['session_id'])): ?>
                    <p class="text-muted mb-0">Mazungumzo hayapo tena (huondolewa baada ya muda bila ujumbe mpya).</p>
                <?php else: ?>
                    <p class="text-muted mb-0">Ombi hili halikuanzia kwenye mazungumzo ya AI.</p>
                <?php endif; ?>
            </div></div>
        </div>
        <div class="col-lg-5">
            <?php include __DIR__ . '/ai_customer_card.php'; ?>
        </div>
    </div>
<?php endif; ?>
<?php page_end();
