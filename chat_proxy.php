<?php
// Relay between the chat widget (browser) and the AB Store AI service.
//
// - The AI service key stays on the server; browsers never see it.
// - The chat session ID is created here (random, per visitor), never by the browser.
// - Only known actions and fields are forwarded.
// - Logged-in customers' name and phone come from their Order Desk session.

session_start();
require_once __DIR__ . '/ai_config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const MAX_BODY_BYTES = 16384;
const RATE_LIMIT_MESSAGES = 20;     // per visitor ...
const RATE_LIMIT_WINDOW = 300;      // ... per 5 minutes
const AI_TIMEOUT_SECONDS = 60;      // AI answers can take several seconds

$MESSAGES = [
    'sw' => [
        'unavailable' => 'Samahani, msaidizi hapatikani kwa sasa. Tafadhali jaribu tena baadaye.',
        'rate_limited' => 'Umetuma ujumbe mwingi kwa muda mfupi. Tafadhali subiri dakika chache.',
        'bad_request' => 'Ombi si sahihi.',
    ],
    'en' => [
        'unavailable' => 'Sorry, the assistant is unavailable right now. Please try again later.',
        'rate_limited' => 'You have sent many messages in a short time. Please wait a few minutes.',
        'bad_request' => 'Invalid request.',
    ],
];

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function text_field(array $input, string $key, int $max): ?string
{
    if (!isset($input[$key]) || !is_string($input[$key])) {
        return null;
    }
    $value = trim($input[$key]);
    return $value === '' ? null : mb_substr($value, 0, $max);
}

// --- Basic request checks -------------------------------------------------
$language = AI_DEFAULT_LANGUAGE;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['detail' => $MESSAGES[$language]['bad_request']]);
}

// Reject requests sent from other websites (cross-site request forgery).
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $origin_host = parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '');
    if (strcasecmp($origin_host, $_SERVER['HTTP_HOST'] ?? '') !== 0) {
        respond(403, ['detail' => $MESSAGES[$language]['bad_request']]);
    }
}

$raw = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
if ($raw === false || strlen($raw) > MAX_BODY_BYTES) {
    respond(413, ['detail' => $MESSAGES[$language]['bad_request']]);
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    respond(400, ['detail' => $MESSAGES[$language]['bad_request']]);
}

if (in_array($input['language'] ?? '', ['en', 'sw'], true)) {
    $language = $input['language'];
}
$action = $input['action'] ?? '';

// --- Chat session ID: random, created and kept on the server --------------
if ($action === 'reset' || empty($_SESSION['ai_chat_session'])) {
    $_SESSION['ai_chat_session'] = 'web-' . bin2hex(random_bytes(16));
}
$session_id = $_SESSION['ai_chat_session'];

if ($action === 'reset') {
    respond(200, ['reset' => true]);
}

// --- Rate limit per visitor -------------------------------------------------
$now = time();
$recent = array_filter($_SESSION['ai_requests'] ?? [], fn($t) => $t > $now - RATE_LIMIT_WINDOW);
if (count($recent) >= RATE_LIMIT_MESSAGES) {
    respond(429, ['detail' => $MESSAGES[$language]['rate_limited']]);
}
$recent[] = $now;
$_SESSION['ai_requests'] = array_values($recent);

// Logged-in Order Desk customer (trusted: comes from the server session).
$customer = (($_SESSION['role'] ?? '') === 'customer')
    ? ['name' => $_SESSION['customer_name'] ?? '', 'phone' => $_SESSION['customer_phone'] ?? '']
    : null;

// Release the session lock: other pages stay usable while the AI is thinking.
session_write_close();

// --- Build the request for the AI service (allow-listed fields only) ------
switch ($action) {
    case 'chat':
        $question = text_field($input, 'question', 2000);
        if ($question === null) {
            respond(400, ['detail' => $MESSAGES[$language]['bad_request']]);
        }
        $path = '/api/support/chat';
        $payload = ['question' => $question, 'session_id' => $session_id, 'language' => $language];
        break;

    case 'feedback':
        if (!isset($input['helpful']) || !is_bool($input['helpful'])) {
            respond(400, ['detail' => $MESSAGES[$language]['bad_request']]);
        }
        $path = '/api/feedback';
        $payload = [
            'session_id' => $session_id,
            'helpful' => $input['helpful'],
            'comment' => text_field($input, 'comment', 1000),
            'question' => text_field($input, 'question', 2000),
            'answer' => text_field($input, 'answer', 8000),
            'language' => $language,
        ];
        break;

    case 'handoff':
        $path = '/api/support/handoff';
        $payload = [
            // Logged-in customers: identity from their session, not from the browser.
            'name' => $customer['name'] ?? text_field($input, 'name', 120),
            'phone' => $customer['phone'] ?? text_field($input, 'phone', 30),
            'email' => text_field($input, 'email', 254),
            'reason' => text_field($input, 'reason', 30) ?? 'other',
            'summary' => text_field($input, 'summary', 2000),
            'session_id' => $session_id,
            'language' => $language,
        ];
        break;

    default:
        respond(400, ['detail' => $MESSAGES[$language]['bad_request']]);
}

// --- Forward to the AI service --------------------------------------------
$ch = curl_init(rtrim(AI_SERVICE_URL, '/') . $path);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-AB-Store-Key: ' . AI_SERVICE_KEY,
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => AI_TIMEOUT_SECONDS,
]);
$body = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($body === false || $status === 0) {
    error_log("chat_proxy: AI service unreachable ($action): $error");
    respond(502, ['detail' => $MESSAGES[$language]['unavailable']]);
}
if ($status === 401) {
    // Wrong or missing key: a configuration problem, not the customer's fault.
    error_log('chat_proxy: AI service rejected the key; check AI_SERVICE_KEY');
    respond(502, ['detail' => $MESSAGES[$language]['unavailable']]);
}

$decoded = json_decode($body, true);
if (!is_array($decoded)) {
    respond(502, ['detail' => $MESSAGES[$language]['unavailable']]);
}
if ($status >= 500) {
    respond($status, ['detail' => $decoded['detail'] ?? $MESSAGES[$language]['unavailable']]);
}

// Tell the widget whether the customer is logged in (no personal data).
if ($action === 'handoff' || $action === 'chat') {
    $decoded['logged_in'] = $customer !== null;
}
respond($status, $decoded);
