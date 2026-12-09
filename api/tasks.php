<?php
/**
 * AJAX API Endpoint for Task & Settings Operations
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../classes/Task.php';
require_once __DIR__ . '/../classes/Category.php';
require_once __DIR__ . '/../classes/User.php';

// Ensure user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = getCurrentUserId();
$taskModel = new Task();
$categoryModel = new Category();
$userModel = new User();

// Support both JSON body and standard POST/GET
$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true) ?? [];
$requestData = array_merge($_REQUEST, $jsonInput);

$action = $requestData['action'] ?? '';

// Enforce CSRF protection on all state-changing actions
$readOnlyActions = ['get', 'get_reminders'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' || !in_array($action, $readOnlyActions, true)) {
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $requestData['csrf_token'] ?? '';
    if (!validateCsrfToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid security token. Please refresh the page.']);
        exit;
    }
}

switch ($action) {
    case 'toggle':
        $taskId = (int)($requestData['task_id'] ?? 0);
        if ($taskId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid task ID.']);
            exit;
        }

        $result = $taskModel->toggleComplete($taskId, $userId);
        // Also include updated stats in the response so UI can update dynamically!
        if ($result['success']) {
            $result['stats'] = $taskModel->getStats($userId, getUserTimezone());
        }
        echo json_encode($result);
        break;

    case 'get':
        $taskId = (int)($requestData['task_id'] ?? 0);
        $task = $taskModel->findById($taskId, $userId);
        if (!$task) {
            echo json_encode(['success' => false, 'message' => 'Task not found or access denied.']);
            exit;
        }
        $task['subtasks'] = $taskModel->getSubtasks($taskId, $userId);
        echo json_encode(['success' => true, 'task' => $task]);
        break;

    case 'create':
        $title          = trim($requestData['title'] ?? '');
        $description    = trim($requestData['description'] ?? '');
        $categoryId     = !empty($requestData['category_id']) ? (int)$requestData['category_id'] : null;
        $priority       = $requestData['priority'] ?? 'medium';
        $dueDate        = !empty($requestData['due_date']) ? $requestData['due_date'] : null;
        $dueTime        = !empty($requestData['due_time']) ? $requestData['due_time'] : null;
        $reminderOffset = isset($requestData['reminder_offset']) && $requestData['reminder_offset'] !== '' ? $requestData['reminder_offset'] : null;
        $recurrence     = $requestData['recurrence'] ?? 'none';

        $result = $taskModel->create($userId, [
            'title'           => $title,
            'description'     => $description,
            'category_id'     => $categoryId,
            'priority'        => $priority,
            'recurrence'      => $recurrence,
            'due_date'        => $dueDate,
            'due_time'        => $dueTime,
            'reminder_offset' => $reminderOffset,
        ]);
        echo json_encode($result);
        break;

    case 'update':
        $taskId         = (int)($requestData['task_id'] ?? 0);
        $title          = trim($requestData['title'] ?? '');
        $description    = trim($requestData['description'] ?? '');
        $categoryId     = !empty($requestData['category_id']) ? (int)$requestData['category_id'] : null;
        $priority       = $requestData['priority'] ?? 'medium';
        $dueDate        = !empty($requestData['due_date']) ? $requestData['due_date'] : null;
        $dueTime        = !empty($requestData['due_time']) ? $requestData['due_time'] : null;
        $reminderOffset = isset($requestData['reminder_offset']) && $requestData['reminder_offset'] !== '' ? $requestData['reminder_offset'] : null;
        $recurrence     = $requestData['recurrence'] ?? 'none';

        $result = $taskModel->update($taskId, $userId, [
            'title'           => $title,
            'description'     => $description,
            'category_id'     => $categoryId,
            'priority'        => $priority,
            'recurrence'      => $recurrence,
            'due_date'        => $dueDate,
            'due_time'        => $dueTime,
            'reminder_offset' => $reminderOffset,
        ]);
        echo json_encode($result);
        break;

    case 'toggle_pin':
        $taskId = (int)($requestData['task_id'] ?? 0);
        echo json_encode($taskModel->togglePin($taskId, $userId));
        break;

    case 'delete':
        $taskId = (int)($requestData['task_id'] ?? 0);
        $success = $taskModel->delete($taskId, $userId);
        if ($success) {
            echo json_encode([
                'success' => true,
                'message' => 'Task deleted successfully.',
                'stats'   => $taskModel->getStats($userId, getUserTimezone())
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete task or access denied.']);
        }
        break;

    case 'create_category':
        $name  = trim($requestData['name'] ?? '');
        $color = trim($requestData['color'] ?? 'primary');
        $result = $categoryModel->create($userId, $name, $color);
        echo json_encode($result);
        break;

    case 'delete_category':
        $categoryId = (int)($requestData['category_id'] ?? 0);
        if ($categoryId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid category ID.']);
            exit;
        }
        $deleted = $categoryModel->delete($categoryId, $userId);
        echo json_encode([
            'success' => $deleted,
            'message' => $deleted ? 'Category deleted.' : 'Cannot delete default or missing category.'
        ]);
        break;

    case 'clear_completed':
        $count = $taskModel->clearCompleted($userId);
        echo json_encode([
            'success' => true,
            'deleted' => $count,
            'stats'   => $taskModel->getStats($userId, getUserTimezone())
        ]);
        break;

    case 'add_subtask':
        $taskId = (int)($requestData['task_id'] ?? 0);
        $title  = trim($requestData['title'] ?? '');
        echo json_encode($taskModel->addSubtask($taskId, $userId, $title));
        break;

    case 'toggle_subtask':
        $subtaskId = (int)($requestData['subtask_id'] ?? 0);
        echo json_encode($taskModel->toggleSubtask($subtaskId, $userId));
        break;

    case 'delete_subtask':
        $subtaskId = (int)($requestData['subtask_id'] ?? 0);
        $ok = $taskModel->deleteSubtask($subtaskId, $userId);
        echo json_encode(['success' => $ok]);
        break;

    case 'dark_mode':
        $isDark = !empty($requestData['dark_mode']);
        $success = $userModel->setDarkMode($userId, $isDark);
        echo json_encode(['success' => $success, 'dark_mode' => $isDark]);
        break;

    case 'get_reminders':
        // Returns tasks whose reminder_time has passed and haven't been alerted yet
        $reminders = $taskModel->getDueReminders($userId);
        echo json_encode(['success' => true, 'reminders' => $reminders]);
        break;

    case 'reminder_sent':
        $taskId = (int)($requestData['task_id'] ?? 0);
        if ($taskId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid task ID.']);
            exit;
        }
        $success = $taskModel->markReminderSent($taskId, $userId);
        echo json_encode(['success' => $success]);
        break;

    case 'snooze':
        $taskId  = (int)($requestData['task_id'] ?? 0);
        $minutes = (int)($requestData['minutes'] ?? 5);
        // Only allow preset snooze values
        if (!in_array($minutes, [5, 10, 15, 30], true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid snooze duration.']);
            exit;
        }
        if ($taskId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid task ID.']);
            exit;
        }
        $result = $taskModel->snoozeTask($taskId, $userId, $minutes);
        $result['snoozed_minutes'] = $minutes;
        echo json_encode($result);
        break;

    case 'set_timezone':
        $timezone = trim($requestData['timezone'] ?? '');
        // Basic sanity check — PHP's DateTimeZone will throw on invalid values
        try {
            new DateTimeZone($timezone);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Invalid timezone.']);
            exit;
        }
        $success = $userModel->setTimezone($userId, $timezone);
        echo json_encode(['success' => $success, 'timezone' => $timezone]);
        break;

    case 'update_profile':
        $username = trim($requestData['username'] ?? '');
        $timezone = trim($requestData['timezone'] ?? '');
        echo json_encode($userModel->updateProfile($userId, $username, $timezone));
        break;

    case 'change_password':
        $currentPassword = (string)($requestData['current_password'] ?? '');
        $newPassword     = (string)($requestData['new_password'] ?? '');
        echo json_encode($userModel->changePassword($userId, $currentPassword, $newPassword));
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
        break;
}

