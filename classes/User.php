<?php

require_once __DIR__ . '/Database.php';

class User {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function register(string $username, string $email, string $password, string $timezone = 'UTC'): array {
        $username = trim($username);
        $email    = trim(strtolower($email));
        $timezone = trim($timezone) ?: 'UTC';

        if (empty($username) || empty($email) || empty($password)) {
            return ['success' => false, 'message' => 'All fields are required.'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Please provide a valid email address.'];
        }

        if (strlen($username) < 3 || strlen($username) > 50) {
            return ['success' => false, 'message' => 'Username must be between 3 and 50 characters.'];
        }

        if (strlen($password) < 6) {
            return ['success' => false, 'message' => 'Password must be at least 6 characters long.'];
        }

        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $timezone = 'UTC';
        }

        $stmt = $this->db->prepare("SELECT id, username, email FROM users WHERE username = :username OR email = :email LIMIT 1");
        $stmt->execute(['username' => $username, 'email' => $email]);
        $existing = $stmt->fetch();

        if ($existing) {
            if ($existing['username'] === $username) {
                return ['success' => false, 'message' => 'Username is already taken.'];
            }
            return ['success' => false, 'message' => 'An account with this email already exists.'];
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insertStmt = $this->db->prepare("
            INSERT INTO users (username, email, password_hash, timezone)
            VALUES (:username, :email, :password_hash, :timezone)
        ");

        $executed = $insertStmt->execute([
            'username'      => $username,
            'email'         => $email,
            'password_hash' => $passwordHash,
            'timezone'      => $timezone
        ]);

        if ($executed) {
            return ['success' => true, 'message' => 'Registration successful! You can now log in.'];
        }

        return ['success' => false, 'message' => 'Something went wrong. Please try again.'];
    }

    public function login(string $identifier, string $password): array {
        $identifier = trim($identifier);

        if (empty($identifier) || empty($password)) {
            return ['success' => false, 'message' => 'Please provide your credentials.'];
        }

        $stmt = $this->db->prepare("
            SELECT id, username, email, password_hash, dark_mode, timezone
            FROM users
            WHERE email = :email_param OR username = :username_param
            LIMIT 1
        ");
        $stmt->execute([
            'email_param'    => $identifier,
            'username_param' => $identifier
        ]);
        $user = $stmt->fetch();

        if (!$user || empty($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Invalid username/email or password.'];
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        session_regenerate_id(true);

        $_SESSION['user_id']   = (int)$user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['email']     = $user['email'];
        $_SESSION['dark_mode'] = (bool)$user['dark_mode'];
        $_SESSION['timezone']  = $user['timezone'] ?: 'UTC';

        return ['success' => true, 'user' => $user];
    }

    public function findOrCreateFromGoogle(array $profile): array {
        $googleId = trim($profile['sub'] ?? $profile['id'] ?? '');
        $email    = trim(strtolower($profile['email'] ?? ''));
        $name     = trim($profile['name'] ?? '');

        if (empty($googleId) || empty($email)) {
            return ['success' => false, 'message' => 'Invalid Google profile payload.'];
        }

        $stmt = $this->db->prepare("SELECT * FROM users WHERE google_id = :google_id LIMIT 1");
        $stmt->execute(['google_id' => $googleId]);
        $user = $stmt->fetch();

        if (!$user) {
            $stmt = $this->db->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if ($user) {
                $update = $this->db->prepare("UPDATE users SET google_id = :google_id WHERE id = :id");
                $update->execute(['google_id' => $googleId, 'id' => $user['id']]);
                $user['google_id'] = $googleId;
            }
        }

        if (!$user) {

            $baseUsername = preg_replace('/[^a-zA-Z0-9_]/', '', strtolower(str_replace(' ', '_', $name)));
            if (empty($baseUsername)) {
                $parts = explode('@', $email);
                $baseUsername = preg_replace('/[^a-zA-Z0-9_]/', '', strtolower($parts[0]));
            }
            if (strlen($baseUsername) < 3) {
                $baseUsername = 'orbit_user';
            }
            if (strlen($baseUsername) > 40) {
                $baseUsername = substr($baseUsername, 0, 40);
            }

            $username = $baseUsername;
            $counter = 1;
            while (true) {
                $chk = $this->db->prepare("SELECT id FROM users WHERE username = :uname LIMIT 1");
                $chk->execute(['uname' => $username]);
                if (!$chk->fetch()) {
                    break;
                }
                $username = $baseUsername . '_' . $counter++;
            }

            $insert = $this->db->prepare("
                INSERT INTO users (username, email, google_id, password_hash, timezone)
                VALUES (:username, :email, :google_id, NULL, 'UTC')
            ");
            $inserted = $insert->execute([
                'username'  => $username,
                'email'     => $email,
                'google_id' => $googleId
            ]);

            if (!$inserted) {
                return ['success' => false, 'message' => 'Failed to provision user from Google profile.'];
            }

            $userId = (int)$this->db->lastInsertId();
            $user = $this->findById($userId);
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        session_regenerate_id(true);

        $_SESSION['user_id']   = (int)$user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['email']     = $user['email'];
        $_SESSION['dark_mode'] = (bool)($user['dark_mode'] ?? 0);
        $_SESSION['timezone']  = $user['timezone'] ?: 'UTC';

        return ['success' => true, 'user' => $user];
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare("SELECT id, username, email, dark_mode, timezone, created_at FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function setDarkMode(int $userId, bool $darkMode): bool {
        $stmt = $this->db->prepare("UPDATE users SET dark_mode = :dark_mode WHERE id = :id");
        $success = $stmt->execute([
            'dark_mode' => $darkMode ? 1 : 0,
            'id'        => $userId
        ]);

        if ($success && isset($_SESSION['user_id']) && $_SESSION['user_id'] == $userId) {
            $_SESSION['dark_mode'] = $darkMode;
        }

        return $success;
    }

    public function setTimezone(int $userId, string $timezone): bool {
        $timezone = trim($timezone);
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return false;
        }

        $stmt = $this->db->prepare("UPDATE users SET timezone = :timezone WHERE id = :id");
        $success = $stmt->execute([
            'timezone' => $timezone,
            'id'       => $userId
        ]);

        if ($success && isset($_SESSION['user_id']) && $_SESSION['user_id'] == $userId) {
            $_SESSION['timezone'] = $timezone;
        }

        return $success;
    }

    public function updateProfile(int $userId, string $username, string $timezone): array {
        $username = trim($username);
        $timezone = trim($timezone);

        if (strlen($username) < 3 || strlen($username) > 50) {
            return ['success' => false, 'message' => 'Username must be between 3 and 50 characters.'];
        }

        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return ['success' => false, 'message' => 'Invalid timezone selected.'];
        }

        $chk = $this->db->prepare("SELECT id FROM users WHERE username = :username AND id != :id LIMIT 1");
        $chk->execute(['username' => $username, 'id' => $userId]);
        if ($chk->fetch()) {
            return ['success' => false, 'message' => 'That username is already taken.'];
        }

        $stmt = $this->db->prepare("UPDATE users SET username = :username, timezone = :timezone WHERE id = :id");
        $success = $stmt->execute([
            'username' => $username,
            'timezone' => $timezone,
            'id'       => $userId
        ]);

        if ($success && isset($_SESSION['user_id']) && $_SESSION['user_id'] == $userId) {
            $_SESSION['username'] = $username;
            $_SESSION['timezone'] = $timezone;
        }

        return $success
            ? ['success' => true, 'username' => $username, 'timezone' => $timezone]
            : ['success' => false, 'message' => 'Failed to update profile.'];
    }

    public function hasPassword(int $userId): bool {
        $stmt = $this->db->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return !empty($row['password_hash']);
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): array {
        if (strlen($newPassword) < 6) {
            return ['success' => false, 'message' => 'New password must be at least 6 characters long.'];
        }

        $stmt = $this->db->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'message' => 'User not found.'];
        }

        if (!empty($user['password_hash'])) {
            if (empty($currentPassword) || !password_verify($currentPassword, $user['password_hash'])) {
                return ['success' => false, 'message' => 'Current password is incorrect.'];
            }
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $upd = $this->db->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
        $ok = $upd->execute(['hash' => $newHash, 'id' => $userId]);

        return $ok
            ? ['success' => true, 'message' => 'Password updated successfully.']
            : ['success' => false, 'message' => 'Failed to update password.'];
    }
}
