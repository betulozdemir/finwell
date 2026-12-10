<?php
// CSV exports for analysis (SPSS / R / Excel). Researcher login required.
require __DIR__ . '/inc/bootstrap.php';
if (empty($_SESSION['admin'])) redirect('admin.php');

$type = $_GET['type'] ?? '';
$pdo = db();

switch ($type) {
    case 'participants':
        // One row per participant, including the individual screening item answers.
        $items = [];
        foreach (SCREENING as $topicItems) $items = [...$items, ...array_keys($topicItems)];
        $headers = ['code', 'style', 'topic', 'screening_score', 'screening_result', ...$items,
                    'safety_flag', 'user_messages', 'matched_answers', 'ended_at', 'final_satisfaction', 'final_reliability', 'rated_at',
                    'kvkk_consent_at', 'kvkk_version', 'created_at', 'last_active_at'];
        $answers = [];
        foreach ($pdo->query('SELECT participant_id, item_code, value FROM screening_answers') as $a) {
            $answers[$a['participant_id']][$a['item_code']] = $a['value'];
        }
        $rows = [];
        $parts = $pdo->query("
            SELECT p.*,
              (SELECT COUNT(*) FROM messages m WHERE m.participant_id = p.id AND m.sender = 'user') user_messages,
              (SELECT COUNT(*) FROM messages m WHERE m.participant_id = p.id AND m.sender = 'bot' AND m.qa_id IS NOT NULL) matched
            FROM participants p ORDER BY p.id");
        foreach ($parts as $p) {
            $row = [$p['code'], $p['style'], $p['topic'], $p['screening_score'], $p['screening_result']];
            foreach ($items as $i) $row[] = $answers[$p['id']][$i] ?? '';
            $rows[] = [...$row, $p['safety_flag'], $p['user_messages'], $p['matched'], $p['ended_at'], $p['final_satisfaction'], $p['final_reliability'], $p['rated_at'],
                       $p['kvkk_consent_at'], $p['kvkk_version'], $p['created_at'], $p['last_active_at']];
        }
        break;

    case 'messages':
        $headers = ['participant', 'style', 'topic', 'sender', 'message', 'qa_item', 'qa_is_original', 'match_score', 'llm_model', 'is_crisis', 'created_at'];
        $rows = $pdo->query("
            SELECT p.code, p.style, p.topic, m.sender, m.body, q.item, q.is_original, m.match_score, m.llm_model, m.is_crisis, m.created_at
            FROM messages m JOIN participants p ON p.id = m.participant_id LEFT JOIN qa_pool q ON q.id = m.qa_id
            ORDER BY m.participant_id, m.id")->fetchAll(PDO::FETCH_NUM);
        break;

    default:
        http_response_code(400);
        exit('Unknown export type.');
}

header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"{$type}_" . date('Ymd_His') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly
fputcsv($out, $headers);
foreach ($rows as $r) fputcsv($out, $r);
fclose($out);
