<?php
// ---- Database ----
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'mh_chatbot');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---- Study settings ----
define('APP_NAME', 'FinWell');               // chatbot name shown in the UI
define('APP_TIMEZONE', 'Europe/Istanbul');
define('SUGGESTION_COUNT', 6);               // suggested-question chips shown under the chat
define('MATCH_THRESHOLD', 0.22);             // 0..1, lower = more lenient matching
// ---- Ollama (local LLM for natural, human-like conversation) ----
define('LLM_ENABLED', true);                         // false = only the fixed question pool is used
define('OLLAMA_URL', 'http://127.0.0.1:11434');
define('OLLAMA_MODEL', 'qwen2.5:3b');                // small model that fits this PC (CPU, ~2 GB)
define('LLM_TIMEOUT', 90);                           // seconds; CPU inference can be slow
// Matched pool questions: false = send the dataset answer word for word (controlled research stimulus),
// true = let the LLM rephrase it naturally (same information, assigned style) in the flow of the conversation.
define('LLM_ADAPT_POOL_ANSWERS', false);
// 'auto' = reply in the language the participant writes in; 'en' = always English.
define('LLM_REPLY_LANGUAGE', 'auto');

// ---- KVKK (Turkish Personal Data Protection Law) ----
// Fill these in before the study starts; they appear in the privacy notice shown to participants.
define('KVKK_CONTROLLER', '[Researcher name, University / Department]');   // data controller (veri sorumlusu)
define('KVKK_CONTACT', '[contact e-mail address]');                         // where participants send KVKK requests
define('KVKK_VERSION', '1.0');                                               // bump when the notice text changes

define('ADMIN_PASSWORD', 'change-me');     // researcher panel password
