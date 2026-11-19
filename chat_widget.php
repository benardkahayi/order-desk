<?php
// AB Store chat widget. On any page, just before the closing body tag, add a
// PHP block containing:   include 'chat_widget.php';
// (Do not write a PHP closing tag inside these comments: PHP would end the code there.)
// The page must call session_start() first (all Order Desk pages already do).
//
// Requires ai_config.php (copy ai_config.example.php). If it is missing, the
// widget is simply not shown, so pages never break.

if (!is_file(__DIR__ . '/ai_config.php')) {
    return;
}
require_once __DIR__ . '/ai_config.php';

$abc_logged_in = (($_SESSION['role'] ?? '') === 'customer');
$abc_name = $abc_logged_in ? ($_SESSION['customer_name'] ?? '') : '';
// Cache-busting: browsers reload the files when they change.
$abc_version = @filemtime(__DIR__ . '/assets/chat_widget.js') ?: '1';
?>
<link rel="stylesheet" href="assets/chat_widget.css?v=<?php echo $abc_version; ?>">
<div id="ab-chat"
     data-proxy="chat_proxy.php"
     data-lang="<?php echo htmlspecialchars(AI_DEFAULT_LANGUAGE); ?>"
     data-logged-in="<?php echo $abc_logged_in ? '1' : '0'; ?>"
     data-customer-name="<?php echo htmlspecialchars($abc_name); ?>"></div>
<script src="assets/chat_widget.js?v=<?php echo $abc_version; ?>" defer></script>
