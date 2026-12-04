<?php
// Support cases: customers who asked the AI for a person and left a phone number.
require_once __DIR__ . '/ai_admin_lib.php';

$filters = ['active', 'open', 'in_progress', 'resolved', 'all'];
$status = in_array($_GET['status'] ?? '', $filters, true) ? $_GET['status'] : 'active';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$page = max(1, (int) ($_GET['page'] ?? 1));

[$code, $data] = ai_admin_call('GET', '/cases', ['status' => $status, 'q' => $q, 'page' => $page]);
$error = ai_error($code);
$items = $error ? [] : $data['items'];

page_start('Msaada kwa Wateja (AI)', 'ai_cases.php');
?>
<p class="text-muted">Wateja walioomba kuongea na mhudumu kupitia msaidizi wa AI. Za malipo, kurudishiwa pesa na malalamiko ziko juu.</p>
<?= filter_links($status, $filters, AI_CASE_LABELS, 'status', $q !== '' ? ['q' => $q] : []) ?>
<form method="get" class="row g-2 mb-3">
    <input type="hidden" name="status" value="<?= h($status) ?>">
    <div class="col-md-6"><input type="search" class="form-control" name="q" value="<?= h($q) ?>" maxlength="100"
                                 placeholder="Tafuta kwa namba, simu, jina au maelezo..."></div>
    <div class="col-auto"><button class="btn btn-primary"><i class="fas fa-search me-1"></i> Tafuta</button></div>
    <?php if ($q !== ''): ?><div class="col-auto"><a class="btn btn-link" href="?status=<?= h($status) ?>">Futa utafutaji</a></div><?php endif; ?>
</form>
<?php error_box($error); ?>
<?php if (!$error): ?>
    <p class="text-muted"><?= (int) $data['total'] ?> maombi</p>
    <?php if ($items): ?>
    <div class="table-responsive"><table class="table table-hover bg-white">
        <thead><tr><th>Namba</th><th>Sababu</th><th>Maelezo</th><th>Mteja</th><th>Hali</th><th>Tarehe</th></tr></thead>
        <tbody>
        <?php foreach ($items as $item): ?>
            <tr>
                <td><a href="ai_case.php?ref=<?= h(urlencode($item['reference'])) ?>"><?= h($item['reference']) ?></a></td>
                <td><?= reason_badge($item['reason'], (bool) $item['priority']) ?></td>
                <td><?= h(mb_strimwidth($item['summary'], 0, 70, '…')) ?></td>
                <td><?= h($item['customer']['name']) ?><br><small class="text-muted"><?= h($item['customer']['phone']) ?></small></td>
                <td><?= status_badge($item['status'], AI_CASE_LABELS) ?></td>
                <td class="text-muted"><?= h($item['created_at_eat']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= pager((int) $data['page'], (int) $data['pages'], ['status' => $status] + ($q !== '' ? ['q' => $q] : [])) ?>
    <?php else: ?>
        <p class="text-muted">Hakuna maombi yanayolingana.</p>
    <?php endif; ?>
<?php endif; ?>
<?php page_end();
