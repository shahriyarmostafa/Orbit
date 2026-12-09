<?php
/**
 * Task Model
 * Handles all task operations with strict user-ownership validation,
 * timezone-aware reminder calculations, and snooze lifecycle.
 */

require_once __DIR__ . '/Database.php';

class Task {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Compute UTC reminder timestamp from local date, time, and reminder offset
     */
    private function computeReminderTimeUtc(string $dueDate, ?string $dueTime, int $offsetMinutes, string $userTimezone): ?string {
        if (empty($dueDate)) {
            return null;
        }

        try {
            $userTz = new DateTimeZone($userTimezone ?: 'UTC');
            $utcTz  = new DateTimeZone('UTC');

            $timePart = !empty($dueTime) ? substr($dueTime, 0, 5) : '09:00';
            $localStr = $dueDate . ' ' . $timePart . ':00';

            $dt = new DateTime($localStr, $userTz);

            if ($offsetMinutes > 0) {
                $dt->modify("-{$offsetMinutes} minutes");
            }

            $dt->setTimezone($utcTz);
            return $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Derive preset reminder offset (in minutes before due time) from saved reminder_time
     */
    private function computeReminderOffsetMinutes(array $task, string $userTimezone): ?int {
        if (empty($task['due_date']) || empty($task['reminder_time'])) {
            return null;
        }

        try {
            $userTz = new DateTimeZone($userTimezone ?: 'UTC');
            $utcTz  = new DateTimeZone('UTC');
            $timePart = !empty($task['due_time']) ? substr($task['due_time'], 0, 5) : '09:00';

            $dueDt = new DateTime($task['due_date'] . ' ' . $timePart . ':00', $userTz);
            $remDt = new DateTime($task['reminder_time'], $utcTz);

            $diffMin = max(0, (int)round(($dueDt->getTimestamp() - $remDt->getTimestamp()) / 60));
            return in_array($diffMin, [0, 5, 15, 30, 60], true) ? $diffMin : 0;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Helper to fetch user's saved timezone
     */
    private function getUserTimezone(int $userId): string {
        if (!empty($_SESSION['timezone'])) {
            return $_SESSION['timezone'];
        }

        $stmt = $this->db->prepare("SELECT timezone FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $tz = $stmt->fetchColumn();
        return $tz ?: 'UTC';
    }

    /**
     * Create a new task
     */
    public function create(int $userId, array $data): array {
        $title          = trim($data['title'] ?? '');
        $description    = trim($data['description'] ?? '');
        $categoryId     = !empty($data['category_id']) ? (int)$data['category_id'] : null;
        $priority       = in_array($data['priority'] ?? '', ['low', 'medium', 'high']) ? $data['priority'] : 'medium';
        $dueDate        = !empty($data['due_date']) ? $data['due_date'] : null;
        $dueTime        = !empty($data['due_time']) ? trim($data['due_time']) : null;
        $hasReminder    = isset($data['reminder_offset']) && $data['reminder_offset'] !== '' && $data['reminder_offset'] !== null;
        $reminderOffset = $hasReminder ? max(0, (int)$data['reminder_offset']) : null;
        $recurrence     = in_array($data['recurrence'] ?? 'none', ['none', 'daily', 'weekly', 'monthly'], true)
            ? $data['recurrence'] : 'none';
        $isPinned       = !empty($data['is_pinned']) ? 1 : 0;

        if (empty($title)) {
            return ['success' => false, 'message' => 'Task title is required.'];
        }

        if (strlen($title) > 255) {
            return ['success' => false, 'message' => 'Title cannot exceed 255 characters.'];
        }

        // Calculate UTC reminder trigger time if due date and reminder offset are specified
        $userTimezone = $this->getUserTimezone($userId);
        if (empty($dueDate) && !empty($dueTime)) {
            try {
                $dueDate = (new DateTime('now', new DateTimeZone($userTimezone ?: 'UTC')))->format('Y-m-d');
            } catch (\Exception $e) {
                $dueDate = date('Y-m-d');
            }
        }
        $reminderTime = null;
        if ($dueDate && $reminderOffset !== null) {
            $reminderTime = $this->computeReminderTimeUtc($dueDate, $dueTime, $reminderOffset, $userTimezone);
        }

        $stmt = $this->db->prepare("
            INSERT INTO tasks (user_id, category_id, title, description, priority, is_pinned, recurrence, due_date, due_time, reminder_time, reminder_sent)
            VALUES (:user_id, :category_id, :title, :description, :priority, :is_pinned, :recurrence, :due_date, :due_time, :reminder_time, 0)
        ");

        $executed = $stmt->execute([
            'user_id'       => $userId,
            'category_id'   => $categoryId,
            'title'         => $title,
            'description'   => $description ?: null,
            'priority'      => $priority,
            'is_pinned'     => $isPinned,
            'recurrence'    => $recurrence,
            'due_date'      => $dueDate,
            'due_time'      => $dueTime ?: null,
            'reminder_time' => $reminderTime
        ]);

        if ($executed) {
            return [
                'success' => true,
                'id'      => (int)$this->db->lastInsertId(),
                'message' => 'Task created successfully.'
            ];
        }

        return ['success' => false, 'message' => 'Failed to create task.'];
    }

    /**
     * Find task by ID ensuring it belongs to the specified user
     */
    public function findById(int $taskId, int $userId): ?array {
        $stmt = $this->db->prepare("
            SELECT t.*, c.name AS category_name, c.color AS category_color
            FROM tasks t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE t.id = :task_id AND t.user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute(['task_id' => $taskId, 'user_id' => $userId]);
        $task = $stmt->fetch();
        if ($task) {
            $task['reminder_offset'] = $this->computeReminderOffsetMinutes($task, $this->getUserTimezone($userId));
        }
        return $task ?: null;
    }

    /**
     * Update an existing task - Only owner can update
     */
    public function update(int $taskId, int $userId, array $data): array {
        $existing = $this->findById($taskId, $userId);
        if (!$existing) {
            return ['success' => false, 'message' => 'Task not found or access denied.'];
        }

        $title          = trim($data['title'] ?? '');
        $description    = trim($data['description'] ?? '');
        $categoryId     = !empty($data['category_id']) ? (int)$data['category_id'] : null;
        $priority       = in_array($data['priority'] ?? '', ['low', 'medium', 'high']) ? $data['priority'] : 'medium';
        $dueDate        = !empty($data['due_date']) ? $data['due_date'] : null;
        $dueTime        = !empty($data['due_time']) ? trim($data['due_time']) : null;
        $hasReminder    = isset($data['reminder_offset']) && $data['reminder_offset'] !== '' && $data['reminder_offset'] !== null;
        $reminderOffset = $hasReminder ? max(0, (int)$data['reminder_offset']) : null;
        $recurrence     = in_array($data['recurrence'] ?? 'none', ['none', 'daily', 'weekly', 'monthly'], true)
            ? $data['recurrence'] : 'none';

        if (empty($title)) {
            return ['success' => false, 'message' => 'Task title is required.'];
        }

        if (strlen($title) > 255) {
            return ['success' => false, 'message' => 'Title cannot exceed 255 characters.'];
        }

        // Recompute reminder time
        $userTimezone = $this->getUserTimezone($userId);
        if (empty($dueDate) && !empty($dueTime)) {
            try {
                $dueDate = (new DateTime('now', new DateTimeZone($userTimezone ?: 'UTC')))->format('Y-m-d');
            } catch (\Exception $e) {
                $dueDate = date('Y-m-d');
            }
        }
        $reminderTime = null;
        if ($dueDate && $reminderOffset !== null) {
            $reminderTime = $this->computeReminderTimeUtc($dueDate, $dueTime, $reminderOffset, $userTimezone);
        }

        $stmt = $this->db->prepare("
            UPDATE tasks
            SET category_id   = :category_id,
                title         = :title,
                description   = :description,
                priority      = :priority,
                recurrence    = :recurrence,
                due_date      = :due_date,
                due_time      = :due_time,
                reminder_time = :reminder_time,
                reminder_sent = 0,
                snoozed_until = NULL
            WHERE id = :task_id AND user_id = :user_id
        ");

        $executed = $stmt->execute([
            'category_id'   => $categoryId,
            'title'         => $title,
            'description'   => $description ?: null,
            'priority'      => $priority,
            'recurrence'    => $recurrence,
            'due_date'      => $dueDate,
            'due_time'      => $dueTime ?: null,
            'reminder_time' => $reminderTime,
            'task_id'       => $taskId,
            'user_id'       => $userId
        ]);

        if ($executed) {
            return ['success' => true, 'message' => 'Task updated successfully.'];
        }

        return ['success' => false, 'message' => 'Failed to update task.'];
    }

    /**
     * Delete a task - Only owner can delete
     */
    public function delete(int $taskId, int $userId): bool {
        $stmt = $this->db->prepare("DELETE FROM tasks WHERE id = :task_id AND user_id = :user_id");
        return $stmt->execute(['task_id' => $taskId, 'user_id' => $userId]) && $stmt->rowCount() > 0;
    }

    /**
     * Toggle completion status - Only owner can toggle
     */
    public function toggleComplete(int $taskId, int $userId): array {
        $task = $this->findById($taskId, $userId);
        if (!$task) {
            return ['success' => false, 'message' => 'Task not found or unauthorized.'];
        }

        $newStatus = $task['is_completed'] ? 0 : 1;
        $completedAt = $newStatus ? date('Y-m-d H:i:s') : null;

        $stmt = $this->db->prepare("
            UPDATE tasks 
            SET is_completed = :is_completed, completed_at = :completed_at 
            WHERE id = :task_id AND user_id = :user_id
        ");

        $executed = $stmt->execute([
            'is_completed' => $newStatus,
            'completed_at' => $completedAt,
            'task_id'      => $taskId,
            'user_id'      => $userId
        ]);

        if ($executed) {
            $nextCreated = false;
            $recurrence = $task['recurrence'] ?? 'none';
            if ($newStatus === 1 && in_array($recurrence, ['daily', 'weekly', 'monthly'], true)) {
                $userTz = $this->getUserTimezone($userId);
                try {
                    $tzObj = new DateTimeZone($userTz ?: 'UTC');
                } catch (\Exception $e) {
                    $tzObj = new DateTimeZone('UTC');
                }
                $baseDate = !empty($task['due_date'])
                    ? new DateTime($task['due_date'], $tzObj)
                    : new DateTime('today', $tzObj);
                $interval = match ($recurrence) {
                    'daily'   => '+1 day',
                    'weekly'  => '+1 week',
                    'monthly' => '+1 month',
                };
                $baseDate->modify($interval);
                $created = $this->create($userId, [
                    'title'           => $task['title'],
                    'description'     => $task['description'] ?? '',
                    'category_id'     => $task['category_id'],
                    'priority'        => $task['priority'],
                    'is_pinned'       => !empty($task['is_pinned']),
                    'recurrence'      => $recurrence,
                    'due_date'        => $baseDate->format('Y-m-d'),
                    'due_time'        => $task['due_time'] ?? null,
                    'reminder_offset' => $this->computeReminderOffsetMinutes($task, $userTz),
                ]);
                $nextCreated = !empty($created['success']);
            }

            return [
                'success'      => true,
                'is_completed' => (bool)$newStatus,
                'completed_at' => $completedAt,
                'next_created' => $nextCreated,
                'message'      => $newStatus ? 'Task marked as completed.' : 'Task marked as pending.'
            ];
        }

        return ['success' => false, 'message' => 'Failed to update status.'];
    }

    /**
     * Toggle pinned/starred status of a task
     */
    public function togglePin(int $taskId, int $userId): array {
        $task = $this->findById($taskId, $userId);
        if (!$task) {
            return ['success' => false, 'message' => 'Task not found.'];
        }
        $newPin = !empty($task['is_pinned']) ? 0 : 1;
        $stmt = $this->db->prepare("UPDATE tasks SET is_pinned = :pinned WHERE id = :id AND user_id = :user_id");
        $ok = $stmt->execute(['pinned' => $newPin, 'id' => $taskId, 'user_id' => $userId]);
        return $ok
            ? ['success' => true, 'is_pinned' => (bool)$newPin]
            : ['success' => false, 'message' => 'Failed to update pin status.'];
    }

    /**
     * Get active reminders due right now for the background scheduler
     */
    public function getDueReminders(int $userId): array {
        $stmt = $this->db->prepare("
            SELECT t.id, t.title, t.priority, t.due_date, t.due_time, t.reminder_time, c.name AS category_name
            FROM tasks t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE t.user_id = :user_id
              AND t.is_completed = 0
              AND t.reminder_sent = 0
              AND t.reminder_time IS NOT NULL
              AND t.reminder_time <= UTC_TIMESTAMP()
              AND (t.snoozed_until IS NULL OR t.snoozed_until <= UTC_TIMESTAMP())
            ORDER BY t.reminder_time ASC
        ");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Mark reminder as sent to prevent duplicate chimes/notifications
     */
    public function markReminderSent(int $taskId, int $userId): bool {
        $stmt = $this->db->prepare("
            UPDATE tasks 
            SET reminder_sent = 1 
            WHERE id = :task_id AND user_id = :user_id
        ");
        return $stmt->execute(['task_id' => $taskId, 'user_id' => $userId]);
    }

    /**
     * Snooze an alarm for specified minutes
     */
    public function snoozeTask(int $taskId, int $userId, int $minutes = 5): array {
        $minutes = in_array($minutes, [5, 10, 15, 30], true) ? $minutes : 5;
        $snoozedUntil = (new DateTime('now', new DateTimeZone('UTC')))
            ->modify("+{$minutes} minutes")
            ->format('Y-m-d H:i:s');

        $stmt = $this->db->prepare("
            UPDATE tasks
            SET snoozed_until = :snoozed_until,
                reminder_sent = 0
            WHERE id = :task_id AND user_id = :user_id
        ");

        $executed = $stmt->execute([
            'snoozed_until' => $snoozedUntil,
            'task_id'       => $taskId,
            'user_id'       => $userId
        ]);

        if ($executed) {
            return [
                'success' => true,
                'minutes' => $minutes,
                'message' => "Alarm snoozed for {$minutes} minutes."
            ];
        }

        return ['success' => false, 'message' => 'Failed to snooze alarm.'];
    }

    /**
     * Get paginated tasks with search, category, view status, and sorting
     */
    public function getPaginated(
        int $userId,
        int $page = 1,
        int $perPage = 10,
        string $search = '',
        ?int $categoryId = null,
        string $status = 'all',
        string $sort = 'default',
        string $userTimezone = 'UTC',
        string $priority = ''
    ): array {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $offset = ($page - 1) * $perPage;

        try {
            $nowUser = new DateTime('now', new DateTimeZone($userTimezone ?: 'UTC'));
        } catch (\Exception $e) {
            $nowUser = new DateTime('now', new DateTimeZone('UTC'));
        }
        $todayStr = $nowUser->format('Y-m-d');
        $nowTimeStr = $nowUser->format('H:i:s');

        $where = ["t.user_id = :user_id"];
        $params = ['user_id' => $userId];

        // Search by title or description
        if (!empty($search)) {
            $where[] = "(t.title LIKE :search_title OR t.description LIKE :search_desc)";
            $params['search_title'] = '%' . $search . '%';
            $params['search_desc'] = '%' . $search . '%';
        }

        // Filter by category
        if (!empty($categoryId)) {
            $where[] = "t.category_id = :category_id";
            $params['category_id'] = $categoryId;
        }

        // Filter by priority
        if (in_array($priority, ['low', 'medium', 'high'], true)) {
            $where[] = "t.priority = :priority";
            $params['priority'] = $priority;
        }

        // Filter by view status (all, completed, pending, today, overdue)
        if ($status === 'completed') {
            $where[] = "t.is_completed = 1";
        } elseif ($status === 'pending') {
            $where[] = "t.is_completed = 0";
        } elseif ($status === 'today') {
            $where[] = "t.is_completed = 0 AND t.due_date = :today_date";
            $params['today_date'] = $todayStr;
        } elseif ($status === 'overdue') {
            $where[] = "t.is_completed = 0 AND t.due_date IS NOT NULL AND (t.due_date < :today_date OR (t.due_date = :today_date_eq AND t.due_time IS NOT NULL AND t.due_time < :now_time))";
            $params['today_date'] = $todayStr;
            $params['today_date_eq'] = $todayStr;
            $params['now_time'] = $nowTimeStr;
        }

        $whereClause = implode(" AND ", $where);

        // Count total items
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM tasks t WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();
        $totalPages = (int)ceil($total / $perPage);

        // Determine sort order (pinned tasks stay at top among active tasks)
        $orderBy = match ($sort) {
            'due_asc'  => "t.is_completed ASC, t.is_pinned DESC, CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END, t.due_date ASC, t.due_time ASC, t.id DESC",
            'priority' => "t.is_completed ASC, t.is_pinned DESC, FIELD(t.priority, 'high', 'medium', 'low'), t.id DESC",
            'newest'   => "t.is_completed ASC, t.is_pinned DESC, t.created_at DESC, t.id DESC",
            default    => "t.is_completed ASC, t.is_pinned DESC, FIELD(t.priority, 'high', 'medium', 'low'), CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END, t.due_date ASC, t.due_time ASC, t.id DESC"
        };

        // Fetch current page data
        $sql = "
            SELECT t.*, c.name AS category_name, c.color AS category_color,
                   (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id) AS subtask_total,
                   (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id AND s.is_completed = 1) AS subtask_done
            FROM tasks t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE {$whereClause}
            ORDER BY {$orderBy}
            LIMIT :offset, :per_page
        ";

        $dataStmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $dataStmt->bindValue($key, $val);
        }
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->bindValue(':per_page', $perPage, PDO::PARAM_INT);
        $dataStmt->execute();

        $tasks = $dataStmt->fetchAll();

        return [
            'tasks'       => $tasks,
            'total'       => $total,
            'page'        => $page,
            'totalPages'  => $totalPages,
            'perPage'     => $perPage
        ];
    }

    /**
     * Get task statistics for dashboard
     */
    public function getStats(int $userId, string $userTimezone = 'UTC'): array {
        try {
            $nowUser = new DateTime('now', new DateTimeZone($userTimezone ?: 'UTC'));
        } catch (\Exception $e) {
            $nowUser = new DateTime('now', new DateTimeZone('UTC'));
        }
        $todayStr = $nowUser->format('Y-m-d');
        $nowTimeStr = $nowUser->format('H:i:s');

        $stmt = $this->db->prepare("
            SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN is_completed = 0 THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN is_completed = 0 AND due_date = :today_date THEN 1 ELSE 0 END) AS today_count,
                SUM(CASE WHEN is_completed = 0 AND due_date IS NOT NULL AND (due_date < :today_date_ov OR (due_date = :today_date_ov_eq AND due_time IS NOT NULL AND due_time < :now_time)) THEN 1 ELSE 0 END) AS overdue_count
            FROM tasks
            WHERE user_id = :user_id
        ");
        $stmt->execute([
            'user_id'         => $userId,
            'today_date'      => $todayStr,
            'today_date_ov'   => $todayStr,
            'today_date_ov_eq'=> $todayStr,
            'now_time'        => $nowTimeStr
        ]);
        $stats = $stmt->fetch();

        $total = (int)($stats['total'] ?? 0);
        $completed = (int)($stats['completed'] ?? 0);
        $pending = (int)($stats['pending'] ?? 0);
        $today = (int)($stats['today_count'] ?? 0);
        $overdue = (int)($stats['overdue_count'] ?? 0);
        $rate = $total > 0 ? round(($completed / $total) * 100) : 0;

        return [
            'total'          => $total,
            'completed'      => $completed,
            'pending'        => $pending,
            'today'          => $today,
            'overdue'        => $overdue,
            'completion_rate'=> $rate
        ];
    }

    /**
     * Get completed tasks for CSV export
     */
    public function getCompletedForExport(int $userId): array {
        $stmt = $this->db->prepare("
            SELECT 
                t.id,
                t.title,
                t.description,
                c.name AS category,
                t.priority,
                t.due_date,
                t.due_time,
                t.completed_at,
                t.created_at
            FROM tasks t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE t.user_id = :user_id AND t.is_completed = 1
            ORDER BY t.completed_at DESC
        ");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Delete all completed tasks for a user
     */
    public function clearCompleted(int $userId): int {
        $stmt = $this->db->prepare("DELETE FROM tasks WHERE user_id = :user_id AND is_completed = 1");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->rowCount();
    }

    /**
     * Get subtasks for a specific task owned by user
     */
    public function getSubtasks(int $taskId, int $userId): array {
        $stmt = $this->db->prepare("
            SELECT id, task_id, title, is_completed, created_at
            FROM subtasks
            WHERE task_id = :task_id AND user_id = :user_id
            ORDER BY id ASC
        ");
        $stmt->execute(['task_id' => $taskId, 'user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Add a subtask to an existing task owned by user
     */
    public function addSubtask(int $taskId, int $userId, string $title): array {
        $title = trim($title);
        if (empty($title)) {
            return ['success' => false, 'message' => 'Subtask title cannot be empty.'];
        }
        if (!$this->findById($taskId, $userId)) {
            return ['success' => false, 'message' => 'Task not found or access denied.'];
        }

        $stmt = $this->db->prepare("
            INSERT INTO subtasks (task_id, user_id, title)
            VALUES (:task_id, :user_id, :title)
        ");
        $ok = $stmt->execute([
            'task_id' => $taskId,
            'user_id' => $userId,
            'title'   => $title
        ]);

        if ($ok) {
            return [
                'success' => true,
                'subtask' => [
                    'id'           => (int)$this->db->lastInsertId(),
                    'task_id'      => $taskId,
                    'title'        => $title,
                    'is_completed' => 0
                ]
            ];
        }
        return ['success' => false, 'message' => 'Failed to add subtask.'];
    }

    /**
     * Toggle subtask completion state
     */
    public function toggleSubtask(int $subtaskId, int $userId): array {
        $stmt = $this->db->prepare("SELECT id, is_completed FROM subtasks WHERE id = :id AND user_id = :user_id LIMIT 1");
        $stmt->execute(['id' => $subtaskId, 'user_id' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['success' => false, 'message' => 'Subtask not found.'];
        }

        $newState = $row['is_completed'] ? 0 : 1;
        $upd = $this->db->prepare("UPDATE subtasks SET is_completed = :state WHERE id = :id AND user_id = :user_id");
        $ok = $upd->execute(['state' => $newState, 'id' => $subtaskId, 'user_id' => $userId]);

        return ['success' => $ok, 'is_completed' => (bool)$newState];
    }

    /**
     * Delete a subtask
     */
    public function deleteSubtask(int $subtaskId, int $userId): bool {
        $stmt = $this->db->prepare("DELETE FROM subtasks WHERE id = :id AND user_id = :user_id");
        $stmt->execute(['id' => $subtaskId, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Get 7-day completion activity & current consecutive completion streak
     */
    public function getActivityStats(int $userId, string $userTimezone = 'UTC'): array {
        try {
            $tz = new DateTimeZone($userTimezone ?: 'UTC');
        } catch (\Exception $e) {
            $tz = new DateTimeZone('UTC');
        }
        $serverTz = new DateTimeZone(date_default_timezone_get() ?: 'UTC');

        $stmt = $this->db->prepare("
            SELECT completed_at
            FROM tasks
            WHERE user_id = :user_id
              AND is_completed = 1
              AND completed_at IS NOT NULL
              AND completed_at >= DATE_SUB(NOW(), INTERVAL 35 DAY)
        ");
        $stmt->execute(['user_id' => $userId]);
        $rows = $stmt->fetchAll();

        $countsByDate = [];
        foreach ($rows as $row) {
            try {
                $dt = new DateTime($row['completed_at'], $serverTz);
                $dt->setTimezone($tz);
                $dStr = $dt->format('Y-m-d');
                $countsByDate[$dStr] = ($countsByDate[$dStr] ?? 0) + 1;
            } catch (\Exception $e) {
                continue;
            }
        }

        $today = new DateTime('now', $tz);
        $days = [];
        $maxCount = 1;
        for ($i = 6; $i >= 0; $i--) {
            $d = (clone $today)->modify("-{$i} days");
            $key = $d->format('Y-m-d');
            $c = $countsByDate[$key] ?? 0;
            if ($c > $maxCount) $maxCount = $c;
            $days[] = [
                'date'  => $key,
                'label' => $d->format('D'),
                'count' => $c
            ];
        }

        // Compute streak ending today (or yesterday if nothing completed yet today)
        $streak = 0;
        $cursor = clone $today;
        if (empty($countsByDate[$cursor->format('Y-m-d')])) {
            $cursor->modify('-1 day');
        }
        for ($i = 0; $i < 35; $i++) {
            $key = $cursor->format('Y-m-d');
            if (!empty($countsByDate[$key])) {
                $streak++;
                $cursor->modify('-1 day');
            } else {
                break;
            }
        }

        return [
            'streak'   => $streak,
            'maxCount' => $maxCount,
            'days'     => $days
        ];
    }
}
