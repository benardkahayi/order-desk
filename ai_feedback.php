<?php
// Ratings customers gave the AI assistant's answers.
require_once __DIR__ . '/ai_admin_lib.php';

$labels = ['no' => 'Hazikusaidia', 'yes' => 'Zilisaidia', 'all' => 'Zote'];
$helpful = array_key_exists($_GET['helpful'] ?? '', $labels) ? $_GET['helpful'] : 'no';
$page = max(1, (int) ($_GET['page'] ?? 1));

[$code, $data] = ai_admin_call('GET', '/feedback', ['helpful' => $helpful, 'page' => $page]);
$error = ai_error($code);
$items = $error ? [] : $data['items'];

page_start('Maoni kuhusu AI', 'ai_feedback.php');
?>
<p class="text-muted">Majibu ambayo wateja wameyapa alama. Majibu yasiyosaidia mara nyingi yanaonyesha taarifa inayokosekana kwenye knowledge base.</p>
<?= filter_links($helpful, array_keys($labels), $labels, 'helpful') ?>
<?php error_box($error); ?>
<?php if (!$error): ?>
    <p class="text-muted"><?= (int) $data['total'] ?> maoni</p>
    <?php foreach ($items as $item): ?>
        <div class="card mb-2"><div class="card-body">
            <div class="text-muted small mb-1"><?= h($item['created_at_eat']) ?> · <?= $item['language'] === 'sw' ? 'Kiswahili' : 'Kiingereza' ?> ·
                <span class="badge <?= $item['helpful'] ? 'bg-success' : 'bg-warning text-dark' ?>"><?= $item['helpful'] ? 'Lilisaidia' : 'Halikusaidia' ?></span></div>
            <?php if ($item['question']): ?><div class="msg"><b>Mteja</b><span class="pre"><?= h($item['question']) ?></span></div><?php endif; ?>
            <?php if ($item['answer']): ?><div class="msg ai"><b>Msaidizi wa AI</b><span class="pre"><?= h($item['answer']) ?></span></div><?php endif; ?>
            <?php if ($item['comment']): ?><p class="mb-0 mt-2"><b>Maoni:</b> <span class="pre"><?= h($item['comment']) ?></span></p><?php endif; ?>
            <?php if (!$item['question'] && !$item['answer']): ?><p class="text-muted mb-0">Maandishi ya mazungumzo yameondolewa (maoni ya zamani hubaki na alama tu).</p><?php endif; ?>
        </div></div>
    <?php endforeach; ?>
    <?php if (!$items): ?><p class="text-muted">Hakuna maoni bado.</p><?php endif; ?>
    <?= pager((int) $data['page'], (int) $data['pages'], ['helpful' => $helpful]) ?>
<?php endif; ?>
<?php page_end();
