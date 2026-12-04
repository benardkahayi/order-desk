<?php
// Copy this file to ai_config.php and fill in real values.
// ai_config.php is listed in .gitignore: never commit the real key.

// Base URL of the AB Store AI service (FastAPI), without a trailing slash.
// Must be HTTPS in production, e.g. https://ai.example.com
define('AI_SERVICE_URL', 'http://127.0.0.1:8000');

// Same value as API_KEY in the AI service's .env (sent in the X-API-Key header).
define('AI_SERVICE_KEY', 'paste-the-shared-key-here');

// Staff key for the AI admin pages (ai_requests.php, ai_cases.php, ...): same value
// as ADMIN_API_KEY on the AI service (at least 32 characters, NOT the same as
// AI_SERVICE_KEY). Leave empty to hide the AI admin data.
define('AI_ADMIN_KEY', '');

// Default chat language for this website: 'sw' or 'en'.
define('AI_DEFAULT_LANGUAGE', 'sw');
