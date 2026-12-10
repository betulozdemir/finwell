<?php
/**
 * Settings. Every value can be overridden by an environment variable of the same name
 * (used on Vercel: Project → Settings → Environment Variables).
 * Local secrets (e.g. ADMIN_PASSWORD) go in config.local.php, which is not committed to git.
 */
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';

function cfg(string $name, $default) {
    if (defined($name)) return;
    $v = getenv($name);
    if ($v === false || $v === '') { define($name, $default); return; }
    if (is_bool($default))  $v = in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    elseif (is_int($default))   $v = (int)$v;
    elseif (is_float($default)) $v = (float)$v;
    define($name, $v);
}

// ---- Database ----
cfg('DB_HOST', '127.0.0.1');
cfg('DB_PORT', 3306);
cfg('DB_NAME', 'mh_chatbot');
cfg('DB_USER', 'root');
cfg('DB_PASS', '');
cfg('DB_SSL', false);                      // true for cloud databases that require TLS (TiDB Cloud, Aiven, ...)

// ---- Sessions ----
// 'files' = PHP default (local server); 'db' = stored in MySQL (required on Vercel, where each request may hit another instance).
cfg('SESSION_DRIVER', getenv('VERCEL') ? 'db' : 'files');

// ---- Study settings ----
cfg('APP_NAME', 'FinWell');                // chatbot name shown in the UI
cfg('APP_TIMEZONE', 'Europe/Istanbul');
cfg('SUGGESTION_COUNT', 6);                // suggested-question chips shown under the chat
cfg('MATCH_THRESHOLD', 0.22);              // 0..1, lower = more lenient matching

// ---- LLM (natural, human-like conversation) ----
cfg('LLM_ENABLED', true);                  // false = only the fixed question pool is used
// 'groq' = Groq cloud API (needs GROQ_API_KEY), 'ollama' = local Ollama. Default: groq if a key is set.
cfg('GROQ_API_KEY', '');
cfg('LLM_PROVIDER', GROQ_API_KEY !== '' ? 'groq' : 'ollama');
cfg('GROQ_MODEL', 'llama-3.3-70b-versatile');
cfg('OLLAMA_URL', 'http://127.0.0.1:11434');
cfg('OLLAMA_MODEL', 'qwen2.5:3b');         // small model that fits a CPU-only PC (~2 GB)
cfg('LLM_TIMEOUT', LLM_PROVIDER === 'groq' ? 25 : 90);   // seconds
// Matched pool questions: false = send the dataset answer word for word (controlled research stimulus),
// true = let the LLM rephrase it naturally (same information, assigned style) in the flow of the conversation.
cfg('LLM_ADAPT_POOL_ANSWERS', false);
// 'auto' = reply in the language the participant writes in; 'en' = always English.
cfg('LLM_REPLY_LANGUAGE', 'auto');

// ---- KVKK (Turkish Personal Data Protection Law) ----
// Fill these in before the study starts; they appear in the privacy notice shown to participants.
cfg('KVKK_CONTROLLER', '[Researcher name, University / Department]');   // data controller (veri sorumlusu)
cfg('KVKK_CONTACT', '[contact e-mail address]');                         // where participants send KVKK requests
cfg('KVKK_VERSION', '1.0');                                               // bump when the notice text changes

// ---- Researcher panel ----
cfg('ADMIN_PASSWORD', '');                 // empty = panel login disabled; set it in config.local.php or as an env variable
