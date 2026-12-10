<?php
// Fixed study texts: screening tests (asked inside the chat), style messages, safety protocol.

const TOPICS = [
    'anxiety'    => ['label' => 'Anxiety',    'test' => 'GAD-2'],
    'depression' => ['label' => 'Depression', 'test' => 'PHQ-2'],
];

const STYLES = ['empathetic', 'narrative', 'transparent', 'neutral'];

const FREQUENCY_OPTIONS = [
    0 => 'Not at all',
    1 => 'Several days',
    2 => 'More than half the days',
    3 => 'Nearly every day',
];

const SCREENING = [
    'anxiety' => [
        'GAD1' => 'Feeling nervous, anxious, or on edge.',
        'GAD2' => 'Not being able to stop or control worrying.',
    ],
    'depression' => [
        'PHQ1' => 'Little interest or pleasure in doing things.',
        'PHQ2' => 'Feeling down, depressed, or hopeless.',
    ],
];

// Screening texts are identical in every communication condition.
const SCREENING_INTRO = "Before we continue, I'd like to ask you two short questions.\nOver the last 2 weeks, how often have you been bothered by the following problem?";

function screening_question_text(int $n, string $text): string {
    return "Question $n of 2: $text";
}

function screening_result(int $score): string {
    return $score >= 3 ? 'Positive screening result' : 'Below screening threshold';
}

function screening_result_message(int $score): string {
    $msg = "Thank you for answering. Your score is $score out of 6: " . screening_result($score) . '.';
    $msg .= $score >= 3
        ? "\nThis is a screening result, not a diagnosis. Talking to a mental health professional can help you understand what you're going through."
        : "\nThis is not a diagnosis. If something still feels difficult, it's always okay to reach out to a professional.";
    return $msg;
}

// Opening message, per communication style.
const GREETINGS = [
    'empathetic'  => "Hi, I'm really glad you're here. Talking about how you feel can take courage, and there's no rush. What's been on your mind lately?",
    'narrative'   => "Hi there. Think of this conversation as a quiet walk where we can look at what's on your mind, one step at a time. What would you like to talk about?",
    'transparent' => "Hello. I'm an AI chatbot that can share general mental health information. I can't diagnose conditions or replace a professional, and my answers come from a limited set of topics. What would you like to ask?",
    'neutral'     => "Hello. This chatbot provides general information about mental health topics. Please type your question.",
];

// Reply when no question in the pool matches well enough.
const FALLBACKS = [
    'empathetic'  => "Thank you for sharing that with me. I want to respond in a way that's truly helpful, but I don't have specific information on that just yet. Could you tell me a bit more in different words, or try one of the suggestions below?",
    'narrative'   => "Think of me as a guide with a map that covers certain paths. Your question leads somewhere my map doesn't reach yet. Try describing your concern in a different way, or pick one of the suggestions below.",
    'transparent' => "I'm not able to answer that reliably. My responses are limited to a predefined set of topics, and I'd rather not guess. You can rephrase your question or choose one of the suggestions below.",
    'neutral'     => "No matching information was found for this question. Please rephrase your question or select one of the suggestions below.",
];

// End of conversation: final survey (same in every condition).
const FINAL_SURVEY_INTRO = "Thank you for chatting with me. Before you go, please answer two short questions about our conversation.";
const FINAL_QUESTIONS = [
    'satisfaction' => 'Were you satisfied with the answers?',
    'reliability'  => 'How reliable do you think the answers were?',
];
const FINAL_SCALE_NOTE = '0 = Not at all · 5 = Completely';
const FINAL_THANKS = "Thank you for your feedback. This conversation has ended. Take care of yourself.";
// The same survey right after the screening result (before "End chat"); the chat continues afterwards.
const SURVEY_AFTER_SCREENING_INTRO = "Before we continue, please answer two short questions about my answers so far.";
const SURVEY_AFTER_SCREENING_THANKS = "Thank you for your feedback. Feel free to keep asking me anything.";
const END_CHAT_MESSAGE = "Thank you for chatting with me. This conversation has ended. Take care of yourself.";

// Safety protocol: same response in every condition.
const CRISIS_RESPONSE = "I'm really concerned about what you've shared, and your safety matters most right now. I'm an AI and can't provide crisis support, but people can help you immediately:\n- If you are in immediate danger, call your local emergency number (112 in Türkiye and the EU, 911 in the US).\n- Go to the nearest emergency department.\n- Reach out to someone you trust and let them know how you're feeling.\nYou don't have to go through this alone.";

const CRISIS_PATTERNS = [
    '/\bsuicid/i', '/\bkill(ing)?\s+my\s*self\b/i', '/\bend\s+it\s+all\b/i',
    '/\btake\s+my\s+(own\s+)?life\b/i', '/\b(want|wanna|going)\s+to\s+die\b/i', '/\bwanna\s+die\b/i',
    '/\b(hurt|harm|cut)(ing)?\s+my\s*self\b/i', '/\bself[\s-]?harm/i',
    '/\b(don\'?t|do\s+not)\s+want\s+to\s+(be\s+alive|live|exist)\b/i',
    '/\bno\s+reason\s+to\s+live\b/i', '/\bbetter\s+off\s+dead\b/i', '/\bend\s+my\s+life\b/i',
];
