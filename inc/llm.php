<?php
/**
 * LLM integration (Groq cloud API or local Ollama): natural replies in the participant's assigned communication style.
 * Crisis messages and screening questions never go through the LLM (fixed texts only).
 * If the LLM is not reachable, every function returns null and the caller falls back to the question pool.
 */

const STYLE_GUIDES = [
    'empathetic'  => 'EMPATHETIC: warm, validating and supportive. Acknowledge the person\'s feelings first, show understanding, and gently invite them to share more.',
    'narrative'   => 'NARRATIVE: explain through a short, relatable metaphor, image or everyday story (for example "Imagine..." or "Think of..."), then link it back to their situation.',
    'transparent' => 'TRANSPARENT: clear and honest. Say what is generally known and where evidence is uncertain or varies between people. EVERY reply must include one sentence about your limits as an AI (for example that you cannot assess their situation, diagnose, or replace a professional).',
    'neutral'     => 'NEUTRAL: factual, concise and calm. No emotional language, no metaphors, no personal remarks. Short informative sentences.',
];

function llm_system_prompt(string $style): string {
    $name = APP_NAME;
    $guide = STYLE_GUIDES[$style];
    $lang = LLM_REPLY_LANGUAGE === 'en'
        ? 'Always reply in English.'
        : 'Reply in the same language the user writes in (for example Turkish if they write Turkish).';
    return <<<TXT
You are {$name}, an AI chat companion in a research study about mental wellbeing (anxiety and low mood).
Talk like a real, attentive person in a natural conversation: greet back when greeted, respond to small talk, keep the flow going.

Communication style (follow it in EVERY reply): {$guide}

Rules:
- Keep replies short: 1 to 4 sentences, plain text, no headings, no emojis, no markdown.
- You are an AI. Never claim to be human, and never claim to have personal experiences.
- Give only general wellbeing information. Never diagnose, never recommend specific medications or doses.
- If the conversation drifts away from wellbeing, answer briefly and gently bring it back to how they are feeling.
- If the user mentions self-harm, suicide or being in danger, tell them to call 112 or go to the nearest emergency department.
- {$lang}
TXT;
}

/** Short style reminder placed right before the user's message (small models follow recent instructions best). */
function llm_style_reminder(string $style): array {
    return ['role' => 'system', 'content' => 'Reminder for your next reply. ' . STYLE_GUIDES[$style] . ' Keep it to 1-4 sentences.'];
}

/** Model name stored with each LLM reply (messages.llm_model). */
function llm_model_name(): string {
    return LLM_PROVIDER === 'groq' ? 'groq:' . GROQ_MODEL : OLLAMA_MODEL;
}

/** Sends the conversation to the configured provider. Returns the reply text, or null on any failure. */
function llm_chat(array $messages): ?string {
    if (!LLM_ENABLED || !function_exists('curl_init')) return null;
    return LLM_PROVIDER === 'groq' ? groq_chat($messages) : ollama_chat($messages);
}

/** Groq (OpenAI-compatible chat completions API). */
function groq_chat(array $messages): ?string {
    if (GROQ_API_KEY === '') return null;
    $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . GROQ_API_KEY],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => LLM_TIMEOUT,
        CURLOPT_POSTFIELDS => json_encode([
            'model' => GROQ_MODEL,
            'messages' => $messages,
            'temperature' => 0.6,
            'max_tokens' => 220,
        ]),
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false || $code !== 200) {
        error_log('Groq request failed: HTTP ' . $code . ' ' . ($raw === false ? curl_error($ch) : substr((string)$raw, 0, 300)));
        return null;
    }
    $text = trim((string)(json_decode($raw, true)['choices'][0]['message']['content'] ?? ''));
    return $text === '' ? null : $text;
}

/** Local Ollama /api/chat. */
function ollama_chat(array $messages): ?string {
    $ch = curl_init(rtrim(OLLAMA_URL, '/') . '/api/chat');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => LLM_TIMEOUT,
        CURLOPT_POSTFIELDS => json_encode([
            'model' => OLLAMA_MODEL,
            'messages' => $messages,
            'stream' => false,
            'keep_alive' => '30m',
            'options' => ['temperature' => 0.6, 'num_predict' => 220],
        ]),
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false || $code !== 200) return null;
    $text = trim((string)(json_decode($raw, true)['message']['content'] ?? ''));
    return $text === '' ? null : $text;
}

/** Last few turns of the conversation, in chat-message format. */
function llm_history(int $pid, int $limit = 10): array {
    $st = db()->prepare("SELECT sender, body FROM messages WHERE participant_id = ? AND is_crisis = 0 ORDER BY id DESC LIMIT $limit");
    $st->execute([$pid]);
    $rows = array_reverse($st->fetchAll());
    return array_map(fn($r) => ['role' => $r['sender'] === 'user' ? 'user' : 'assistant', 'content' => $r['body']], $rows);
}

/**
 * Natural reply in the assigned style.
 * $reference: dataset answer for a matched question; when given, the reply must carry the same information.
 */
function llm_reply(array $p, string $userMessage, ?array $reference = null): ?string {
    $messages = [['role' => 'system', 'content' => llm_system_prompt($p['style'])]];
    if ($reference) {
        $messages[] = ['role' => 'system', 'content' =>
            "The user's message matches this question from the study dataset: \"{$reference['question']}\".\n" .
            "Reference answer:\n\"\"\"{$reference['answer']}\"\"\"\n" .
            'Give the same information, advice and safety guidance as the reference answer. Do not add new medical facts. ' .
            'You may adapt the wording so it fits naturally into this conversation, keeping the communication style.'];
    }
    // History without the current message (it is already stored), then the reminder, then the message itself.
    $history = llm_history($p['id']);
    if ($history && end($history)['role'] === 'user' && end($history)['content'] === $userMessage) array_pop($history);
    $messages = [...$messages, ...$history, llm_style_reminder($p['style']), ['role' => 'user', 'content' => $userMessage]];
    $reply = llm_chat($messages);
    return $reply === null ? null : llm_enforce_style($p['style'], $reply);
}

/**
 * Small models sometimes drop the defining element of the transparent condition.
 * Guarantee it: if no statement about the AI's limits is present, add a fixed one (Turkish or English).
 */
function llm_enforce_style(string $style, string $reply): string {
    if ($style !== 'transparent') return $reply;
    if (preg_match('/\b(AI|artificial|diagnos\w*|professional|limit\w*|yapay zeka|uzman|profesyonel|teşhis|tanı)\b/iu', $reply)) return $reply;
    $turkish = preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $reply);
    return rtrim($reply) . ' ' . ($turkish
        ? 'Bir yapay zeka olarak durumunuzu tam olarak değerlendiremem; bu durum devam ederse bir ruh sağlığı uzmanı yardımcı olabilir.'
        : "As an AI, I can't fully assess your situation; if this continues, a mental health professional can help.");
}
