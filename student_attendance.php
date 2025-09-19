<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch courses for the student's course_program (optional: or all courses)
$stmt = $pdo->prepare("SELECT * FROM courses ORDER BY course_name");
$stmt->execute();
$courses = $stmt->fetchAll();

$message = '';
$error = '';

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_id = $_POST['course_id'] ?? '';
    $status = $_POST['status'] ?? '';
    $is_late = isset($_POST['is_late']) ? 1 : 0;
    $date = date('Y-m-d');
    $excuse_letter_path = null;

    // Validate inputs
    if ($course_id === '' || !in_array($status, ['present', 'absent'])) {
        $error = "Please select course and status.";
    } else {
        // Check if attendance already exists for this user, course, and date
        $stmt = $pdo->prepare("SELECT id FROM attendance WHERE user_id = ? AND course_id = ? AND attendance_date = ?");
        $stmt->execute([$user_id, $course_id, $date]);
        if ($stmt->fetch()) {
            $error = "You have already marked attendance for this course today.";
        } else {
            // Handle file upload if exists
            if (isset($_FILES['excuse_letter']) && $_FILES['excuse_letter']['error'] !== UPLOAD_ERR_NO_FILE) {
                $allowed_types = ['application/pdf', 'image/jpeg', 'image/png'];
                $file = $_FILES['excuse_letter'];

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $error = "Error uploading file.";
                } elseif (!in_array($file['type'], $allowed_types)) {
                    $error = "Only PDF, JPG, and PNG files are allowed for excuse letter.";
                } elseif ($file['size'] > 2 * 1024 * 1024) { // 2MB limit
                    $error = "Excuse letter file size must be less than 2MB.";
                } else {
                    // Create uploads directory if not exists
                    $upload_dir = __DIR__ . '/uploads/excuse_letters/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }

                    // Generate unique filename
                    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $filename = 'excuse_' . $user_id . '_' . $course_id . '_' . $date . '_' . time() . '.' . $ext;
                    $destination = $upload_dir . $filename;

                    if (move_uploaded_file($file['tmp_name'], $destination)) {
                        $excuse_letter_path = 'uploads/excuse_letters/' . $filename;
                    } else {
                        $error = "Failed to save the uploaded file.";
                    }
                }
            }

            if (!$error) {
                // Insert attendance with excuse_status = 'pending' if excuse letter uploaded, else NULL
                $excuse_status = $excuse_letter_path ? 'pending' : null;

                $stmt = $pdo->prepare("INSERT INTO attendance (user_id, course_id, attendance_date, status, is_late, excuse_letter, excuse_status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $course_id, $date, $status, $is_late, $excuse_letter_path, $excuse_status]);
                $message = "Attendance recorded successfully.";
            }
        }
    }
}

// Fetch student's attendance history including excuse_status
$stmt = $pdo->prepare("
    SELECT a.*, c.course_name 
    FROM attendance a
    JOIN courses c ON a.course_id = c.id
    WHERE a.user_id = ?
    ORDER BY a.attendance_date DESC
");
$stmt->execute([$user_id]);
$attendances = $stmt->fetchAll();

// Prepare notifications for accepted/rejected excuse letters
$notifications = [];
foreach ($attendances as $att) {
    if (!empty($att['excuse_letter']) && isset($att['excuse_status'])) {
        if ($att['excuse_status'] === 'accepted') {
            $notifications[] = "Your excuse letter for <strong>" . htmlspecialchars($att['course_name']) . "</strong> on <strong>" . htmlspecialchars($att['attendance_date']) . "</strong> has been <span style='color:green;'>accepted</span>.";
        } elseif ($att['excuse_status'] === 'rejected') {
            $notifications[] = "Your excuse letter for <strong>" . htmlspecialchars($att['course_name']) . "</strong> on <strong>" . htmlspecialchars($att['attendance_date']) . "</strong> has been <span style='color:red;'>rejected</span>.";
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Student Attendance</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="container">
    <h2>Mark Your Attendance</h2>
    <p class="logout-link"><a href="logout.php">Logout</a></p>

    <?php if ($message): ?>
        <p class="success-message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="error-list"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="post" action="" enctype="multipart/form-data">
        <label for="course_id">Select Course:</label>
        <select name="course_id" id="course_id" required>
            <option value="">--Select Course--</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= $course['id'] ?>"><?= htmlspecialchars($course['course_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Status:</label>
        <label><input type="radio" name="status" value="present" required> Present</label>
        <label><input type="radio" name="status" value="absent" required> Absent</label>

        <label><input type="checkbox" name="is_late" value="1"> Late</label>

        <label for="excuse_letter">Upload Excuse Letter (optional):</label>
        <input type="file" name="excuse_letter" id="excuse_letter" accept=".pdf, .jpg, .jpeg, .png">

        <button type="submit">Submit Attendance</button>
    </form>

    <?php if ($notifications): ?>
        <div class="excuse-notifications" style="border:1px solid #ccc; padding:10px; margin:20px 0; background:#f9f9f9;">
            <h3>Excuse Letter Notifications</h3>
            <ul>
                <?php foreach ($notifications as $note): ?>
                    <li><?= $note ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <h3>Your Attendance History</h3>
    <table>
        <thead>
            <tr>
                <th>Course</th>
                <th>Date</th>
                <th>Status</th>
                <th>Late</th>
                <th>Excuse Letter</th>
                <th>Excuse Status</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($attendances): ?>
            <?php foreach ($attendances as $att): ?>
                <tr>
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
                    <td>
                        <?php
                        if (!empty($att['excuse_letter'])) {
                            echo ucfirst($att['excuse_status'] ?? 'pending');
                        } else {
                            echo 'N/A';
                        }
                        ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="6">No attendance records found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
</body>
</html>
