<?php
// Customers who asked the AI for a person and left only an email address.
require_once __DIR__ . '/ai_admin_lib.php';

$labels = ['open' => 'Wazi', 'resolved' => 'Imetatuliwa', 'all' => 'Zote'];
$status = array_key_exists($_GET['status'] ?? '', $labels) ? $_GET['status'] : 'open';

$saved_error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_post();
    $id = (string) ($_POST['handoff_id'] ?? '');
    $new_status = (string) ($_POST['new_status'] ?? '');
    if (!preg_match('/^[0-9a-f]{12}$/', $id) || !in_array($new_status, ['open', 'resolved'], true)) {
        http_response_code(400);
        exit('Ombi si sahihi.');
    }
    [$code] = ai_admin_call('POST', '/handoffs/' . $id, [], ['status' => $new_status]);
    $saved_error = ai_error($code);
    if ($saved_error === null) {
        header('Location: ai_handoffs.php?status=' . urlencode($status), true, 303);
        exit;
    }
}

[$code, $data] = ai_admin_call('GET', '/handoffs', ['status' => $status]);
$error = ai_error($code);
$items = $error ? [] : $data['items'];

page_start('Maombi kwa Email (AI)', 'ai_handoffs.php');
?>
<p class="text-muted">Wateja walioomba mhudumu kupitia AI na kuacha email pekee (bila namba ya simu).</p>
<?= filter_links($status, array_keys($labels), $labels) ?>
<?php error_box($saved_error); error_box($error); ?>
<?php if (!$error): ?>
    <?php if ($items): ?>
    <div class="table-responsive"><table class="table bg-white">
        <thead><tr><th>Tarehe</th><th>Aina</th><th>Email ya mteja</th><th>Maelezo</th><th>Email imetumwa</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $item): ?>
            <tr>
                <td class="text-muted"><?= h($item['created_at_eat']) ?></td>
                <td><span class="badge <?= $item['priority'] ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>"><?= h($item['issue_type']) ?><?= $item['priority'] ? ' · haraka' : '' ?></span></td>
                <td><a href="mailto:<?= h($item['customer_email']) ?>"><?= h($item['customer_email']) ?></a></td>
                <td class="pre"><?= h($item['summary']) ?></td>
                <td><?= $item['email_sent'] ? 'Ndiyo' : 'Hapana' ?></td>
                <td>
                    <form method="post" action="ai_handoffs.php?status=<?= h(urlencode($status)) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="handoff_id" value="<?= h($item['handoff_id']) ?>">
                        <?php if ($item['status'] === 'open'): ?>
                            <input type="hidden" name="new_status" value="resolved">
                            <button class="btn btn-sm btn-success">Imetatuliwa</button>
                        <?php else: ?>
                            <input type="hidden" name="new_status" value="open">
                            <button class="btn btn-sm btn-outline-secondary">Fungua tena</button>
                        <?php endif; ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
        <p class="text-muted">Hakuna kitu hapa.</p>
    <?php endif; ?>
<?php endif; ?>
<?php page_end();
