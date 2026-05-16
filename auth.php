<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function loginRedirectPath() {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $needle = '/login_register/';
    $pos = strpos($script, $needle);

    if ($pos === false) {
        return 'index.php';
    }

    return substr($script, 0, $pos + strlen($needle)) . 'index.php';
}

function requireLogin() {
    if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
        header("Location: " . loginRedirectPath());
        exit();
    }
}

function requireRole($role) {
    requireLogin();

    $currentRole = strtolower(trim((string) $_SESSION['role']));
    $expectedRole = strtolower(trim((string) $role));

    $aliases = [
        'admin' => ['admin', 'administrador'],
        'administrador' => ['admin', 'administrador'],
        'docent' => ['docent', 'docente'],
        'docente' => ['docent', 'docente'],
        'student' => ['student', 'estudiante'],
        'estudiante' => ['student', 'estudiante'],
    ];

    $validRoles = $aliases[$expectedRole] ?? [$expectedRole];

    if (!in_array($currentRole, $validRoles, true)) {
        header("Location: " . loginRedirectPath());
        exit();
    }
}
