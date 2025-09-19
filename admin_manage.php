<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$message = '';

// Handle adding new course
if (isset($_POST['add_course'])) {
    $course_name = trim($_POST['course_name']);
    $course_code = trim($_POST['course_code']);
    if ($course_name !== '') {
        $stmt = $pdo->prepare("INSERT INTO courses (course_name, course_code) VALUES (?, ?)");
        $stmt->execute([$course_name, $course_code]);
        $message = "Course added successfully.";
    }
}

// Handle adding new year level
if (isset($_POST['add_year_level'])) {
    $year_level = intval($_POST['year_level']);
    if ($year_level > 0) {
        // Check if year level exists
        $stmt = $pdo->prepare("SELECT id FROM year_levels WHERE year_level = ?");
        $stmt->execute([$year_level]);
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO year_levels (year_level) VALUES (?)");
            $stmt->execute([$year_level]);
            $message = "Year level added successfully.";
        } else {
            $message = "Year level already exists.";
        }
    }
}

// Handle excuse letter approval/rejection
if (isset($_POST['excuse_action'], $_POST['attendance_id'])) {
    $attendance_id = intval($_POST['attendance_id']);
    $action = $_POST['excuse_action']; // 'accept' or 'reject'
    $admin_comment = trim($_POST['admin_comment'] ?? '');

    if (in_array($action, ['accept', 'reject'])) {
        $new_status = $action === 'accept' ? 'accepted' : 'rejected';

        // Update attendance record
        $stmt = $pdo->prepare("UPDATE attendance SET excuse_status = ?, excuse_admin_comment = ? WHERE id = ?");
        $stmt->execute([$new_status, $admin_comment, $attendance_id]);

        // Fetch user info to notify
        $stmt = $pdo->prepare("
            SELECT u.email, u.username, c.course_name, a.attendance_date, a.excuse_status
            FROM attendance a
            JOIN users u ON a.user_id = u.id
            JOIN courses c ON a.course_id = c.id
            WHERE a.id = ?
        ");
        $stmt->execute([$attendance_id]);
        $attendance = $stmt->fetch();

        if ($attendance) {
            // Send notification email to student
            $to = $attendance['email'];
            $subject = "Excuse Letter " . ucfirst($new_status);
            $status_text = $new_status === 'accepted' ? 'accepted' : 'rejected';
            $message_body = "Hello " . htmlspecialchars($attendance['username']) . ",\n\n"
                . "Your excuse letter for the course '" . htmlspecialchars($attendance['course_name']) . "' on date " . htmlspecialchars($attendance['attendance_date']) . " has been $status_text by the admin.\n\n";

            if ($admin_comment) {
                $message_body .= "Admin comment: $admin_comment\n\n";
            }

            $message_body .= "Thank you.";

            // Use mail() or your preferred mail library
            @mail($to, $subject, $message_body);

            $message = "Excuse letter has been $status_text and student notified.";
        }
    }
}

// Fetch courses and year levels
$courses = $pdo->query("SELECT * FROM courses ORDER BY course_name")->fetchAll();
$year_levels = $pdo->query("SELECT * FROM year_levels ORDER BY year_level")->fetchAll();

// Filter attendance
$filter_course = $_GET['course_id'] ?? '';
$filter_year = $_GET['year_level'] ?? '';

$query = "SELECT a.*, u.username, u.course_program, u.year_level, c.course_name
          FROM attendance a
          JOIN users u ON a.user_id = u.id
          JOIN courses c ON a.course_id = c.id
          WHERE 1=1";
$params = [];

if ($filter_course !== '') {
    $query .= " AND c.id = ?";
    $params[] = $filter_course;
}
if ($filter_year !== '') {
    $query .= " AND u.year_level = ?";
    $params[] = $filter_year;
}

$query .= " ORDER BY a.attendance_date DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$attendances = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Manage</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        form.excuse-action-form { display: inline-block; margin: 0; }
        textarea.admin-comment { width: 100%; height: 50px; }
    </style>
</head>
<body>
<div class="container">
    <h2>Admin Management</h2>
    <p class="logout-link"><a href="logout.php">Logout</a></p>

    <?php if ($message): ?>
        <p class="success-message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <h3>Add New Course</h3>
    <form method="post" action="">
        <label>Course Name:</label>
        <input type="text" name="course_name" required>
        <label>Course Code (optional):</label>
        <input type="text" name="course_code">
        <button type="submit" name="add_course">Add Course</button>
    </form>

    <h3>Add New Year Level</h3>
    <form method="post" action="">
        <label>Year Level (number):</label>
        <input type="number" name="year_level" min="1" required>
        <button type="submit" name="add_year_level">Add Year Level</button>
    </form>

    <h3>Attendance Records</h3>
    <form method="get" class="filter-form" action="">
        <label for="course_id">Filter by Course:</label>
        <select name="course_id" id="course_id">
            <option value="">--All--</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= $course['id'] ?>" <?= ($filter_course == $course['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($course['course_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="year_level">Filter by Year Level:</label>
        <select name="year_level" id="year_level">
            <option value="">--All--</option>
            <?php foreach ($year_levels as $yl): ?>
                <option value="<?= $yl['year_level'] ?>" <?= ($filter_year == $yl['year_level']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($yl['year_level']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Filter</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>Student Username</th>
                <th>Course/Program</th>
                <th>Year Level</th>
                <th>Course</th>
                <th>Date</th>
                <th>Status</th>
                <th>Late</th>
                <th>Excuse Letter</th>
                <th>Excuse Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($attendances): ?>
            <?php foreach ($attendances as $att): ?>
                <tr>
                    <td><?= htmlspecialchars($att['username']) ?></td>
                    <td><?= htmlspecialchars($att['course_program']) ?></td>
                    <td><?= htmlspecialchars($att['year_level']) ?></td>
                    <td><?= htmlspecialchars($att['course_name']) ?></td>
                    <td><?= htmlspecialchars($att['attendance_date']) ?></td>
                    <td><?= htmlspecialchars($att['status']) ?></td>
                    <td><?= $att['is_late'] ? 'Yes' : 'No' ?></td>
                    <td>
                        <?php if ($att['excuse_letter']): ?>
                            <a href="<?= htmlspecialchars($att['excuse_letter']) ?>" target="_blank">View</a>
                        <?php else: ?>
                            N/A
                        <?php endif; ?>
                    </td>
                    <td><?= ucfirst($att['excuse_status'] ?? 'N/A') ?></td>
                    <td>
                        <?php if ($att['excuse_letter'] && ($att['excuse_status'] === 'pending' || $att['excuse_status'] === null)): ?>
                            <form method="post" class="excuse-action-form" onsubmit="return confirm('Are you sure?');">
                                <input type="hidden" name="attendance_id" value="<?= $att['id'] ?>">
                                <textarea name="admin_comment" class="admin-comment" placeholder="Optional comment"></textarea><br>
                                <button type="submit" name="excuse_action" value="accept">Accept</button>
                                <button type="submit" name="excuse_action" value="reject">Reject</button>
                            </form>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="10">No attendance records found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
</body>
</html>
