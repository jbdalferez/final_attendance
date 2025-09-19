<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    // Not logged in, redirect to login page
    header('Location: login.php');
    exit;
}

// Redirect based on role
if ($_SESSION['role'] === 'admin') {
    header('Location: admin_manage.php');  // Admin dashboard/manage page
    exit;
} else if ($_SESSION['role'] === 'student') {
    header('Location: student_attendance.php');  // Student attendance page
    exit;
} else {
    // Unknown role, logout for safety
    session_destroy();
    header('Location: login.php');
    exit;
}
