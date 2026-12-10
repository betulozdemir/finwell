<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/instruments.php';
require_once __DIR__ . '/matcher.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/lang.php';
require_once __DIR__ . '/kvkk.php';
require_once __DIR__ . '/llm.php';

date_default_timezone_set(APP_TIMEZONE);

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        if (DB_SSL) {
            // Cloud databases (TiDB Cloud, Aiven, ...) require an encrypted connection; verify it with the system CA bundle.
            foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $ca) {
                if (is_file($ca)) { $opts[PDO::MYSQL_ATTR_SSL_CA] = $ca; break; }
            }
            $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS, $opts
        );
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");   // NOW() in the study's time zone
    }
    return $pdo;
}

/** Sessions stored in MySQL: needed on serverless hosting (Vercel), where requests may run on different instances. */
final class DbSessionHandler implements SessionHandlerInterface {
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false {
        $st = db()->prepare('SELECT data FROM sessions WHERE id = ?');
        $st->execute([$id]);
        return (string)($st->fetchColumn() ?: '');
    }
    public function write(string $id, string $data): bool {
        db()->prepare('INSERT INTO sessions (id, data, updated_at) VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)')
            ->execute([$id, $data, time()]);
        return true;
    }
    public function destroy(string $id): bool {
        db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
        return true;
    }
    public function gc(int $max_lifetime): int|false {
        $st = db()->prepare('DELETE FROM sessions WHERE updated_at < ?');
        $st->execute([time() - $max_lifetime]);
        return $st->rowCount();
    }
}

if (SESSION_DRIVER === 'db') {
    session_set_save_handler(new DbSessionHandler(), true);
}
$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
session_start();

/** Two-tone logo text: "FinWell" -> Fin<b>Well</b> (the part after the first capital-letter break is highlighted). */
function wordmark(): string {
    return preg_match('/^(.+?)([A-Z].*)$/u', APP_NAME, $m) ? e($m[1]) . '<b>' . e($m[2]) . '</b>' : e(APP_NAME);
}

function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $to): never {
    header('Location: ' . $to);
    exit;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), $t)) {
        http_response_code(403);
        exit('Invalid session token. Please reload the page.');
    }
}

function current_participant(): ?array {
    if (empty($_SESSION['pid'])) return null;
    $st = db()->prepare('SELECT * FROM participants WHERE id = ?');
    $st->execute([$_SESSION['pid']]);
    return $st->fetch() ?: null;
}

/** Style for this browser session: balanced random assignment (one of the least-used styles). */
function session_style(): string {
    if (empty($_SESSION['style'])) {
        // A new chat in the same browser always gets a style it has not had yet; after all four, start over.
        $used = array_unique($_SESSION['used_styles'] ?? []);
        if (count($used) >= count(STYLES)) $used = $_SESSION['used_styles'] = [end($_SESSION['used_styles'])];
        $counts = array_fill_keys(array_values(array_diff(STYLES, $used)), 0);
        foreach (db()->query('SELECT style, COUNT(*) c FROM participants GROUP BY style') as $r) {
            if (isset($counts[$r['style']])) $counts[$r['style']] = (int)$r['c'];
        }
        $min = min($counts);
        $candidates = array_keys(array_filter($counts, fn($c) => $c === $min));
        $_SESSION['style'] = $candidates[random_int(0, count($candidates) - 1)];
    }
    return $_SESSION['style'];
}

/** Called on the first message: stores the participant and the greeting they saw. */
function create_participant(): array {
    $pdo = db();
    $style = session_style();
    $code = 'P' . strtoupper(bin2hex(random_bytes(4)));
    $pdo->prepare('INSERT INTO participants (code, style, kvkk_consent_at, kvkk_version) VALUES (?, ?, ?, ?)')
        ->execute([$code, $style, $_SESSION['kvkk_at'] ?? null, $_SESSION['kvkk_version'] ?? null]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO messages (participant_id, sender, body) VALUES (?, 'bot', ?)")->execute([$id, GREETINGS[$style]]);
    $_SESSION['pid'] = $id;
    return current_participant();
}
