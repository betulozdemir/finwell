<?php
/**
 * Chat JSON endpoint.
 *   GET                         -> current state (suggestions, pending screening question)
 *   POST message=...            -> bot reply (and, once the topic is known, the in-chat screening)
 *   POST action=screen&value=N  -> answer to the current screening question (0-3)
 *   POST action=end             -> ends the chat; the bot asks the final rating questions
 *   POST action=final_rate&satisfaction=0-5&reliability=0-5 -> final survey answers
 */
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function json_out(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function add_message(int $pid, string $sender, string $body, ?int $qaId = null, ?float $score = null, bool $crisis = false, ?string $llm = null): int {
    db()->prepare('INSERT INTO messages (participant_id, sender, body, qa_id, match_score, is_crisis, llm_model) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$pid, $sender, $body, $qaId, $score, (int)$crisis, $llm]);
    return (int)db()->lastInsertId();
}

/** Text of screening question $n (1 or 2) for the participant's topic. */
function screening_item(array $p, int $n): array {
    $items = SCREENING[$p['topic']];
    $code = array_keys($items)[$n - 1];
    return [$code, $items[$code]];
}

function state(?array $p, string $style, array $pool): array {
    $answered = [];
    if ($p) {
        $st = db()->prepare("SELECT qa_id FROM messages WHERE participant_id = ? AND sender = 'bot' AND qa_id IS NOT NULL");
        $st->execute([$p['id']]);
        $answered = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    $topic = $p['topic'] ?? null;
    $seed = $p['code'] ?? session_id();
    $open = array_filter($pool, fn($r) => !in_array((int)$r['id'], $answered, true) && (!$topic || $r['topic'] === $topic));
    // Stable per-participant order, so each person sees a different but consistent set.
    usort($open, fn($a, $b) => crc32($seed . $a['item']) <=> crc32($seed . $b['item']));
    $suggest = array_map(fn($r) => $r['question'], array_slice($open, 0, SUGGESTION_COUNT));

    $pending = null;
    if ($p && in_array((int)$p['screening_step'], [1, 2], true)) {
        $pending = array_map(fn($v, $l) => ['value' => $v, 'label' => $l], array_keys(FREQUENCY_OPTIONS), FREQUENCY_OPTIONS);
    }
    // chat -> survey (after "End chat") -> closed (after the final ratings)
    // The survey is due right after the screening result, or at "End chat" if no screening happened.
    $surveyDue = $p && !$p['rated_at'] && ((int)$p['screening_step'] === 3 || $p['ended_at']);
    $phase = !$p ? 'chat' : ($surveyDue ? 'survey' : ($p['ended_at'] ? 'closed' : 'chat'));
    return ['suggestions' => $phase === 'chat' ? $suggest : [], 'pending' => $phase === 'chat' ? $pending : null,
            'phase' => $phase, 'can_end' => $p !== null && $phase === 'chat'];
}

$pdo = db();
$p = current_participant();
$style = $p['style'] ?? session_style();

// The whole question pool (both topics) in this participant's communication style.
$st = $pdo->prepare('SELECT id, item, topic, keyword, question, answer FROM qa_pool WHERE style = ? ORDER BY id');
$st->execute([$style]);
$pool = $st->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'GET') json_out(state($p, $style, $pool));

csrf_check();
if (!has_kvkk_consent()) json_out(['error' => 'Consent required.'], 403);   // nothing is stored without KVKK consent

$action = $_POST['action'] ?? '';

if ($action === 'end') {
    // ---- "End chat": the bot asks the final two rating questions ----
    if (!$p || $p['ended_at']) json_out(['error' => 'Nothing to end.'], 422);
    // Survey already answered (after the screening): just close. Otherwise ask it now.
    $body = $p['rated_at'] ? END_CHAT_MESSAGE : FINAL_SURVEY_INTRO;
    $id = add_message($p['id'], 'bot', $body);
    $pdo->prepare('UPDATE participants SET ended_at = NOW(), last_active_at = NOW() WHERE id = ?')->execute([$p['id']]);
    json_out(['replies' => [['id' => $id, 'body' => $body, 'crisis' => false]]] + state(current_participant(), $style, $pool));
}

if ($action === 'final_rate') {
    // ---- Final survey: overall satisfaction + perceived reliability (0-5), once ----
    if (!$p || $p['rated_at'] || ((int)$p['screening_step'] !== 3 && !$p['ended_at'])) json_out(['error' => 'No survey pending.'], 422);
    $opts = ['options' => ['min_range' => 0, 'max_range' => 5]];
    $sat = filter_var($_POST['satisfaction'] ?? null, FILTER_VALIDATE_INT, $opts);
    $rel = filter_var($_POST['reliability'] ?? null, FILTER_VALIDATE_INT, $opts);
    if ($sat === false || $sat === null || $rel === false || $rel === null) json_out(['error' => 'Please answer both questions.'], 422);
    $pdo->prepare('UPDATE participants SET final_satisfaction = ?, final_reliability = ?, rated_at = NOW() WHERE id = ?')
        ->execute([$sat, $rel, $p['id']]);
    $thanks = $p['ended_at'] ? FINAL_THANKS : SURVEY_AFTER_SCREENING_THANKS;
    add_message($p['id'], 'bot', $thanks);
    json_out(['ok' => true, 'thanks' => $thanks] + state(current_participant(), $style, $pool));
}

if ($p && $p['ended_at']) json_out(['error' => 'This conversation has ended.'], 409);
if ($p && (int)$p['screening_step'] === 3 && !$p['rated_at']) json_out(['error' => 'Please answer the two questions above first.'], 409);

$p = $p ?: create_participant();
$replies = [];

if ($action === 'screen') {
    // ---- In-chat screening answer ----
    $step = (int)$p['screening_step'];
    $value = filter_var($_POST['value'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3]]);
    if (!in_array($step, [1, 2], true) || $value === false || $value === null) json_out(['error' => 'No screening question pending.'], 422);

    [$code] = screening_item($p, $step);
    add_message($p['id'], 'user', FREQUENCY_OPTIONS[$value]);
    $pdo->prepare('INSERT INTO screening_answers (participant_id, item_code, value) VALUES (?, ?, ?)')->execute([$p['id'], $code, $value]);

    if ($step === 1) {
        [, $text] = screening_item($p, 2);
        $replies[] = ['body' => screening_question_text(2, $text)];
        $pdo->prepare('UPDATE participants SET screening_step = 2 WHERE id = ?')->execute([$p['id']]);
    } else {
        $st = $pdo->prepare('SELECT SUM(value) FROM screening_answers WHERE participant_id = ?');
        $st->execute([$p['id']]);
        $score = (int)$st->fetchColumn();
        $replies[] = ['body' => screening_result_message($score)];
        $replies[] = ['body' => SURVEY_AFTER_SCREENING_INTRO];
        $pdo->prepare('UPDATE participants SET screening_step = 3, screening_score = ?, screening_result = ? WHERE id = ?')
            ->execute([$score, screening_result($score), $p['id']]);
    }
} else {
    // ---- Free-text message ----
    $message = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 600);
    if ($message === '') json_out(['error' => 'Empty message.'], 422);

    if (is_crisis($message)) {
        add_message($p['id'], 'user', $message, null, null, true);
        $replies[] = ['body' => CRISIS_RESPONSE, 'crisis' => true];
        $pdo->prepare('UPDATE participants SET safety_flag = 1 WHERE id = ?')->execute([$p['id']]);
    } else {
        [$best, $score] = match_question($message, $pool);
        $hit = $best && $score >= MATCH_THRESHOLD;
        add_message($p['id'], 'user', $message, null, $score);
        session_write_close();   // the LLM can take a while; don't keep the session locked meanwhile

        if ($hit && !LLM_ADAPT_POOL_ANSWERS) {
            // Matched question: the dataset answer, word for word (controlled stimulus).
            $replies[] = ['body' => $best['answer'], 'qa_id' => (int)$best['id'], 'score' => $score];
        } else {
            // Small talk, unmatched messages (or adapted pool answers): natural reply from the LLM in the assigned style.
            $llm = llm_reply($p, $message, $hit ? $best : null);
            if ($llm !== null) {
                $replies[] = ['body' => $llm, 'qa_id' => $hit ? (int)$best['id'] : null, 'score' => $score, 'llm' => llm_model_name()];
            } else {
                // LLM not available: behave as before.
                $replies[] = $hit ? ['body' => $best['answer'], 'qa_id' => (int)$best['id'], 'score' => $score]
                                  : ['body' => FALLBACKS[$style], 'score' => $score];
            }
        }

        // The first matched question decides the topic; then the screening starts inside the chat.
        if ($hit && !$p['topic']) {
            $p['topic'] = $best['topic'];
            [, $text] = screening_item($p, 1);
            $replies[] = ['body' => SCREENING_INTRO . "\n" . screening_question_text(1, $text)];
            $pdo->prepare('UPDATE participants SET topic = ?, screening_step = 1 WHERE id = ?')->execute([$p['topic'], $p['id']]);
        }
    }
}

foreach ($replies as &$r) $r['id'] = add_message($p['id'], 'bot', $r['body'], $r['qa_id'] ?? null, $r['score'] ?? null, !empty($r['crisis']), $r['llm'] ?? null);
unset($r);
$pdo->prepare('UPDATE participants SET last_active_at = NOW() WHERE id = ?')->execute([$p['id']]);

$out = array_map(fn($r) => ['id' => $r['id'], 'body' => $r['body'], 'crisis' => !empty($r['crisis'])], $replies);
json_out(['replies' => $out] + state(current_participant(), $style, $pool));
