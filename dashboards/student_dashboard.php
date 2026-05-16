<?php
require_once '../auth.php';
requireRole('student');
require_once '../config.php';
require_once __DIR__ . '/api/helpers.php';

ensureLearningSchema($conn);

$student_id = currentUserId($conn);

$stmt = $conn->prepare("SELECT name, email, role, created_at FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$account_user = $stmt->get_result()->fetch_assoc() ?: [];

$name = htmlspecialchars($account_user['name'] ?? $_SESSION['name'], ENT_QUOTES, 'UTF-8');
$account_email = htmlspecialchars($account_user['email'] ?? $_SESSION['email'], ENT_QUOTES, 'UTF-8');
$account_created = !empty($account_user['created_at']) ? date('d/m/Y', strtotime($account_user['created_at'])) : 'Sin fecha';
$initial = strtoupper(substr($name, 0, 1));

$stmt = $conn->prepare("
  SELECT c.*, u.name AS docent_name, cm.status, cm.joined_at,
    (SELECT COUNT(*) FROM materials m WHERE m.class_id = c.id) AS material_count,
    (SELECT COUNT(*) FROM evaluations e WHERE e.class_id = c.id AND e.status IN ('active','finished')) AS activity_count,
    (SELECT COUNT(*) FROM evaluations e
      WHERE e.class_id = c.id AND e.status = 'active'
      AND NOT EXISTS (
        SELECT 1 FROM evaluation_sessions es
        WHERE es.evaluation_id = e.id AND es.student_id = ? AND es.status = 'finished'
      )
    ) AS pending_activity_count
  FROM class_members cm
  JOIN classes c ON c.id = cm.class_id
  JOIN users u ON u.id = c.docent_id
  WHERE cm.student_id = ? AND cm.status = 'accepted'
  ORDER BY cm.joined_at DESC
");
$stmt->bind_param("ii", $student_id, $student_id);
$stmt->execute();
$my_classes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("
  SELECT c.name, c.subject, c.invite_code, u.name AS docent_name, cm.status, cm.joined_at
  FROM class_members cm
  JOIN classes c ON c.id = cm.class_id
  JOIN users u ON u.id = c.docent_id
  WHERE cm.student_id = ? AND cm.status = 'pending'
  ORDER BY cm.joined_at DESC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$pending_classes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("
  SELECT m.*, c.name AS class_name
  FROM materials m
  JOIN class_members cm ON cm.class_id = m.class_id AND cm.student_id = ? AND cm.status = 'accepted'
  JOIN classes c ON c.id = m.class_id
  ORDER BY m.created_at DESC
  LIMIT 6
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$recent_materials = array_map('materialPayload', $stmt->get_result()->fetch_all(MYSQLI_ASSOC));

$stmt = $conn->prepare("
  SELECT e.*, c.name AS class_name,
    (SELECT COUNT(*) FROM questions q WHERE q.evaluation_id = e.id) AS question_count,
    (SELECT COALESCE(SUM(q.points),0) FROM questions q WHERE q.evaluation_id = e.id) AS total_points,
    (SELECT COUNT(*) FROM questions q WHERE q.evaluation_id = e.id AND q.question_type IN ('written','file')) AS manual_question_count,
    (SELECT es.status FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.student_id = ? LIMIT 1) AS session_status,
    (SELECT es.score FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.student_id = ? LIMIT 1) AS session_score,
    (SELECT es.grading_status FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.student_id = ? LIMIT 1) AS grading_status
  FROM evaluations e
  JOIN classes c ON c.id = e.class_id
  JOIN class_members cm ON cm.class_id = c.id AND cm.student_id = ? AND cm.status = 'accepted'
  WHERE e.status IN ('active','finished')
  ORDER BY FIELD(e.status, 'active', 'finished'), e.created_at DESC
");
$stmt->bind_param("iiii", $student_id, $student_id, $student_id, $student_id);
$stmt->execute();
$activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$total_classes = count($my_classes);
$total_pending = count($pending_classes);
$total_materials = array_sum(array_map(fn($class) => intval($class['material_count']), $my_classes));
$pending_activities = array_sum(array_map(fn($class) => intval($class['pending_activity_count']), $my_classes));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Panel Estudiante - EduAmbiental</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="stylesheet" href="../assets/css/dashboard.css">
  <style>
    .dashboard-section { display: none; }
    .dashboard-section.active { display: block; }
    .student-action-card {
      display: grid;
      grid-template-columns: 46px 1fr auto;
      align-items: center;
      gap: 14px;
      padding: 18px;
      margin-bottom: 24px;
      border-radius: var(--radius);
      background: linear-gradient(135deg, var(--primary-xlight), #ECFDF5);
      border: 1px solid var(--primary-light);
    }
    .student-action-icon,
    .module-icon {
      width: 46px;
      height: 46px;
      border-radius: 14px;
      background: var(--primary);
      color: white;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .student-action-title { font-size: 15px; font-weight: 800; color: var(--gray-800); margin-bottom: 4px; }
    .student-action-text { font-size: 13px; color: var(--gray-500); line-height: 1.45; }
    .join-inline {
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: min(360px, 100%);
    }
    .join-inline .form-control { height: 38px; text-transform: uppercase; }
    .class-card-cover {
      justify-content: space-between;
      padding: 0 18px;
    }
    .class-card-initials {
      font-size: 34px;
      font-weight: 800;
      letter-spacing: .5px;
    }
    .class-card-badge {
      width: 38px;
      height: 38px;
      border-radius: 12px;
      background: rgba(255,255,255,.86);
      box-shadow: 0 8px 20px rgba(15,23,42,.08);
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .resource-grid,
    .activity-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 16px;
    }
    .module-block { margin-bottom: 24px; }
    .module-heading {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 12px;
      color: var(--gray-800);
      font-weight: 800;
    }
    .module-icon {
      width: 34px;
      height: 34px;
      border-radius: 10px;
      background: var(--primary-xlight);
      color: var(--primary);
    }
    .resource-card,
    .activity-card {
      border: 1px solid var(--gray-100);
      border-radius: var(--radius);
      background: var(--white);
      box-shadow: var(--shadow);
      overflow: hidden;
    }
    .resource-card-body,
    .activity-card-body { padding: 16px; }
    .resource-title,
    .activity-title { font-size: 15px; font-weight: 800; color: var(--gray-800); margin-bottom: 6px; }
    .resource-meta,
    .activity-meta { font-size: 12px; color: var(--gray-400); line-height: 1.4; }
    .resource-preview {
      border-top: 1px solid var(--gray-100);
      background: var(--gray-50);
      min-height: 180px;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }
    .resource-preview iframe,
    .resource-preview video,
    .resource-preview img {
      width: 100%;
      height: 220px;
      border: 0;
      display: block;
      object-fit: cover;
    }
    .file-fallback {
      padding: 24px;
      text-align: center;
      color: var(--gray-500);
    }
    .file-fallback svg { width: 34px; height: 34px; margin-bottom: 10px; color: var(--primary); }
    .detail-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 18px;
      flex-wrap: wrap;
    }
    .evaluation-shell {
      max-width: 920px;
      margin: 0 auto;
    }
    .question-box {
      padding: 18px;
      border: 1px solid var(--gray-100);
      border-radius: var(--radius);
      background: var(--white);
      margin-bottom: 14px;
    }
    .question-options {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
      margin-top: 14px;
    }
    .answer-option {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 12px;
      border-radius: var(--radius-sm);
      border: 1px solid var(--gray-200);
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      color: var(--gray-700);
    }
    .answer-option:hover { border-color: var(--primary); background: var(--primary-xlight); }
    .empty-icon,
    .empty-state .empty-icon {
      width: 58px;
      height: 58px;
      border-radius: 16px;
      background: var(--primary-xlight);
      color: var(--primary);
      display: flex;
      align-items: center;
      justify-content: center;
      opacity: 1;
    }
    .empty-state .empty-icon { margin: 0 auto 14px; }
    @media (max-width: 760px) {
      .student-action-card { grid-template-columns: 46px 1fr; }
      .join-inline { grid-column: 1 / -1; flex-direction: column; align-items: stretch; }
      .question-options { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo">
    <div class="logo-icon"><i data-lucide="leaf"></i></div>
    <div>
      <div class="logo-text">EduAmbiental</div>
      <div class="logo-sub">Panel Estudiante</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Principal</div>
    <button class="nav-item active" data-section="sec-overview">
      <span class="nav-icon"><i data-lucide="layout-dashboard"></i></span>
      <span class="nav-label">Resumen</span>
    </button>
    <button class="nav-item" data-section="sec-classes">
      <span class="nav-icon"><i data-lucide="book-open"></i></span>
      <span class="nav-label">Mis Clases</span>
    </button>
    <button class="nav-item" data-section="sec-activities">
      <span class="nav-icon"><i data-lucide="clipboard-check"></i></span>
      <span class="nav-label">Actividades</span>
    </button>
    <button class="nav-item" data-section="sec-join">
      <span class="nav-icon"><i data-lucide="key-round"></i></span>
      <span class="nav-label">Unirse</span>
    </button>
    <button class="nav-item" data-section="sec-account">
      <span class="nav-icon"><i data-lucide="user-cog"></i></span>
      <span class="nav-label">Cuenta</span>
    </button>
  </nav>

  <div class="sidebar-footer">
    <div class="user-card">
      <div class="user-avatar"><?= $initial ?></div>
      <div class="user-info">
        <div class="user-name"><?= $name ?></div>
        <div class="user-role">Estudiante</div>
      </div>
      <a href="../logout.php" class="logout-btn" title="Cerrar sesion"><i data-lucide="log-out"></i></a>
    </div>
  </div>
</aside>

<div class="main-content">
  <header class="topbar">
    <div>
      <div class="topbar-title" id="page-title">Resumen</div>
      <div class="topbar-subtitle">Tu espacio de aprendizaje ambiental, <?= explode(' ', $name)[0] ?></div>
    </div>
    <div class="topbar-actions">
      <button class="btn btn-secondary btn-sm" onclick="activateSection('sec-account')"><i data-lucide="settings"></i> Cuenta</button>
      <button class="btn btn-primary btn-sm" onclick="activateSection('sec-join')"><i data-lucide="key-round"></i> Unirme a clase</button>
    </div>
  </header>

  <div class="page-content">
    <section class="dashboard-section active" id="sec-overview">
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="book-open"></i></div>
          <div class="stat-info"><div class="stat-value"><?= $total_classes ?></div><div class="stat-label">Clases Activas</div></div>
        </div>
        <div class="stat-card">
          <div class="stat-icon amber"><i data-lucide="clock-3"></i></div>
          <div class="stat-info"><div class="stat-value"><?= $total_pending ?></div><div class="stat-label">Solicitudes Pendientes</div></div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><i data-lucide="folder-open"></i></div>
          <div class="stat-info"><div class="stat-value"><?= $total_materials ?></div><div class="stat-label">Materiales Disponibles</div></div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="clipboard-check"></i></div>
          <div class="stat-info"><div class="stat-value"><?= $pending_activities ?></div><div class="stat-label">Actividades por Responder</div></div>
        </div>
      </div>

      <div class="student-action-card">
        <div class="student-action-icon"><i data-lucide="key-round"></i></div>
        <div>
          <div class="student-action-title">Unete a una clase con el codigo del docente</div>
          <div class="student-action-text">Cuando envies la solicitud, el docente podra aprobarte desde su panel. Al ser aceptado veras materiales, modulos y actividades.</div>
        </div>
        <form class="join-inline" id="form-join-inline">
          <input class="form-control" name="invite_code" placeholder="ABC123" maxlength="12" required>
          <button class="btn btn-primary btn-sm" type="submit"><i data-lucide="send"></i> Solicitar</button>
        </form>
      </div>

      <div class="grid-2">
        <div class="card">
          <div class="card-header">
            <div class="card-title"><i data-lucide="book-open"></i> Clases recientes</div>
            <button class="btn btn-outline btn-sm" onclick="activateSection('sec-classes')">Ver todas</button>
          </div>
          <div class="card-body">
            <?php if(empty($my_classes)): ?>
              <div class="empty-state">
                <div class="empty-icon"><i data-lucide="book-plus"></i></div>
                <h3>Aun no estas en clases</h3>
                <p>Ingresa el codigo que te compartio tu docente.</p>
              </div>
            <?php else: ?>
              <div class="class-grid">
                <?php foreach(array_slice($my_classes, 0, 4) as $class): ?>
                  <div class="class-card" onclick="openClass(<?= $class['id'] ?>)">
                    <div class="class-card-cover" style="background:<?= htmlspecialchars($class['cover_color']) ?>20;color:<?= htmlspecialchars($class['cover_color']) ?>">
                      <span class="class-card-initials"><?= strtoupper(substr($class['name'], 0, 2)) ?></span>
                      <span class="class-card-badge"><i data-lucide="school"></i></span>
                    </div>
                    <div class="class-card-body">
                      <div class="class-card-name"><?= htmlspecialchars($class['name']) ?></div>
                      <div class="class-card-meta"><?= htmlspecialchars($class['subject'] ?: 'General') ?> - <?= intval($class['material_count']) ?> materiales</div>
                      <div class="class-card-code">
                        <span style="font-size:12px;color:var(--gray-400)">Docente</span>
                        <span class="badge badge-blue"><?= htmlspecialchars($class['docent_name']) ?></span>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><div class="card-title"><i data-lucide="folder-clock"></i> Material reciente</div></div>
          <div class="card-body">
            <?php if(empty($recent_materials)): ?>
              <div class="empty-state">
                <div class="empty-icon"><i data-lucide="folder-open"></i></div>
                <h3>Sin materiales aun</h3>
                <p>Cuando tu docente suba recursos apareceran aqui.</p>
              </div>
            <?php else: ?>
              <?php foreach($recent_materials as $material): ?>
                <div class="material-item">
                  <div class="material-icon" style="background:var(--primary-xlight);color:var(--primary)"><i data-lucide="<?= $material['embed_type'] === 'video' || $material['embed_type'] === 'youtube' ? 'video' : ($material['embed_type'] === 'pdf' ? 'file-text' : 'folder-open') ?>"></i></div>
                  <div class="material-info">
                    <div class="material-name"><?= htmlspecialchars($material['title']) ?></div>
                    <div class="material-meta"><?= htmlspecialchars($material['class_name']) ?> - <?= htmlspecialchars($material['module_name']) ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-classes">
      <div class="card">
        <div class="card-header"><div class="card-title"><i data-lucide="book-open-check"></i> Mis clases</div></div>
        <div class="card-body">
          <?php if(empty($my_classes)): ?>
            <div class="empty-state"><div class="empty-icon"><i data-lucide="book-plus"></i></div><h3>No tienes clases aceptadas</h3><p>Solicita ingreso con un codigo de invitacion.</p></div>
          <?php else: ?>
            <div class="class-grid">
              <?php foreach($my_classes as $class): ?>
                <div class="class-card" onclick="openClass(<?= $class['id'] ?>)">
                  <div class="class-card-cover" style="background:<?= htmlspecialchars($class['cover_color']) ?>20;color:<?= htmlspecialchars($class['cover_color']) ?>">
                    <span class="class-card-initials"><?= strtoupper(substr($class['name'], 0, 2)) ?></span>
                    <span class="class-card-badge"><i data-lucide="school"></i></span>
                  </div>
                  <div class="class-card-body">
                    <div class="class-card-name"><?= htmlspecialchars($class['name']) ?></div>
                    <div class="class-card-meta"><?= htmlspecialchars($class['subject'] ?: 'General') ?> - <?= intval($class['activity_count']) ?> actividades</div>
                    <div class="class-card-code">
                      <span style="font-size:12px;color:var(--gray-400)"><?= intval($class['material_count']) ?> materiales</span>
                      <span class="invite-code"><?= htmlspecialchars($class['invite_code']) ?></span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-activities">
      <div class="card">
        <div class="card-header"><div class="card-title"><i data-lucide="clipboard-check"></i> Actividades</div></div>
        <div class="card-body">
          <?php if(empty($activities)): ?>
            <div class="empty-state"><div class="empty-icon"><i data-lucide="clipboard-list"></i></div><h3>No hay actividades disponibles</h3><p>Las actividades publicadas por tus docentes apareceran aqui.</p></div>
          <?php else: ?>
            <div class="activity-grid">
              <?php foreach($activities as $activity): ?>
                <?php $finished = ($activity['session_status'] ?? '') === 'finished'; ?>
                <?php $pendingGrade = ($activity['grading_status'] ?? '') === 'pending_manual'; ?>
                <div class="activity-card">
                  <div class="activity-card-body">
                    <div class="activity-title"><?= htmlspecialchars($activity['title']) ?></div>
                    <div class="activity-meta"><?= htmlspecialchars($activity['class_name']) ?> - <?= intval($activity['question_count']) ?> preguntas - <?= intval($activity['total_points']) ?> pts<?= intval($activity['manual_question_count'] ?? 0) ? ' - revision manual' : '' ?></div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:14px">
                      <span class="badge <?= $finished ? ($pendingGrade ? 'badge-amber' : 'badge-green') : ($activity['status'] === 'active' ? 'badge-blue' : 'badge-gray') ?>"><?= $finished ? ($pendingGrade ? 'En revision' : 'Nota ' . number_format(floatval($activity['session_score']), 1, ',', '')) : ucfirst($activity['status']) ?></span>
                      <?php if($finished): ?>
                        <button class="btn btn-secondary btn-sm" onclick="startEvaluation(<?= $activity['id'] ?>)">Ver resultado</button>
                      <?php elseif($activity['status'] === 'active'): ?>
                        <button class="btn btn-primary btn-sm" onclick="startEvaluation(<?= $activity['id'] ?>)"><i data-lucide="play"></i> Responder</button>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-join">
      <div class="grid-2">
        <div class="card">
          <div class="card-header"><div class="card-title"><i data-lucide="key-round"></i> Unirme a una clase</div></div>
          <div class="card-body">
            <form id="form-join-card">
              <div class="form-group">
                <label class="form-label">Codigo de invitacion</label>
                <input class="form-control" name="invite_code" placeholder="Ej: ABC123" maxlength="12" required style="text-transform:uppercase">
              </div>
              <button class="btn btn-primary" type="submit"><i data-lucide="send"></i> Enviar solicitud</button>
            </form>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><div class="card-title"><i data-lucide="clock-3"></i> Solicitudes pendientes</div></div>
          <div class="card-body">
            <?php if(empty($pending_classes)): ?>
              <div class="empty-state"><div class="empty-icon"><i data-lucide="circle-check"></i></div><h3>Sin solicitudes pendientes</h3><p>Cuando solicites acceso a una clase, aparecera aqui.</p></div>
            <?php else: ?>
              <div class="table-wrap">
                <table>
                  <thead><tr><th>Clase</th><th>Docente</th><th>Estado</th></tr></thead>
                  <tbody>
                    <?php foreach($pending_classes as $class): ?>
                      <tr>
                        <td><strong><?= htmlspecialchars($class['name']) ?></strong><br><span class="text-muted"><?= htmlspecialchars($class['subject'] ?: 'General') ?></span></td>
                        <td><?= htmlspecialchars($class['docent_name']) ?></td>
                        <td><span class="badge badge-amber">Pendiente</span></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-account">
      <div class="account-layout">
        <div class="card">
          <div class="card-header"><div class="card-title"><i data-lucide="id-card"></i> Mi cuenta</div></div>
          <div class="card-body">
            <div class="account-summary">
              <div class="account-avatar"><?= $initial ?></div>
              <div>
                <div class="account-name"><?= $name ?></div>
                <div class="account-email"><?= $account_email ?></div>
              </div>
              <div class="account-meta">
                <div class="account-meta-row"><span>Rol</span><strong>Estudiante</strong></div>
                <div class="account-meta-row"><span>Registrado</span><strong><?= $account_created ?></strong></div>
              </div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><div class="card-title"><i data-lucide="settings-2"></i> Configuracion</div></div>
          <div class="card-body">
            <form id="form-account-settings" autocomplete="off">
              <div class="grid-2">
                <div class="form-group">
                  <label class="form-label">Nombre completo</label>
                  <input type="text" name="name" class="form-control" value="<?= $name ?>" required>
                </div>
                <div class="form-group">
                  <label class="form-label">Correo electronico</label>
                  <input type="email" name="email" class="form-control" value="<?= $account_email ?>" required>
                </div>
              </div>
              <div class="grid-3">
                <div class="form-group">
                  <label class="form-label">Contrasena actual</label>
                  <input type="password" name="current_password" class="form-control" placeholder="Solo si cambias clave" autocomplete="current-password">
                </div>
                <div class="form-group">
                  <label class="form-label">Nueva contrasena</label>
                  <input type="password" name="new_password" class="form-control" placeholder="Minimo 6 caracteres" autocomplete="new-password">
                </div>
                <div class="form-group">
                  <label class="form-label">Confirmar contrasena</label>
                  <input type="password" name="confirm_password" class="form-control" placeholder="Repite la nueva clave" autocomplete="new-password">
                </div>
              </div>
              <div class="settings-actions">
                <button type="button" class="btn btn-secondary" onclick="activateSection('sec-overview')">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Guardar cambios</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-class-detail">
      <button class="btn btn-secondary btn-sm mb-4" onclick="activateSection('sec-classes')"><i data-lucide="arrow-left"></i> Volver a clases</button>
      <div class="card mb-6">
        <div class="card-body detail-header">
          <div>
            <div class="text-muted" id="detail-class-docent">Docente</div>
            <h2 id="detail-class-name" style="margin:4px 0">...</h2>
            <p id="detail-class-subject" class="text-muted">...</p>
          </div>
          <div style="text-align:right">
            <div class="text-muted" style="margin-bottom:4px">Codigo</div>
            <span class="invite-code" id="detail-class-code">...</span>
          </div>
        </div>
      </div>
      <div class="tabs" id="class-tabs">
        <button class="tab-btn active" data-tab="tab-materials"><i data-lucide="folder-open"></i> Materiales</button>
        <button class="tab-btn" data-tab="tab-activities"><i data-lucide="clipboard-check"></i> Actividades</button>
      </div>
      <div id="class-tabs-container">
        <div class="tab-content active" id="tab-materials"><div id="class-materials">Cargando...</div></div>
        <div class="tab-content" id="tab-activities"><div id="class-activities">Cargando...</div></div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-evaluation-runner">
      <button class="btn btn-secondary btn-sm mb-4" onclick="currentClassId ? openClass(currentClassId) : activateSection('sec-activities')"><i data-lucide="arrow-left"></i> Volver</button>
      <div class="evaluation-shell" id="evaluation-runner"></div>
    </section>
  </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
let currentClassId = null;
let currentEvaluationId = null;

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, char => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;' }[char]));
}

function gradeText(value) {
  if(value === null || value === undefined || value === '' || Number.isNaN(Number(value))) return 'Pendiente';
  return Number(value).toFixed(1).replace('.', ',');
}

function questionTypeLabel(type) {
  return {
    multiple: 'Opcion multiple',
    truefalse: 'Opcion multiple',
    written: 'Respuesta escrita',
    file: 'Entrega de archivo'
  }[type] || 'Pregunta';
}

function questionTypeIcon(type) {
  return {
    multiple: 'list-checks',
    truefalse: 'list-checks',
    written: 'align-left',
    file: 'paperclip'
  }[type] || 'circle-help';
}

function activateSection(sectionId) {
  document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
  document.querySelectorAll('.dashboard-section').forEach(section => section.classList.remove('active'));
  document.getElementById(sectionId)?.classList.add('active');

  const nav = document.querySelector(`[data-section="${sectionId}"]`);
  if(nav) {
    nav.classList.add('active');
    document.getElementById('page-title').textContent = nav.querySelector('.nav-label')?.textContent || 'Panel';
  } else if(sectionId === 'sec-class-detail') {
    document.getElementById('page-title').textContent = 'Detalle de clase';
  } else if(sectionId === 'sec-evaluation-runner') {
    document.getElementById('page-title').textContent = 'Responder actividad';
  }
}

function initLocalTabs() {
  document.querySelectorAll('#class-tabs .tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#class-tabs .tab-btn').forEach(tab => tab.classList.remove('active'));
      document.querySelectorAll('#class-tabs-container .tab-content').forEach(content => content.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById(btn.dataset.tab)?.classList.add('active');
    });
  });
}

async function joinClass(form) {
  const code = form.querySelector('[name="invite_code"]').value.trim().toUpperCase();
  if(!code) return;
  const res = await apiCall('api/student/join_class.php', { invite_code: code });
  if(res.success) {
    showToast(res.message || 'Solicitud enviada', 'success');
    setTimeout(() => location.reload(), 900);
  } else {
    showToast(res.message || 'No se pudo enviar la solicitud', 'error');
  }
}

document.getElementById('form-join-inline').addEventListener('submit', e => { e.preventDefault(); joinClass(e.currentTarget); });
document.getElementById('form-join-card').addEventListener('submit', e => { e.preventDefault(); joinClass(e.currentTarget); });

document.getElementById('form-account-settings')?.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await apiCall('api/account/update_profile.php', serializeForm('form-account-settings'));
  if(res.success) {
    showToast(res.message || 'Cuenta actualizada', 'success');
    setTimeout(() => location.reload(), 700);
  } else {
    showToast(res.message || 'No se pudo actualizar la cuenta', 'error');
  }
});

async function openClass(id) {
  currentClassId = id;
  const res = await apiCall('api/student/get_class_details.php', { id });
  if(!res.success) return showToast(res.message || 'No se pudo cargar la clase', 'error');

  document.getElementById('detail-class-name').textContent = res.class.name;
  document.getElementById('detail-class-subject').textContent = res.class.subject || 'General';
  document.getElementById('detail-class-code').textContent = res.class.invite_code;
  document.getElementById('detail-class-docent').textContent = `Docente: ${res.class.docent_name}`;
  renderMaterials(res.materials, 'class-materials');
  renderActivities(res.evaluations, 'class-activities');
  activateSection('sec-class-detail');
  lucide.createIcons();
}

function renderResource(material) {
  const url = escapeHtml(material.view_url || '');
  const title = escapeHtml(material.title || 'Material');
  const type = material.embed_type || material.file_type || 'document';

  if(!url) {
    return '<div class="resource-preview"><div class="file-fallback"><i data-lucide="file"></i><div>Material sin archivo o enlace.</div></div></div>';
  }
  if(type === 'youtube') {
    return `<div class="resource-preview"><iframe src="${escapeHtml(material.embed_url)}" title="${title}" allowfullscreen></iframe></div>`;
  }
  if(type === 'pdf') {
    return `<div class="resource-preview"><iframe src="${url}" title="${title}"></iframe></div>`;
  }
  if(type === 'image') {
    return `<div class="resource-preview"><img src="${url}" alt="${title}"></div>`;
  }
  if(type === 'video') {
    return `<div class="resource-preview"><video src="${url}" controls></video></div>`;
  }
  return `<div class="resource-preview"><div class="file-fallback"><i data-lucide="file-down"></i><div>Recurso disponible para abrir.</div></div></div>`;
}

function renderMaterialActions(material) {
  const url = escapeHtml(material.view_url || '');
  const type = material.embed_type || material.file_type || 'document';

  if(!url) return '';

  if(type === 'pdf') {
    return `
      <div class="resource-actions">
        <a class="btn btn-primary btn-sm" href="${url}" target="_blank" rel="noopener"><i data-lucide="eye"></i> Ver en linea</a>
        <a class="btn btn-outline btn-sm" href="${url}" download><i data-lucide="download"></i> Descargar</a>
      </div>`;
  }

  return `
    <div class="resource-actions">
      <a class="btn btn-outline btn-sm" href="${url}" target="_blank" rel="noopener"><i data-lucide="external-link"></i> Abrir recurso</a>
    </div>`;
}

function renderMaterials(materials, targetId) {
  const target = document.getElementById(targetId);
  if(!materials || !materials.length) {
    target.innerHTML = '<div class="empty-state"><div class="empty-icon"><i data-lucide="folder-open"></i></div><h3>Sin materiales</h3><p>Tu docente aun no ha publicado recursos en esta clase.</p></div>';
    lucide.createIcons();
    return;
  }

  const grouped = materials.reduce((acc, material) => {
    const module = material.module_name || 'General';
    acc[module] = acc[module] || [];
    acc[module].push(material);
    return acc;
  }, {});

  target.innerHTML = Object.entries(grouped).map(([module, items]) => `
    <details class="module-accordion">
      <summary class="module-summary">
        <span class="module-title-wrap">
          <span class="module-icon"><i data-lucide="layers-3"></i></span>
          <span class="module-title-text">${escapeHtml(module)}</span>
        </span>
        <span class="module-summary-meta">
          ${items.length} material${items.length === 1 ? '' : 'es'}
          <i class="module-chevron" data-lucide="chevron-down"></i>
        </span>
      </summary>
      <div class="module-content">
      <div class="resource-grid">
        ${items.map(material => `
          <article class="resource-card">
            <div class="resource-card-body">
              <div class="resource-title">${escapeHtml(material.title)}</div>
              <div class="resource-meta">${escapeHtml(material.description || 'Sin descripcion')}</div>
            </div>
            ${renderResource(material)}
            ${renderMaterialActions(material)}
          </article>
        `).join('')}
      </div>
      </div>
    </details>
  `).join('');
  lucide.createIcons();
}

function renderActivities(evaluations, targetId) {
  const target = document.getElementById(targetId);
  if(!evaluations || !evaluations.length) {
    target.innerHTML = '<div class="empty-state"><div class="empty-icon"><i data-lucide="clipboard-list"></i></div><h3>Sin actividades</h3><p>Cuando el docente publique una actividad, podras responderla aqui.</p></div>';
    lucide.createIcons();
    return;
  }

  target.innerHTML = `<div class="activity-grid">${evaluations.map(activity => {
    const finished = activity.session && activity.session.status === 'finished';
    const pendingGrade = finished && activity.session && activity.session.grading_status === 'pending_manual';
    const status = finished ? (pendingGrade ? 'En revision' : `Nota ${gradeText(activity.session.score)}`) : (activity.status === 'active' ? 'Disponible' : 'Cerrada');
    const badge = finished ? (pendingGrade ? 'badge-amber' : 'badge-green') : (activity.status === 'active' ? 'badge-blue' : 'badge-gray');
    const action = finished
      ? `<button class="btn btn-secondary btn-sm" onclick="startEvaluation(${Number(activity.id)})">Ver resultado</button>`
      : (activity.status === 'active' ? `<button class="btn btn-primary btn-sm" onclick="startEvaluation(${Number(activity.id)})"><i data-lucide="play"></i> Responder</button>` : '');
    return `
      <article class="activity-card">
        <div class="activity-card-body">
          <div class="activity-title">${escapeHtml(activity.title)}</div>
          <div class="activity-meta">${Number(activity.question_count)} preguntas - ${Number(activity.total_points)} puntos${Number(activity.manual_question_count || 0) ? ' - revision manual' : ''}</div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:14px">
            <span class="badge ${badge}">${status}</span>
            ${action}
          </div>
        </div>
      </article>`;
  }).join('')}</div>`;
  lucide.createIcons();
}

function renderStudentAnswerSummary(answer) {
  const type = answer.question_type || 'multiple';
  if(type === 'multiple' || type === 'truefalse') {
    const correct = Number(answer.is_correct) === 1;
    return `
      <div class="question-box">
        <div style="display:flex;justify-content:space-between;gap:10px">
          <strong>${escapeHtml(answer.question_text)}</strong>
          <span class="badge ${correct ? 'badge-green' : 'badge-red'}">${Number(answer.points_awarded || 0)}/${Number(answer.points)} pts</span>
        </div>
        <div class="answer-text-box">Tu respuesta: ${escapeHtml(answer.selected_option || 'Sin respuesta')}</div>
      </div>`;
  }

  return `
    <div class="question-box">
      <div style="display:flex;justify-content:space-between;gap:10px">
        <strong>${escapeHtml(answer.question_text)}</strong>
        <span class="badge ${answer.points_awarded === null ? 'badge-amber' : 'badge-green'}">${answer.points_awarded === null ? 'Pendiente' : `${Number(answer.points_awarded)}/${Number(answer.points)} pts`}</span>
      </div>
      ${type === 'file'
        ? `<div style="margin-top:12px"><a class="btn btn-outline btn-sm" href="${escapeHtml(answer.file_url || '#')}" target="_blank" rel="noopener"><i data-lucide="download"></i> ${escapeHtml(answer.file_name || 'Ver archivo')}</a></div>`
        : `<div class="answer-text-box">${escapeHtml(answer.answer_text || 'Sin respuesta escrita')}</div>`}
      ${answer.feedback ? `<div class="text-muted" style="margin-top:8px">Retroalimentacion: ${escapeHtml(answer.feedback)}</div>` : ''}
    </div>`;
}

function renderQuestionInput(question, index) {
  const type = question.question_type || 'multiple';
  const points = Number(question.points || 0);
  const header = `
    <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:8px">
      <div>
        <strong>Pregunta ${index + 1}</strong>
        <span class="badge badge-blue" style="margin-left:8px"><i data-lucide="${questionTypeIcon(type)}"></i> ${questionTypeLabel(type)}</span>
      </div>
      <span class="badge badge-blue">${points} pts</span>
    </div>
    <div>${escapeHtml(question.question_text)}</div>`;

  if(type === 'written') {
    return `
      <div class="question-box" data-question-id="${Number(question.id)}" data-question-type="${type}">
        ${header}
        <div class="form-group" style="margin-top:14px">
          <label class="form-label">Respuesta escrita</label>
          <textarea class="form-control eval-written-answer" name="text_${Number(question.id)}" placeholder="Escribe tu respuesta" required></textarea>
        </div>
      </div>`;
  }

  if(type === 'file') {
    return `
      <div class="question-box" data-question-id="${Number(question.id)}" data-question-type="${type}">
        ${header}
        <div class="form-group" style="margin-top:14px">
          <label class="form-label">Archivo de entrega</label>
          <input type="file" class="form-control eval-file-answer" name="file_${Number(question.id)}" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.jpg,.jpeg,.png,.webp,.zip,.rar" required>
        </div>
      </div>`;
  }

  return `
    <div class="question-box" data-question-id="${Number(question.id)}" data-question-type="${type}">
      ${header}
      <div class="question-options">
        ${question.options.map(option => `
          <label class="answer-option">
            <input type="radio" name="q_${Number(question.id)}" value="${Number(option.id)}" required>
            <span>${escapeHtml(option.option_text)}</span>
          </label>
        `).join('')}
      </div>
    </div>`;
}

async function startEvaluation(id) {
  currentEvaluationId = id;
  const res = await apiCall('api/student/get_evaluation.php', { id });
  if(!res.success) return showToast(res.message || 'No se pudo cargar la actividad', 'error');

  const runner = document.getElementById('evaluation-runner');
  if(res.already_finished) {
    const pendingGrade = res.session.grading_status === 'pending_manual';
    runner.innerHTML = `
      <div class="card">
        <div class="card-body" style="text-align:center;padding:42px">
          <div class="empty-icon" style="margin:0 auto 14px"><i data-lucide="badge-check"></i></div>
          <h2>${escapeHtml(res.evaluation.title)}</h2>
          <p class="text-muted" style="margin:8px 0 18px">${pendingGrade ? 'Tu entrega esta en revision del docente.' : 'Ya respondiste esta actividad.'}</p>
          <div class="stats-grid" style="max-width:520px;margin:0 auto 22px">
            <div class="stat-card"><div class="stat-info"><div class="stat-value">${pendingGrade ? 'Pendiente' : gradeText(res.session.score)}</div><div class="stat-label">Nota colombiana</div></div></div>
            <div class="stat-card"><div class="stat-info"><div class="stat-value">${Number(res.session.earned_points || 0)}/${Number(res.session.total_points || 0)}</div><div class="stat-label">Puntos</div></div></div>
          </div>
          <div style="text-align:left;margin:0 auto 22px;max-width:820px">
            ${(res.answers || []).map(renderStudentAnswerSummary).join('')}
          </div>
          <button class="btn btn-primary" onclick="currentClassId ? openClass(currentClassId) : activateSection('sec-activities')">Volver</button>
        </div>
      </div>`;
    activateSection('sec-evaluation-runner');
    lucide.createIcons();
    return;
  }

  runner.innerHTML = `
    <form id="form-submit-eval">
      <div class="card mb-6">
        <div class="card-body">
          <div class="text-muted">${escapeHtml(res.evaluation.class_name)} - ${Number(res.evaluation.time_limit)}s sugeridos por pregunta</div>
          <h2 style="margin:6px 0">${escapeHtml(res.evaluation.title)}</h2>
          <p class="text-muted">${escapeHtml(res.evaluation.description || 'Responde todas las preguntas y envia tus respuestas.')}</p>
        </div>
      </div>
      ${res.questions.map(renderQuestionInput).join('')}
      <div style="display:flex;justify-content:flex-end;gap:10px">
        <button type="button" class="btn btn-secondary" onclick="currentClassId ? openClass(currentClassId) : activateSection('sec-activities')">Cancelar</button>
        <button type="submit" class="btn btn-primary"><i data-lucide="send"></i> Enviar respuestas</button>
      </div>
    </form>`;

  document.getElementById('form-submit-eval').addEventListener('submit', submitEvaluation);
  activateSection('sec-evaluation-runner');
  lucide.createIcons();
}

async function submitEvaluation(event) {
  event.preventDefault();
  const form = event.currentTarget;
  const formData = new FormData();
  formData.append('evaluation_id', currentEvaluationId);

  form.querySelectorAll('.question-box[data-question-id]').forEach(card => {
    const questionId = card.dataset.questionId;
    const type = card.dataset.questionType;

    if(type === 'written') {
      formData.append(`text_answers[${questionId}]`, card.querySelector('.eval-written-answer')?.value || '');
      return;
    }

    if(type === 'file') {
      const file = card.querySelector('.eval-file-answer')?.files?.[0];
      if(file) formData.append(`file_${questionId}`, file);
      return;
    }

    const checked = card.querySelector('input[type="radio"]:checked');
    if(checked) formData.append(`answers[${questionId}]`, checked.value);
  });

  const response = await fetch('api/student/submit_evaluation.php', {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body: formData
  });
  const res = await response.json();

  if(!res.success) return showToast(res.message || 'No se pudo guardar la actividad', 'error');
  showToast('Actividad enviada correctamente', 'success');
  const pendingGrade = res.grading_status === 'pending_manual';
  document.getElementById('evaluation-runner').innerHTML = `
    <div class="card">
      <div class="card-body" style="text-align:center;padding:42px">
        <div class="empty-icon" style="margin:0 auto 14px"><i data-lucide="badge-check"></i></div>
        <h2>Resultado guardado</h2>
        <p class="text-muted" style="margin:8px 0 18px">${pendingGrade ? 'Tu entrega quedo pendiente de revision manual.' : `Obtuviste ${Number(res.earned_points)} de ${Number(res.total_points)} puntos.`}</p>
        <div class="stat-card" style="max-width:260px;margin:0 auto 22px"><div class="stat-info"><div class="stat-value">${pendingGrade ? 'Pendiente' : gradeText(res.score)}</div><div class="stat-label">Nota colombiana</div></div></div>
        <button class="btn btn-primary" onclick="currentClassId ? openClass(currentClassId) : location.reload()">Volver a la clase</button>
      </div>
    </div>`;
  lucide.createIcons();
}

initLocalTabs();
</script>
</body>
</html>
