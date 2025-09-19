<?php
session_start();
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? '';
    $course_program = trim($_POST['course_program'] ?? '');
    $year_level = $_POST['year_level'] ?? null;

    $errors = [];

    // Basic validation
    if ($username === '') {
        $errors[] = "Username is required.";
    }
    if ($password === '') {
        $errors[] = "Password is required.";
    }
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }
    if (!in_array($role, ['student', 'admin'])) {
        $errors[] = "Invalid role selected.";
    }

    // For students, course_program and year_level are required
    if ($role === 'student') {
        if ($course_program === '') {
            $errors[] = "Course/Program is required for students.";
        }
        if ($year_level === '' || !is_numeric($year_level) || $year_level < 1) {
            $errors[] = "Valid Year Level is required for students.";
        }
    } else {
        // For admin, clear these fields
        $course_program = null;
        $year_level = null;
    }

    // Check if username already exists
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        $errors[] = "Username already taken.";
    }

    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare('INSERT INTO users (username, password, role, course_program, year_level) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$username, $hashed_password, $role, $course_program, $year_level]);

        $_SESSION['success'] = "Registration successful. You can now login.";
        header('Location: login.php');
        exit;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Register</title>
    <script>
        function toggleStudentFields() {
            var role = document.getElementById('role').value;
            var studentFields = document.getElementById('studentFields');
            if (role === 'student') {
                studentFields.style.display = 'block';
            } else {
                studentFields.style.display = 'none';
            }
        }
        window.onload = function() {
            toggleStudentFields();
        };
    </script><link rel="stylesheet" href="css/style.css">
</head>
<body>
<h2>Register</h2>

<?php
if (!empty($errors)) {
    echo '<ul style="color:red;">';
    foreach ($errors as $error) {
        echo '<li>' . htmlspecialchars($error) . '</li>';
    }
    echo '</ul>';
}
?>

<form method="post" action="">
    Username: <input type="text" name="username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"><br><br>

    Password: <input type="password" name="password" required><br><br>

    Confirm Password: <input type="password" name="confirm_password" required><br><br>

    Role:
    <select name="role" id="role" onchange="toggleStudentFields()" required>
        <option value="">--Select Role--</option>
        <option value="student" <?= (($_POST['role'] ?? '') === 'student') ? 'selected' : '' ?>>Student</option>
        <option value="admin" <?= (($_POST['role'] ?? '') === 'admin') ? 'selected' : '' ?>>Admin</option>
    </select><br><br>

    <div id="studentFields" style="display:none;">
        Course/Program: <input type="text" name="course_program" value="<?= htmlspecialchars($_POST['course_program'] ?? '') ?>"><br><br>
        Year Level: <input type="number" name="year_level" min="1" value="<?= htmlspecialchars($_POST['year_level'] ?? '') ?>"><br><br>
    </div>

    <button type="submit">Register</button>
</form>

<p><a href="login.php">Back to Login</a></p>
</body>
</html>
