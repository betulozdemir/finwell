<?php
require __DIR__ . '/inc/bootstrap.php';
admin_lang(); // apply ?lang= before anything is rendered

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    csrf_check();
    unset($_SESSION['admin']);
    session_regenerate_id(true);
    redirect('admin.php');
}

if (empty($_SESSION['admin'])) {
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (ADMIN_PASSWORD !== '' && hash_equals(ADMIN_PASSWORD, (string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('admin.php');
        }
        $error = t('wrong_password');
    }
    page_header(t('login_title'), 'admin');
    ?>
    <form method="post" class="card narrow">
      <?= csrf_field() ?>
      <h2><?= e(t('login_title')) ?></h2>
      <label class="field"><span><?= e(t('password')) ?></span><input type="password" name="password" autofocus required></label>
      <?php if ($error): ?><p class="alert"><?= e($error) ?></p><?php endif; ?>
      <div class="actions"><button class="btn primary"><?= e(t('login')) ?></button></div>
    </form>
    <?php
    page_footer();
    exit;
}

$pdo = db();

// ---- Transcript view ----
if (isset($_GET['p'])) {
    $st = $pdo->prepare('SELECT * FROM participants WHERE id = ?');
    $st->execute([(int)$_GET['p']]);
    $p = $st->fetch() ?: redirect('admin.php');
    $st = $pdo->prepare('SELECT m.*, q.item qa_item, q.is_original FROM messages m LEFT JOIN qa_pool q ON q.id = m.qa_id WHERE m.participant_id = ? ORDER BY m.id');
    $st->execute([$p['id']]);
    $msgs = $st->fetchAll();
    page_header(t('participant') . ' ' . $p['code'], 'admin');
    ?>
    <p><a href="admin.php"><?= e(t('back')) ?></a></p>
    <div class="card">
      <h2><?= e($p['code']) ?> <?php if ($p['safety_flag']): ?><span class="tag danger"><?= e(t('safety_flag')) ?></span><?php endif; ?></h2>
      <p class="muted">
        <?= e(t('style')) ?>: <strong><?= e(t($p['style'])) ?></strong> ·
        <?= e(t('topic')) ?>: <strong><?= e(t($p['topic'])) ?></strong> ·
        <?= e(t('screening')) ?>: <strong><?= $p['screening_score'] === null ? e(t('not_completed')) : e($p['screening_score'] . '/6 (' . t($p['screening_result']) . ')') ?></strong> ·
        <?= e(t('started')) ?> <?= e($p['created_at']) ?> ·
        <?= e(t('final_survey')) ?>: <strong><?= $p['rated_at'] === null ? e(t('not_rated'))
            : e(t('satisfaction') . ' ' . $p['final_satisfaction'] . '/5 · ' . t('reliability') . ' ' . $p['final_reliability'] . '/5') ?></strong> ·
        <?= e(t('kvkk_consent')) ?>: <strong><?= e($p['kvkk_consent_at'] ? $p['kvkk_consent_at'] . ' (v' . $p['kvkk_version'] . ')' : '—') ?></strong>
      </p>
      <div class="transcript">
        <?php foreach ($msgs as $m):
            $meta = [t('sender_' . $m['sender'])];
            if ($m['qa_item']) $meta[] = $m['qa_item'] . ($m['is_original'] ? ' (' . t('original') . ')' : '');
            if ($m['match_score'] !== null && $m['sender'] === 'bot') $meta[] = t('match') . ' ' . $m['match_score'];
            if ($m['is_crisis']) $meta[] = t('crisis');
            if ($m['llm_model']) $meta[] = 'LLM: ' . $m['llm_model'];
        ?>
          <div class="t-row <?= e($m['sender']) ?><?= $m['is_crisis'] ? ' crisis' : '' ?>">
            <span class="t-meta"><?= e(implode(' · ', $meta)) ?></span>
            <div><?= nl2br(e($m['body'])) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
    page_footer();
    exit;
}

// ---- Dashboard ----
$totals = $pdo->query("SELECT COUNT(*) total, SUM(screening_step = 3) screened, SUM(safety_flag) flagged FROM participants")->fetch();
$msgCount = (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE sender = 'user'")->fetchColumn();
$ratedCount = (int)$pdo->query('SELECT COUNT(*) FROM participants WHERE rated_at IS NOT NULL')->fetchColumn();
$ratings = $pdo->query('
    SELECT style, COUNT(*) n, ROUND(AVG(final_satisfaction), 2) sat, ROUND(AVG(final_reliability), 2) rel
    FROM participants WHERE rated_at IS NOT NULL GROUP BY style')->fetchAll(PDO::FETCH_UNIQUE);

$grid = [];
foreach ($pdo->query("SELECT IFNULL(topic, 'none') topic, style, COUNT(*) n FROM participants GROUP BY topic, style") as $c) {
    $grid[$c['topic']][$c['style']] = (int)$c['n'];
}
$rowsDef = ['anxiety' => t('anxiety'), 'depression' => t('depression'), 'none' => t('topic_none')];

$screen = $pdo->query("
    SELECT topic, COUNT(*) n, ROUND(AVG(screening_score), 2) mean, SUM(screening_score >= 3) positive
    FROM participants WHERE screening_step = 3 GROUP BY topic")->fetchAll(PDO::FETCH_UNIQUE);

$list = $pdo->query("
    SELECT p.*, (SELECT COUNT(*) FROM messages m WHERE m.participant_id = p.id AND m.sender = 'user') questions
    FROM participants p ORDER BY p.id DESC LIMIT 200")->fetchAll();

page_header(t('dashboard'), 'admin');
?>
<div class="admin-head">
  <h1><?= e(t('dashboard')) ?></h1>
  <div class="btn-row">
    <a class="btn" href="export.php?type=participants"><?= e(t('export_participants')) ?></a>
    <a class="btn" href="export.php?type=messages"><?= e(t('export_messages')) ?></a>
  </div>
</div>

<div class="stats">
  <div class="stat"><span><?= e(t('stat_participants')) ?></span><strong><?= (int)$totals['total'] ?></strong></div>
  <div class="stat"><span><?= e(t('stat_screened')) ?></span><strong><?= (int)$totals['screened'] ?></strong></div>
  <div class="stat"><span><?= e(t('stat_messages')) ?></span><strong><?= $msgCount ?></strong></div>
  <div class="stat"><span><?= e(t('stat_rated')) ?></span><strong><?= $ratedCount ?></strong></div>
  <div class="stat"><span><?= e(t('stat_flags')) ?></span><strong class="<?= $totals['flagged'] ? 'danger-text' : '' ?>"><?= (int)$totals['flagged'] ?></strong></div>
</div>

<div class="card">
  <h3><?= e(t('by_topic_style')) ?></h3>
  <div class="table-wrap"><table class="table">
    <thead><tr><th></th><?php foreach (STYLES as $s): ?><th><?= e(t($s)) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($rowsDef as $topic => $name): ?>
    <tr><th><?= e($name) ?></th><?php foreach (STYLES as $s): ?><td><?= $grid[$topic][$s] ?? 0 ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card">
  <h3><?= e(t('ratings_by_style')) ?> <span class="muted">(0–5)</span></h3>
  <p class="muted note"><?= e(t('rating_note')) ?></p>
  <div class="table-wrap"><table class="table">
    <thead><tr><th><?= e(t('col_style')) ?></th><th><?= e(t('col_ratings')) ?></th><th><?= e(t('col_satisfaction')) ?></th><th><?= e(t('col_reliability')) ?></th></tr></thead>
    <tbody>
    <?php foreach (STYLES as $s): $r = $ratings[$s] ?? null; ?>
    <tr><th><?= e(t($s)) ?></th><td><?= (int)($r['n'] ?? 0) ?></td><td><?= e($r['sat'] ?? '—') ?></td><td><?= e($r['rel'] ?? '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card">
  <h3><?= e(t('screening_results')) ?> <span class="muted">(GAD-2 / PHQ-2, 0–6)</span></h3>
  <div class="table-wrap"><table class="table">
    <thead><tr><th><?= e(t('col_topic')) ?></th><th><?= e(t('col_test')) ?></th><th><?= e(t('col_completed')) ?></th><th><?= e(t('col_mean')) ?></th><th><?= e(t('col_positive')) ?></th></tr></thead>
    <tbody>
    <?php foreach (TOPICS as $topic => $info): $s = $screen[$topic] ?? null; ?>
    <tr><th><?= e(t($topic)) ?></th><td><?= e($info['test']) ?></td><td><?= (int)($s['n'] ?? 0) ?></td><td><?= e($s['mean'] ?? '—') ?></td><td><?= (int)($s['positive'] ?? 0) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card">
  <h3><?= e(t('participants')) ?> <span class="muted"><?= e(t('latest_200')) ?></span></h3>
  <div class="table-wrap"><table class="table">
    <thead><tr><th><?= e(t('col_code')) ?></th><th><?= e(t('col_style')) ?></th><th><?= e(t('col_topic')) ?></th><th><?= e(t('col_screening')) ?></th><th><?= e(t('col_messages')) ?></th><th><?= e(t('col_started')) ?></th><th><?= e(t('col_last_active')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $r): ?>
    <tr>
      <td><?= e($r['code']) ?> <?php if ($r['safety_flag']): ?><span class="tag danger"><?= e(t('flag')) ?></span><?php endif; ?></td>
      <td><?= e(t($r['style'])) ?></td>
      <td><?= e(t($r['topic'])) ?></td>
      <td><?php if ($r['screening_score'] !== null): ?><span class="tag <?= $r['screening_score'] >= 3 ? 'danger' : 'ok' ?>"><?= (int)$r['screening_score'] ?>/6</span><?php else: ?>—<?php endif; ?></td>
      <td><?= (int)$r['questions'] ?></td>
      <td><?= e($r['created_at']) ?></td>
      <td><?= e($r['last_active_at'] ?? '—') ?></td>
      <td><a href="admin.php?p=<?= (int)$r['id'] ?>"><?= e(t('view')) ?></a></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="8" class="muted"><?= e(t('no_participants')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php page_footer(); ?>
