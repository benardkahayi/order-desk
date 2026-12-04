<?php
// Shared helpers for the AI admin pages (ai_requests.php, ai_cases.php, ...).
//
// The pages show data stored by the AB Store AI service (sourcing requests,
// support cases, email handoffs, answer feedback). They call its staff API
// (/api/admin/*) from this server with AI_ADMIN_KEY; browsers never see the key.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Works whether the admin pages sit next to admin_login.php (as in this repo) or
// in an admin/ folder below it (admin_login.php redirects to admin/admin_dashboard.php).
define('AI_SITE_ROOT', is_file(__DIR__ . '/admin_login.php') ? __DIR__ : dirname(__DIR__));
define('AI_ROOT_PREFIX', AI_SITE_ROOT === __DIR__ ? '' : '../');

if (!isset($_SESSION['admin_logged_in']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ' . AI_ROOT_PREFIX . 'admin_login.php');
    exit;
}

require_once (is_file(__DIR__ . '/ai_config.php') ? __DIR__ : AI_SITE_ROOT) . '/ai_config.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const AI_ADMIN_TIMEOUT_SECONDS = 15;

// Staff-facing labels (Kiswahili).
const AI_SOURCING_LABELS = [
    'active' => 'Zinazoendelea', 'all' => 'Zote',
    'new' => 'Mpya', 'reviewing' => 'Inakaguliwa', 'quoted' => 'Bei imetumwa',
    'confirmed' => 'Imethibitishwa', 'purchased' => 'Imenunuliwa', 'shipped' => 'Imesafirishwa',
    'arrived' => 'Imefika Tanzania', 'collected' => 'Imechukuliwa', 'cancelled' => 'Imesitishwa',
];
const AI_CASE_LABELS = [
    'active' => 'Zinazoendelea', 'all' => 'Zote',
    'open' => 'Wazi', 'in_progress' => 'Inashughulikiwa', 'resolved' => 'Imetatuliwa',
];
const AI_REASON_LABELS = [
    'payment' => 'Malipo', 'refund' => 'Kurudishiwa pesa', 'complaint' => 'Malalamiko',
    'order_status' => 'Hali ya oda', 'human_requested' => 'Ameomba mhudumu',
    'ai_unavailable' => 'AI haikupatikana', 'other' => 'Mengine',
];
const AI_SHIPPING_LABELS = ['air' => 'Anga', 'sea' => 'Bahari', 'undecided' => 'Bado hajaamua'];

function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function label(array $labels, ?string $key): string
{
    return h($labels[$key] ?? $key);
}

function valid_reference(string $reference, string $prefix): bool
{
    return (bool) preg_match('/^' . $prefix . '-[2-9A-HJKMNP-Z]{8}$/', strtoupper($reference));
}

/** Only http(s) links are made clickable. */
function web_link(string $url): ?string
{
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $url : null;
}

// --- CSRF protection for every form ---------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['ai_admin_csrf'])) {
        $_SESSION['ai_admin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['ai_admin_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function require_valid_post(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('Fomu imeisha muda. Rudi nyuma, pakia upya ukurasa na ujaribu tena.');
    }
}

// --- Calls to the AI service staff API -------------------------------------
/**
 * Returns [HTTP status, decoded JSON or null]. Status 0 means the AI service
 * could not be reached. Never throws.
 */
function ai_admin_call(string $method, string $path, array $query = [], ?array $body = null): array
{
    if (!defined('AI_ADMIN_KEY') || AI_ADMIN_KEY === '') {
        return [0, null];
    }
    $url = rtrim(AI_SERVICE_URL, '/') . '/api/admin' . $path . ($query ? '?' . http_build_query($query) : '');
    $ch = curl_init($url);
    $options = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Admin-Key: ' . AI_ADMIN_KEY],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => AI_ADMIN_TIMEOUT_SECONDS,
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false) {
        error_log("ai_admin: AI service unreachable ($method $path)");
        return [0, null];
    }
    if ($status === 401) {
        error_log("ai_admin: AI service refused the admin key (HTTP $status); check AI_ADMIN_KEY and ADMIN_API_KEY");
    }
    return [$status, json_decode($raw, true)];
}

/** Message for a failed call, or null when it worked. */
function ai_error(int $status): ?string
{
    if ($status >= 200 && $status < 300) {
        return null;
    }
    if ($status === 0) {
        return 'Huduma ya AI haipatikani kwa sasa (au AI_ADMIN_KEY haijawekwa kwenye ai_config.php). Jaribu tena baadaye.';
    }
    if ($status === 401 || $status === 404) {
        return 'Huduma ya AI imekataa ufunguo (AI_ADMIN_KEY). Hakikisha ni sawa na ADMIN_API_KEY kwenye Railway.';
    }
    return "Hitilafu kutoka huduma ya AI (HTTP $status).";
}

function status_badge(string $status, array $labels): string
{
    $done = in_array($status, ['collected', 'resolved', 'cancelled'], true);
    $class = $done ? 'bg-success' : ($status === 'new' || $status === 'open' ? 'bg-primary' : 'bg-secondary');
    return '<span class="badge ' . $class . '">' . label($labels, $status) . '</span>';
}

