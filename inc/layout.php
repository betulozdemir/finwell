<?php
function page_header(string $title, string $bodyClass = ''): void {
    ?><!DOCTYPE html>
<html lang="<?= e(admin_lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" href="assets/logo.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= e($bodyClass) ?>">
<header class="topbar">
  <a class="brand" href="admin.php">
    <img src="assets/logo.svg" alt="" width="34" height="34">
    <span class="wordmark"><?= wordmark() ?></span>
    <span class="tag"><?= e(t('researcher')) ?></span>
  </a>
  <div class="top-actions">
    <nav class="lang-switch" aria-label="Language">
      <?php foreach (ADMIN_LANGS as $code => $name): ?>
        <a href="<?= e(lang_url($code)) ?>" class="<?= admin_lang() === $code ? 'active' : '' ?>" hreflang="<?= $code ?>"><?= $name ?></a>
      <?php endforeach; ?>
    </nav>
    <?php if (!empty($_SESSION['admin'])): ?>
    <form method="post" action="admin.php" class="logout-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="logout">
      <button type="submit" class="logout-btn">
        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H4" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span><?= e(t('logout')) ?></span>
      </button>
    </form>
    <?php endif; ?>
  </div>
</header>
<main class="container">
<?php
}

function page_footer(string $script = ''): void {
    ?>
</main>
<?php if ($script): ?><script src="<?= e($script) ?>"></script><?php endif; ?>
</body>
</html>
<?php
}
