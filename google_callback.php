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

// 3. Exchange authorization code for access token via cURL
$tokenUrl = 'https://oauth2.googleapis.com/token';
$tokenParams = [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
];

$ch = curl_init($tokenUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($tokenParams),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_SSL_VERIFYPEER => true
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false || $httpCode !== 200) {
    error_log("Google OAuth token exchange failed (HTTP $httpCode): " . ($curlError ?: $response));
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
$ch = curl_init($userInfoUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/json'
    ],
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_SSL_VERIFYPEER => true
]);

$userResponse = curl_exec($ch);
$userHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$userCurlError = curl_error($ch);
curl_close($ch);

if ($userResponse === false || $userHttpCode !== 200) {
    error_log("Google UserInfo fetch failed (HTTP $userHttpCode): " . ($userCurlError ?: $userResponse));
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
