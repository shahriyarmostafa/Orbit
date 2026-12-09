<?php
/**
 * Orbit - Google OAuth 2.0 Callback Handler
 * Receives authorization code, exchanges it for access token,
 * fetches user profile, and logs the user into Orbit.
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/classes/User.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Verify CSRF state token
$receivedState = $_GET['state'] ?? '';
$savedState    = $_SESSION['oauth_state'] ?? '';
unset($_SESSION['oauth_state']);

if (empty($receivedState) || empty($savedState) || !hash_equals($savedState, $receivedState)) {
    header('Location: login.php?error=' . urlencode('Authentication session expired or invalid state. Please try again.'));
    exit;
}

// 2. Check for Google error response
if (!empty($_GET['error'])) {
    $errorMsg = $_GET['error_description'] ?? $_GET['error'];
    header('Location: login.php?error=' . urlencode('Google sign-in was cancelled or encountered an error: ' . $errorMsg));
    exit;
}

$code = $_GET['code'] ?? '';
if (empty($code)) {
    header('Location: login.php?error=' . urlencode('Authorization code missing from Google callback.'));
    exit;
}

/**
 * Universal HTTP request helper supporting both cURL and native stream context fallback
 */
function sendHttpRequest(string $url, string $method = 'GET', array $params = [], array $headers = []): ?string {
    $verifySsl = str_starts_with(BASE_URL, 'https://') || file_exists('/etc/ssl/certs/ca-certificates.crt');

    if (function_exists('curl_init')) {
        $ch = curl_init();
        $options = [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0
        ];

        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($params);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        if (!empty($headers)) {
            $options[CURLOPT_HTTPHEADER] = $headers;
        }

        curl_setopt_array($ch, $options);
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($httpCode === 200 && $result !== false) ? $result : null;
    }

    // Native PHP HTTP stream fallback (works when cURL extension is not loaded)
    $headerLines = [];
    $content = null;

    if ($method === 'POST') {
        $content = http_build_query($params);
        $headerLines[] = "Content-Type: application/x-www-form-urlencoded";
        $headerLines[] = "Content-Length: " . strlen($content);
    }

    foreach ($headers as $h) {
        $headerLines[] = $h;
    }

    $context = stream_context_create([
        'http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headerLines) . "\r\n",
            'content'       => $content,
            'timeout'       => 15,
            'ignore_errors' => true
        ],
        'ssl' => [
            'verify_peer'      => $verifySsl,
            'verify_peer_name' => $verifySsl
        ]
    ]);

    $result = @file_get_contents($url, false, $context);
    if ($result !== false && isset($http_response_header[0]) && str_contains($http_response_header[0], '200')) {
        return $result;
    }

    return null;
}

// 3. Exchange authorization code for access token
$tokenUrl = 'https://oauth2.googleapis.com/token';
$tokenParams = [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
];

$response = sendHttpRequest($tokenUrl, 'POST', $tokenParams);

if (!$response) {
    header('Location: login.php?error=' . urlencode('Failed to communicate with Google authentication servers.'));
    exit;
}

$tokenData = json_decode($response, true);
$accessToken = $tokenData['access_token'] ?? '';

if (empty($accessToken)) {
    header('Location: login.php?error=' . urlencode('No access token received from Google.'));
    exit;
}

// 4. Fetch user profile from Google UserInfo endpoint
$userInfoUrl = 'https://www.googleapis.com/oauth2/v3/userinfo';
$userResponse = sendHttpRequest($userInfoUrl, 'GET', [], [
    'Authorization: Bearer ' . $accessToken,
    'Accept: application/json'
]);

if (!$userResponse) {
    header('Location: login.php?error=' . urlencode('Failed to retrieve user profile from Google.'));
    exit;
}

$profile = json_decode($userResponse, true);
if (empty($profile['email'])) {
    header('Location: login.php?error=' . urlencode('Google profile does not contain a verified email address.'));
    exit;
}

// 5. Authenticate or provision user in Orbit
$userModel = new User();
$result = $userModel->findOrCreateFromGoogle($profile);

if ($result['success']) {
    header('Location: index.php');
    exit;
} else {
    header('Location: login.php?error=' . urlencode($result['message'] ?? 'Failed to log in with Google account.'));
    exit;
}
