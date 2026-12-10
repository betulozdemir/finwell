<?php
/**
 * Matches a free-text user message to the closest question in the pool.
 * Weighted cosine similarity over normalised tokens; keyword tokens count double.
 */

const STOPWORDS = ['i','me','my','myself','we','you','your','it','its','is','am','are','was','were','be','been','being',
    'do','does','did','doing','a','an','the','and','or','but','if','of','at','by','for','with','about','to','from','in',
    'on','so','than','too','very','can','could','should','would','will','just','that','this','these','those','what',
    'why','how','when','where','who','which','im','ive','dont','cant','have','has','had','there','them','they','he',
    'she','any','some','all','even','really','much','get','got','feel','feeling','feels','thing','things','anything',
    'everything','something','always','also','because','like','what','whats','not','no','yes','again','more','most'];

// word => canonical word (both sides then go through mt_stem, so values must be plain words)
const SYNONYMS = [
    'anxious' => 'anxiety', 'nervous' => 'anxiety', 'worried' => 'worry', 'worrying' => 'worry', 'worries' => 'worry',
    'panicking' => 'panic', 'sad' => 'depress', 'down' => 'depress', 'depressed' => 'depress', 'depression' => 'depress',
    'insomnia' => 'sleep', 'sleeping' => 'sleep', 'night' => 'sleep', 'tired' => 'fatigue',
    'exhausted' => 'exhaust', 'exhaustion' => 'exhaust', 'alone' => 'lonely', 'loneliness' => 'lonely',
    'pills' => 'medication', 'pill' => 'medication', 'meds' => 'medication', 'medicine' => 'medication',
    'antidepressants' => 'antidepressant', 'therapist' => 'psychologist', 'counselor' => 'psychologist',
    'therapy' => 'psychotherapy', 'doctor' => 'professional', 'coffee' => 'caffeine',
    'workout' => 'exercise', 'sport' => 'exercise', 'sports' => 'exercise', 'gym' => 'exercise', 'running' => 'exercise',
    'chatbot' => 'ai', 'bot' => 'ai', 'hopelessness' => 'hopeless', 'useless' => 'worthless', 'burden' => 'worthless',
    'motivated' => 'motivation', 'unmotivated' => 'motivation', 'cure' => 'treatment', 'cured' => 'treatment',
    'treatable' => 'treatment', 'treat' => 'treatment', 'overthinking' => 'overthink',
    'procrastinate' => 'postpone', 'procrastinating' => 'postpone', 'procrastination' => 'postpone',
    'eating' => 'appetite', 'weight' => 'appetite', 'friends' => 'friend', 'people' => 'social',
    'gad' => 'generalized',
];

function mt_tokens(string $text): array {
    $text = strtolower(str_replace(["'", '’'], '', $text));
    $words = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $out = [];
    foreach ($words as $w) {
        if (strlen($w) < 2 || in_array($w, STOPWORDS, true)) continue;
        $w = mt_stem(SYNONYMS[$w] ?? $w);
        $out[] = $w;
    }
    return $out;
}

function mt_stem(string $w): string {
    foreach (['ingly', 'ing', 'edly', 'ed', 'ies', 'ness', 'ly', 'es', 's', 'y', 'e'] as $suf) {
        if (strlen($w) > strlen($suf) + 3 && str_ends_with($w, $suf)) return substr($w, 0, -strlen($suf));
    }
    return $w;
}

// Topic words appear in almost every question, so they say little about which one is meant.
const LOW_WEIGHT_TOKENS = ['anxiet' => 0.3, 'depres' => 0.3];  // stemmed forms

function mt_vector(array $tokens, float $weight = 1.0, array $vec = []): array {
    foreach ($tokens as $t) $vec[$t] = ($vec[$t] ?? 0) + $weight * (LOW_WEIGHT_TOKENS[$t] ?? 1.0);
    return $vec;
}

function mt_cosine(array $a, array $b): float {
    $dot = 0; $na = 0; $nb = 0;
    foreach ($a as $k => $v) { $na += $v * $v; if (isset($b[$k])) $dot += $v * $b[$k]; }
    foreach ($b as $v) $nb += $v * $v;
    return ($na && $nb) ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
}

/** @return array{0: ?array, 1: float}  best pool row and its score */
function match_question(string $message, array $pool): array {
    $norm = fn($s) => trim(preg_replace('/\s+/', ' ', strtolower($s)));
    $user = mt_vector(mt_tokens($message));
    $best = null; $bestScore = 0.0;
    foreach ($pool as $row) {
        if ($norm($row['question']) === $norm($message)) return [$row, 1.0];   // suggestion chip clicked
        $vec = mt_vector(mt_tokens($row['question']));
        $vec = mt_vector(mt_tokens($row['keyword']), 2.0, $vec);
        $s = mt_cosine($user, $vec);
        if ($s > $bestScore) { $bestScore = $s; $best = $row; }
    }
    return [$best, round($bestScore, 2)];
}

function is_crisis(string $message): bool {
    foreach (CRISIS_PATTERNS as $p) if (preg_match($p, $message)) return true;
    return false;
}