function reason_badge(string $reason, bool $priority): string
{
    $class = $priority ? 'bg-warning text-dark' : 'bg-light text-dark border';
    return '<span class="badge ' . $class . '">' . label(AI_REASON_LABELS, $reason) . ($priority ? ' · haraka' : '') . '</span>';
}

function pager(int $page, int $pages, array $params): string
{
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="d-flex gap-3 align-items-center mt-3">';
    if ($page > 1) {
        $html .= '<a href="?' . h(http_build_query($params + ['page' => $page - 1])) . '">← Mpya zaidi</a>';
    }
    $html .= '<span class="text-muted">Ukurasa ' . $page . ' kati ya ' . $pages . '</span>';
    if ($page < $pages) {
        $html .= '<a href="?' . h(http_build_query($params + ['page' => $page + 1])) . '">Za zamani →</a>';
    }
    return $html . '</nav>';
}

// --- Page layout (same look as admin_dashboard.php) -------------------------
function page_start(string $title, string $active): void
{
    $links = [
        // Same links as the sidebar in admin_dashboard.php, then the AI pages.
        'admin_dashboard.php' => ['fa-tachometer-alt', 'Dashboard'],
        'add_customer.php' => ['fa-user-plus', 'Ingiza Mteja'],
        'customers.php' => ['fa-users', 'Wateja'],
        'add_order.php' => ['fa-shopping-cart', 'Ingiza Oda'],
        'orders.php' => ['fa-clipboard-list', 'Oda'],
        'payments.php' => ['fa-money-bill-wave', 'Malipo'],
        'refunds.php' => ['fa-undo', 'Rudi Fedha'],
        'ai_requests.php' => ['fa-search', 'Maombi ya Bidhaa (AI)'],
        'ai_cases.php' => ['fa-headset', 'Msaada kwa Wateja (AI)'],
        'ai_handoffs.php' => ['fa-envelope', 'Maombi kwa Email (AI)'],
        'ai_feedback.php' => ['fa-comment-dots', 'Maoni kuhusu AI'],
    ];
    ?>
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?> - Order Desk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; font-family: 'Segoe UI', sans-serif; }
        .sidebar { width: 250px; background: linear-gradient(180deg, #2c3e50 0%, #1a252f 100%);
                   position: fixed; height: 100vh; color: white; overflow-y: auto; }
        .sidebar a { color: #ecf0f1; padding: 12px 20px; text-decoration: none; display: block;
                     border-left: 3px solid transparent; transition: all 0.3s; }
        .sidebar a:hover, .sidebar a.active { background: #34495e; border-left: 3px solid #3498db; padding-left: 25px; }
        .main-content { margin-left: 250px; padding: 20px; }
        .table th { background-color: #2c3e50; color: white; }
        .pre { white-space: pre-wrap; overflow-wrap: anywhere; }
        .msg { padding: 8px 12px; border-radius: 8px; margin: 6px 0; background: #eef1f5; }
        .msg.ai { background: #e6f5ee; }
        .msg b { display: block; font-size: 12px; color: #5d6676; }
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
        }
    </style>
</head>
<body>
<div class="sidebar">
    <div class="p-3">
        <div class="text-center mb-3">
            <i class="fas fa-cogs fa-2x text-primary mb-2"></i>
            <h5 class="mt-2">Admin Panel</h5>
            <p class="small text-muted"><?= h($_SESSION['admin_name'] ?? '') ?></p>
        </div>
        <nav class="mt-3">
            <?php foreach ($links as $href => [$icon, $text]): ?>
                <a href="<?= h($href) ?>" class="<?= $href === $active ? 'active' : '' ?>">
                    <i class="fas <?= h($icon) ?> me-2"></i> <?= h($text) ?>
                </a>
            <?php endforeach; ?>
            <hr class="bg-light">
            <a href="<?= h(AI_ROOT_PREFIX) ?>admin_logout.php" class="text-danger"><i class="fas fa-sign-out-alt me-2"></i> Ondoka</a>
        </nav>
    </div>
</div>
<div class="main-content">
    <h2 class="text-primary mb-4"><?= h($title) ?></h2>
    <?php
}

function page_end(): void
{
    echo "</div>\n</body>\n</html>\n";
}

function filter_links(string $current, array $options, array $labels, string $param = 'status', array $keep = []): string
{
    $html = '<div class="d-flex flex-wrap gap-2 mb-3">';
    foreach ($options as $option) {
        $class = $option === $current ? 'btn-primary' : 'btn-outline-secondary';
        $html .= '<a class="btn btn-sm ' . $class . '" href="?' . h(http_build_query([$param => $option] + $keep)) . '">'
            . label($labels, $option) . '</a>';
    }
    return $html . '</div>';
}

function error_box(?string $message): void
{
    if ($message !== null) {
        echo '<div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> ' . h($message) . '</div>';
    }
}
