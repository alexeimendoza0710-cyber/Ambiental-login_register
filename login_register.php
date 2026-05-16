<?php
session_start();
require_once __DIR__ . '/config.php';

$errors = [
    'login' => $_SESSION['login_error'] ?? '',
    'register' => $_SESSION['register_error'] ?? ''
];

$activeForm = $_SESSION['active_form'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $_SESSION['login_error'] = 'Completa correo y contraseña.';
            $_SESSION['active_form'] = 'login';
            header('Location: login_register.php');
            exit();
        }

        $stmt = $conn->prepare('SELECT id, name, email, password, role FROM users WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        $storedPassword = $user['password'] ?? '';
        $passwordIsValid = $user && (
            password_verify($password, $storedPassword) ||
            hash_equals((string) $storedPassword, (string) $password)
        );

        if (!$passwordIsValid) {
            $_SESSION['login_error'] = 'Correo o contraseña incorrectos.';
            $_SESSION['active_form'] = 'login';
            header('Location: login_register.php');
            exit();
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        unset($_SESSION['login_error'], $_SESSION['register_error'], $_SESSION['active_form']);

        $role = strtolower(trim($user['role']));
        if ($role === 'administrador' || $role === 'admin') {
            header('Location: dashboards/admin_dashboard.php');
        } elseif ($role === 'docent' || $role === 'docente') {
            header('Location: dashboards/docent_dashboard.php');
        } else {
            header('Location: dashboards/student_dashboard.php');
        }
        exit();
    }

    if (isset($_POST['register'])) {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($name === '' || $email === '' || $password === '') {
            $_SESSION['register_error'] = 'Completa todos los campos.';
            $_SESSION['active_form'] = 'register';
            header('Location: login_register.php');
            exit();
        }

        $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();

        if ($stmt->get_result()->fetch_assoc()) {
            $_SESSION['register_error'] = 'Ese correo ya está registrado.';
            $_SESSION['active_form'] = 'register';
            header('Location: login_register.php');
            exit();
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $defaultRole = 'student';
        $stmt = $conn->prepare('INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('ssss', $name, $email, $hashedPassword, $defaultRole);
        $stmt->execute();

        $_SESSION['login_error'] = 'Cuenta creada. Ya puedes iniciar sesión.';
        $_SESSION['active_form'] = 'login';
        header('Location: login_register.php');
        exit();
    }
}

function showError($error) {
    return !empty($error) ? "<p class='error-message'>$error</p>" : '';
}

function isActiveForm($formName, $activeForm) {
    return $formName === $activeForm ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso | EduAmbiental</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="<?= $activeForm === 'register' ? 'is-register' : 'is-login' ?>">

<div class="container">
    <div class="panel">
        <section class="brand-panel">
            <div>
                <div class="brand-badge"><i data-lucide="leaf"></i> EduAmbiental</div>
                <h1 class="brand-title">Educación que respira naturaleza.</h1>
                <p class="brand-copy">
                    Clases, materiales y actividades conectadas en un entorno claro para docentes y estudiantes.
                </p>
            </div>
            <div class="brand-visual" aria-hidden="true">
                <div class="eco-metric">
                    <i data-lucide="sprout"></i>
                    <div><strong>Eco</strong><span>Aprendizaje guiado</span></div>
                </div>
                <div class="eco-metric">
                    <i data-lucide="book-open-check"></i>
                    <div><strong>Aula</strong><span>Materiales y retos</span></div>
                </div>
                <div class="eco-metric">
                    <i data-lucide="users-round"></i>
                    <div><strong>Comunidad</strong><span>Docentes y estudiantes</span></div>
                </div>
            </div>
        </section>

        <section class="forms-panel">
            <div class="form-shell">
                <div class="form-box <?= isActiveForm('login', $activeForm); ?>" id="login-form">
                    <div class="form-header form-header-row">
                        <div>
                            <h2 class="form-title">Iniciar sesión</h2>
                            <p class="form-subtitle">Entra a tu panel según tu rol y continúa donde lo dejaste.</p>
                        </div>
                        <button type="button" class="form-swap-icon" onclick="showForm('register-form')" title="Crear cuenta" aria-label="Crear cuenta">
                            <i data-lucide="user-round-plus"></i>
                        </button>
                    </div>

                    <form action="login_register.php" method="post">
                        <?= showError($errors['login']); ?>

                        <div class="field">
                            <span class="field-icon"><i data-lucide="mail"></i></span>
                            <input type="email" name="email" placeholder="Correo electrónico" required>
                        </div>

                        <div class="field input-box">
                            <span class="field-icon"><i data-lucide="lock-keyhole"></i></span>
                            <input type="password" name="password" id="loginPassword" placeholder="Contraseña" required>
                            <button type="button" class="toggle-password" onclick="togglePassword('loginPassword', this)" aria-label="Mostrar contraseña">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>

                        <div class="actions-row">
                            <a class="forgot-link" href="#">¿Olvidaste tu contraseña?</a>
                        </div>

                        <button class="submit-btn" type="submit" name="login"><i data-lucide="arrow-right"></i> Ingresar</button>

                    </form>
                </div>

                <div class="form-box <?= isActiveForm('register', $activeForm); ?>" id="register-form">
                    <div class="form-header form-header-row">
                        <div>
                            <h2 class="form-title">Registro</h2>
                            <p class="form-subtitle">Tu cuenta inicia como estudiante. Luego podrás unirte a clases con un código.</p>
                        </div>
                        <button type="button" class="form-swap-icon" onclick="showForm('login-form')" title="Iniciar sesión" aria-label="Iniciar sesión">
                            <i data-lucide="log-in"></i>
                        </button>
                    </div>

                    <form action="login_register.php" method="post">
                        <?= showError($errors['register']); ?>

                        <div class="field">
                            <span class="field-icon"><i data-lucide="user-round"></i></span>
                            <input type="text" name="name" placeholder="Nombre completo" required>
                        </div>

                        <div class="field">
                            <span class="field-icon"><i data-lucide="mail"></i></span>
                            <input type="email" name="email" placeholder="Correo electrónico" required>
                        </div>

                        <div class="field input-box">
                            <span class="field-icon"><i data-lucide="lock-keyhole"></i></span>
                            <input type="password" name="password" id="registerPassword" placeholder="Contraseña" required>
                            <button type="button" class="toggle-password" onclick="togglePassword('registerPassword', this)" aria-label="Mostrar contraseña">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>

                        <button class="submit-btn" type="submit" name="register"><i data-lucide="badge-check"></i> Registrarme</button>

                    </form>
                </div>
            </div>
        </section>
    </div>
</div>

<script>
  /* Show/hide forms + sync body class for the current mode */
  function showForm(id) {
    var forms = document.querySelectorAll('.form-box');
    forms.forEach(function(f) { f.classList.remove('active'); });
    document.getElementById(id).classList.add('active');
    document.body.className = id === 'register-form' ? 'is-register' : 'is-login';
  }

  /* Toggle password visibility */
  function togglePassword(inputId, btn) {
    var input = document.getElementById(inputId);
    var icon  = btn.querySelector('i[data-lucide]');
    if (input.type === 'password') {
      input.type = 'text';
      if (icon) { icon.setAttribute('data-lucide', 'eye-off'); lucide.createIcons(); }
    } else {
      input.type = 'password';
      if (icon) { icon.setAttribute('data-lucide', 'eye'); lucide.createIcons(); }
    }
  }

  if (window.lucide) window.lucide.createIcons();
</script>
</body>
</html>
