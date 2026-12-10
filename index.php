<?php
require __DIR__ . '/inc/bootstrap.php';

// "New chat": the next message starts a new participant record with a different communication style
// (one this browser has not used yet; see session_style()).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'new') {
    csrf_check();
    if (!empty($_SESSION['style'])) $_SESSION['used_styles'][] = $_SESSION['style'];
    unset($_SESSION['pid'], $_SESSION['style']);
    redirect('index.php');
}

// KVKK consent (both boxes are required; nothing is stored before this).
$consentError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['consent', 'decline'], true)) {
    csrf_check();
    if ($_POST['action'] === 'decline') redirect('index.php?declined=1');
    if (!empty($_POST['notice']) && !empty($_POST['explicit'])) {
        $_SESSION['kvkk_at'] = date('Y-m-d H:i:s');
        $_SESSION['kvkk_version'] = KVKK_VERSION;
        redirect('index.php');
    }
    $consentError = true;
}
$needConsent = !has_kvkk_consent();
$declined = $needConsent && isset($_GET['declined']);
$kvkkLang = ($_POST['kl'] ?? $_GET['kl'] ?? 'en') === 'tr' ? 'tr' : 'en';

$p = current_participant();
$style = $p['style'] ?? session_style();

if ($p) {
    $st = db()->prepare('SELECT sender, body, is_crisis FROM messages WHERE participant_id = ? ORDER BY id');
    $st->execute([$p['id']]);
    $history = $st->fetchAll();
} else {
    $history = [['sender' => 'bot', 'body' => GREETINGS[$style], 'is_crisis' => 0]];
}

$newChatForm = fn(string $class, string $label) =>
    '<form method="post" class="' . $class . '">' . csrf_field() .
    '<input type="hidden" name="action" value="new"><button type="submit" class="newchat">' .
    '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>' .
    '<span>' . e($label) . '</span></button></form>';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e(APP_NAME) ?> · Your AI companion for mental wellbeing</title>
<link rel="icon" href="assets/logo.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="app">

<aside class="sidebar"<?= $needConsent ? ' inert' : '' ?>>
  <div class="brand">
    <img src="assets/logo.svg" alt="" width="40" height="40">
    <span class="wordmark"><?= wordmark() ?></span>
  </div>
  <?= $newChatForm('side-new', 'New chat') ?>

  <div class="side-card">
    <h4>About <?= e(APP_NAME) ?></h4>
    <p>An AI companion that shares general information about anxiety, depression and emotional wellbeing. Ask anything, in your own words.</p>
  </div>

  <div class="side-card help">
    <h4>Need urgent help?</h4>
    <p>If you are in danger or thinking about harming yourself, call <strong>112</strong> or go to the nearest emergency department.</p>
  </div>

  <p class="side-foot">Research prototype · Not a diagnostic or clinical service.</p>
</aside>

<main class="chat"<?= $needConsent ? ' inert' : '' ?> data-csrf="<?= e(csrf_token()) ?>"
      data-final="<?= e(json_encode(['questions' => FINAL_QUESTIONS, 'note' => FINAL_SCALE_NOTE, 'thanks' => FINAL_THANKS])) ?>">
  <header class="chat-head">
    <div class="bot-id">
      <span class="avatar-wrap"><img class="avatar" src="assets/logo.svg" alt=""><i class="online"></i></span>
      <div>
        <strong><?= e(APP_NAME) ?></strong>
        <span class="sub">AI assistant · Online</span>
      </div>
    </div>
    <div class="head-actions">
      <button type="button" class="endchat" id="endBtn" disabled title="End the chat and rate it">
        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="2.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span>End chat</span>
      </button>
      <?= $newChatForm('head-new', 'New chat') ?>
    </div>
  </header>

  <section class="chat-log" id="chatLog" aria-live="polite">
    <div class="intro">
      <img src="assets/logo.svg" alt="" width="64" height="64">
      <h1>Hi, I'm <?= wordmark() ?></h1>
      <p>Your AI companion for mental wellbeing. Everything you share here stays anonymous.</p>
    </div>
    <?php foreach ($history as $m): ?>
      <div class="msg <?= e($m['sender']) ?><?= $m['is_crisis'] ? ' crisis' : '' ?>" data-body="<?= e($m['body']) ?>"></div>
    <?php endforeach; ?>
  </section>

  <footer class="chat-foot">
    <div class="foot-inner">
      <div class="quick-replies" id="quickReplies" hidden></div>
      <div class="chips" id="chips"></div>
      <form class="composer" id="composer" autocomplete="off">
        <textarea id="msgInput" rows="1" maxlength="600" placeholder="Message <?= e(APP_NAME) ?>…" aria-label="Your message" autofocus></textarea>
        <button class="send" id="sendBtn" type="submit" aria-label="Send" disabled>
          <svg viewBox="0 0 24 24" width="20" height="20"><path d="M12 19V5M5 12l7-7 7 7" stroke="currentColor" stroke-width="2.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
      </form>
      <p class="disclaimer"><?= e(APP_NAME) ?> provides general information, not a diagnosis. In a crisis, call 112.</p>
    </div>
  </footer>
</main>

<?php if ($needConsent): $tx = kvkk_texts(); ?>
<div class="kvkk-overlay">
  <div class="kvkk" role="dialog" aria-modal="true" aria-labelledby="kvkkTitle">
    <div class="kvkk-brand"><img src="assets/logo.svg" alt="" width="44" height="44"><span class="wordmark"><?= wordmark() ?></span></div>

    <?php if ($declined): $t = $tx[$kvkkLang]; ?>
      <h2 id="kvkkTitle"><?= e($t['declined_title']) ?></h2>
      <p class="kvkk-lead"><?= e($t['declined_body']) ?></p>
      <div class="kvkk-actions"><a class="kv-accept" href="index.php?kl=<?= $kvkkLang ?>"><?= e($t['back']) ?></a></div>
    <?php else: ?>
      <input type="radio" name="kvkk-tab" id="kl-en" class="kv-radio" <?= $kvkkLang === 'en' ? 'checked' : '' ?>>
      <input type="radio" name="kvkk-tab" id="kl-tr" class="kv-radio" <?= $kvkkLang === 'tr' ? 'checked' : '' ?>>
      <div class="kv-tabs"><label for="kl-en">English</label><label for="kl-tr">Türkçe</label></div>
      <?php foreach ($tx as $lang => $t): ?>
      <form method="post" class="kv-pane kv-<?= $lang ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="kl" value="<?= $lang ?>">
        <h2 <?= $lang === 'en' ? 'id="kvkkTitle"' : '' ?>><?= e($t['title']) ?></h2>
        <p class="kvkk-lead"><?= e($t['lead']) ?></p>
        <div class="kvkk-body" tabindex="0"><?= $t['body'] ?></div>
        <label class="kv-check"><input type="checkbox" name="notice" value="1" required><span><?= e($t['check1']) ?></span></label>
        <label class="kv-check"><input type="checkbox" name="explicit" value="1" required><span><?= e($t['check2']) ?></span></label>
        <?php if ($consentError): ?><p class="kv-error">⚠ <?= e($t['check1']) ?> / <?= e($t['check2']) ?></p><?php endif; ?>
        <div class="kvkk-actions">
          <button class="kv-decline" type="submit" name="action" value="decline" formnovalidate><?= e($t['decline']) ?></button>
          <button class="kv-accept" type="submit" name="action" value="consent"><?= e($t['accept']) ?></button>
        </div>
      </form>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<script src="assets/chat.js"></script>
</body>
</html>
