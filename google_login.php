<?php
/**
 * Orbit - Google OAuth 2.0 Login Initiator
 * Redirects user to Google OAuth consent screen with CSRF state token.
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/helpers/auth.php';

requireGuest();

// Check if credentials are still placeholders
if (in_array(GOOGLE_CLIENT_ID, ['', 'YOUR_GOOGLE_CLIENT_ID', 'YOUR_GOOGLE_CLIENT_ID_HERE'], true)) {
    // Show friendly configuration screen
    ?>
    <!DOCTYPE html>
    <html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Google OAuth Setup &bull; Orbit</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
        <style>
            body {
                background-color: #0c0f1d;
                color: #f1f5f9;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1.5rem;
            }
            .card-setup {
                max-width: 540px;
                background: rgba(22, 27, 46, 0.85);
                border: 1px solid rgba(99, 102, 241, 0.3);
                border-radius: 1rem;
                padding: 2rem;
                box-shadow: 0 16px 36px rgba(0, 0, 0, 0.5);
            }
            code {
                color: #38bdf8;
                background: rgba(15, 23, 42, 0.6);
                padding: 0.2rem 0.4rem;
                border-radius: 4px;
            }
        </style>
    </head>
    <body>
        <div class="card-setup text-center">
            <div class="mb-3 text-warning">
                <i class="bi bi-shield-lock fs-1"></i>
            </div>
            <h4 class="fw-bold mb-2">Google OAuth Credentials Required</h4>
            <p class="text-secondary small mb-4">
                To connect real Google Sign-In, enter your Google Cloud OAuth credentials in <code>config/config.php</code>.
            </p>

            <div class="text-start bg-black bg-opacity-40 p-3 rounded-3 mb-4 small">
                <div class="text-muted mb-2"><strong>Required steps:</strong></div>
                <ol class="ps-3 mb-0 text-secondary">
                    <li class="mb-1">Go to <a href="https://console.cloud.google.com/apis/credentials" target="_blank" class="text-info text-decoration-none">Google Cloud Console</a>.</li>
                    <li class="mb-1">Create an OAuth 2.0 Web Application client.</li>
                    <li class="mb-1">Set Authorized Redirect URI to: <br><code><?= htmlspecialchars(GOOGLE_REDIRECT_URI) ?></code></li>
                    <li>Paste your <code>Client ID</code> & <code>Client Secret</code> into <code>config/config.php</code>.</li>
                </ol>
            </div>

            <div class="d-flex gap-2 justify-content-center">
                <a href="login.php" class="btn btn-outline-secondary btn-sm px-3">
                    <i class="bi bi-arrow-left me-1"></i> Back to Login
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Generate state token for CSRF protection during OAuth flow
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state'] = $state;

$params = [
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'access_type'   => 'online',
    'prompt'        => 'select_account'
];

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
header('Location: ' . $authUrl);
exit;
