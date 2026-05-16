<?php
require_once '../auth.php';
requireRole('docent');
require_once '../config.php';
require_once __DIR__ . '/api/helpers.php';

ensureLearningSchema($conn);
$docent_id = currentUserId($conn);

$stmt = $conn->prepare("SELECT name, email, role, created_at FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $docent_id);
$stmt->execute();
$account_user = $stmt->get_result()->fetch_assoc() ?: [];

$name = htmlspecialchars($account_user['name'] ?? $_SESSION['name'], ENT_QUOTES, 'UTF-8');
$account_email = htmlspecialchars($account_user['email'] ?? $_SESSION['email'], ENT_QUOTES, 'UTF-8');
$account_created = !empty($account_user['created_at']) ? date('d/m/Y', strtotime($account_user['created_at'])) : 'Sin fecha';
$initial = strtoupper(substr($name, 0, 1));

$total_classes = $conn->query("SELECT COUNT(*) c FROM classes WHERE docent_id = $docent_id")->fetch_assoc()['c'];
$total_students = $conn->query("SELECT COUNT(DISTINCT student_id) c FROM class_members cm JOIN classes c ON cm.class_id = c.id WHERE c.docent_id = $docent_id AND cm.status = 'accepted'")->fetch_assoc()['c'];
$total_evaluations = $conn->query("SELECT COUNT(*) c FROM evaluations WHERE docent_id = $docent_id")->fetch_assoc()['c'];
$my_classes = $conn->query("SELECT *, (SELECT COUNT(*) FROM class_members WHERE class_id = classes.id AND status='accepted') as student_count FROM classes WHERE docent_id = $docent_id ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);
$my_evaluations = $conn->query("
  SELECT e.*, c.name AS class_name,
    (SELECT COUNT(*) FROM questions q WHERE q.evaluation_id = e.id) AS question_count,
    (SELECT COALESCE(SUM(q.points),0) FROM questions q WHERE q.evaluation_id = e.id) AS total_points,
    (SELECT COUNT(*) FROM questions q WHERE q.evaluation_id = e.id AND q.question_type IN ('written','file')) AS manual_question_count,
    (SELECT COUNT(*) FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.status = 'finished') AS completed_count,
    (SELECT COUNT(*) FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.status = 'finished' AND es.grading_status = 'pending_manual') AS pending_grade_count
  FROM evaluations e
  JOIN classes c ON c.id = e.class_id
  WHERE e.docent_id = $docent_id
  ORDER BY FIELD(e.status, 'active', 'draft', 'finished'), e.created_at DESC
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Panel Docente - EduAmbiental</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="stylesheet" href="../assets/css/dashboard.css">
  <style>
    .dashboard-section { display: none; }
    .dashboard-section.active { display: block; }
    .docent-action-card {
      display: grid;
      grid-template-columns: 42px 1fr auto;
      gap: 14px;
      align-items: center;
      padding: 16px;
      background: var(--primary-xlight);
      border: 1px solid var(--primary-light);
      border-radius: var(--radius);
      margin-bottom: 24px;
    }
    .docent-action-icon,
    .class-card-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .docent-action-icon {
      width: 42px;
      height: 42px;
      border-radius: 12px;
      background: var(--primary);
      color: white;
    }
    .docent-action-title { font-size: 14px; font-weight: 700; color: var(--gray-800); margin-bottom: 3px; }
    .docent-action-text { font-size: 12px; color: var(--gray-500); line-height: 1.4; }
    .class-card-cover { justify-content: space-between; padding: 0 18px; }
    .class-card-initials { font-size: 34px; font-weight: 800; letter-spacing: .5px; }
    .class-card-badge {
      width: 38px;
      height: 38px;
      border-radius: 12px;
      background: rgba(255,255,255,.82);
      box-shadow: 0 8px 20px rgba(15,23,42,.08);
    }
    .section-kicker {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      color: var(--primary);
      font-size: 12px;
      font-weight: 700;
      margin-bottom: 8px;
    }
    .empty-state .empty-icon {
      width: 58px;
      height: 58px;
      margin: 0 auto 14px;
      border-radius: 16px;
      background: var(--primary-xlight);
      color: var(--primary);
      display: flex;
      align-items: center;
      justify-content: center;
      opacity: 1;
    }
    .empty-state .empty-icon svg,
    .docent-action-icon svg,
    .class-card-badge svg,
    .tab-btn svg,
    .modal-title svg {
      width: 18px;
      height: 18px;
    }
    .tab-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .material-link {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      margin-top: 6px;
      font-size: 12px;
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
    }
    .resource-grid,
    .eval-grid {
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
      font-weight: 800;
      color: var(--gray-800);
    }
    .module-icon {
      width: 34px;
      height: 34px;
      border-radius: 10px;
      background: var(--primary-xlight);
      color: var(--primary);
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .resource-card,
    .eval-card {
      background: var(--white);
      border: 1px solid var(--gray-100);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      overflow: hidden;
    }
    .resource-card-body,
    .eval-card-body { padding: 16px; }
    .resource-title,
    .eval-title { font-size: 15px; font-weight: 800; color: var(--gray-800); margin-bottom: 6px; }
    .resource-meta,
    .eval-meta { font-size: 12px; color: var(--gray-400); line-height: 1.4; }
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
    .file-fallback svg {
      width: 34px;
      height: 34px;
      margin-bottom: 10px;
      color: var(--primary);
    }
    .question-builder {
      border: 1px solid var(--gray-200);
      border-radius: var(--radius);
      padding: 14px;
      margin-bottom: 14px;
      background: var(--gray-50);
    }
    .option-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
      margin-top: 10px;
    }
    .option-row {
      display: grid;
      grid-template-columns: 20px 1fr;
      gap: 8px;
      align-items: center;
    }
    .modal.modal-wide { max-width: 820px; }
    .student-name-cell {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 600;
    }
    .student-avatar-sm {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background: linear-gradient(135deg,var(--primary),var(--accent));
      color: white;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 12px;
      font-weight: 800;
      flex-shrink: 0;
    }
    @media (max-width: 640px) {
      .docent-action-card { grid-template-columns: 42px 1fr; }
      .docent-action-card .btn { grid-column: 1 / -1; justify-content: center; }
      .option-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo">
    <div class="logo-icon"><i data-lucide="leaf"></i></div>
    <div>
      <div class="logo-text">EduAmbiental</div>
      <div class="logo-sub">Panel Docente</div>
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
    <button class="nav-item" data-section="sec-evaluations">
      <span class="nav-icon"><i data-lucide="clipboard-check"></i></span>
      <span class="nav-label">Actividades</span>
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
        <div class="user-role">Docente</div>
      </div>
      <a href="../logout.php" class="logout-btn" title="Cerrar sesion"><i data-lucide="log-out"></i></a>
    </div>
  </div>
</aside>

<div class="main-content">
  <header class="topbar">
    <div>
      <div class="topbar-title" id="page-title">Resumen</div>
      <div class="topbar-subtitle">Bienvenido de nuevo, <?= explode(' ', $name)[0] ?></div>
    </div>
    <div class="topbar-actions">
      <button class="btn btn-secondary btn-sm" onclick="activateSection('sec-account')"><i data-lucide="settings"></i> Cuenta</button>
      <button class="btn btn-primary btn-sm" onclick="openModal('modal-create-class')"><i data-lucide="plus"></i> Nueva Clase</button>
    </div>
  </header>

  <div class="page-content">
    <section class="dashboard-section active" id="sec-overview">
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="book-open"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_classes ?></div>
            <div class="stat-label">Clases Creadas</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="graduation-cap"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_students ?></div>
            <div class="stat-label">Estudiantes Totales</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><i data-lucide="clipboard-check"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_evaluations ?></div>
            <div class="stat-label">Actividades Creadas</div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <div class="card-title"><i data-lucide="library-big"></i> Mis Clases Recientes</div>
          <button class="btn btn-outline btn-sm" onclick="activateSection('sec-classes')">Ver todas</button>
        </div>
        <div class="card-body">
          <?php if(empty($my_classes)): ?>
            <div class="empty-state">
              <div class="empty-icon"><i data-lucide="book-plus"></i></div>
              <h3>Aun no tienes clases</h3>
              <p>Crea tu primera clase para empezar a invitar estudiantes.</p>
              <br>
              <button class="btn btn-primary" onclick="openModal('modal-create-class')"><i data-lucide="plus"></i> Crear Clase</button>
            </div>
          <?php else: ?>
            <div class="docent-action-card">
              <div class="docent-action-icon"><i data-lucide="sparkles"></i></div>
              <div>
                <div class="docent-action-title">Gestiona tus espacios de aprendizaje</div>
                <div class="docent-action-text">Entra a una clase para subir materiales, revisar estudiantes y preparar evaluaciones.</div>
              </div>
              <button class="btn btn-primary btn-sm" onclick="event.stopPropagation(); openModal('modal-create-class');"><i data-lucide="plus"></i> Nueva</button>
            </div>
            <div class="class-grid">
              <?php foreach(array_slice($my_classes, 0, 4) as $c): ?>
              <div class="class-card" onclick="openClass(<?= $c['id'] ?>)">
                <div class="class-card-cover" style="background:<?= $c['cover_color'] ?>20;color:<?= $c['cover_color'] ?>">
                  <span class="class-card-initials"><?= strtoupper(substr($c['name'], 0, 2)) ?></span>
                  <span class="class-card-badge"><i data-lucide="book-marked"></i></span>
                </div>
                <div class="class-card-body">
                  <div class="class-card-name"><?= htmlspecialchars($c['name']) ?></div>
                  <div class="class-card-meta"><?= htmlspecialchars($c['subject'] ?? 'General') ?> - <?= $c['student_count'] ?> estudiantes</div>
                  <div class="class-card-code">
                    <span style="font-size:12px;color:var(--gray-400)">Codigo de acceso</span>
                    <span class="invite-code"><?= $c['invite_code'] ?></span>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-classes">
      <div class="card">
        <div class="card-header">
          <div class="card-title"><i data-lucide="book-open-check"></i> Todas mis clases</div>
          <button class="btn btn-primary btn-sm" onclick="openModal('modal-create-class')"><i data-lucide="plus"></i> Nueva</button>
        </div>
        <div class="card-body">
          <?php if(empty($my_classes)): ?>
            <div class="empty-state">
              <div class="empty-icon"><i data-lucide="book-plus"></i></div>
              <h3>No hay clases creadas</h3>
              <p>Crea una clase para compartir materiales y aceptar estudiantes.</p>
            </div>
          <?php else: ?>
            <div class="class-grid">
              <?php foreach($my_classes as $c): ?>
              <div class="class-card" onclick="openClass(<?= $c['id'] ?>)">
                <div class="class-card-cover" style="background:<?= $c['cover_color'] ?>20;color:<?= $c['cover_color'] ?>">
                  <span class="class-card-initials"><?= strtoupper(substr($c['name'], 0, 2)) ?></span>
                  <span class="class-card-badge"><i data-lucide="book-marked"></i></span>
                </div>
                <div class="class-card-body">
                  <div class="class-card-name"><?= htmlspecialchars($c['name']) ?></div>
                  <div class="class-card-meta"><?= htmlspecialchars($c['subject'] ?? 'General') ?> - <?= $c['student_count'] ?> estudiantes</div>
                  <div class="class-card-code">
                    <span style="font-size:12px;color:var(--gray-400)">Codigo</span>
                    <span class="invite-code"><?= $c['invite_code'] ?></span>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-class-detail">
      <button class="btn btn-secondary btn-sm mb-4" onclick="activateSection('sec-classes')"><i data-lucide="arrow-left"></i> Volver a clases</button>

      <div class="card mb-6">
        <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap">
          <div>
            <div class="section-kicker"><i data-lucide="school"></i> Detalle de clase</div>
            <h2 id="detail-class-name" style="margin-bottom:4px">...</h2>
            <p id="detail-class-subject" style="color:var(--gray-500);font-size:14px">...</p>
          </div>
          <div style="text-align:right">
            <div style="font-size:12px;color:var(--gray-400);margin-bottom:4px">Codigo de invitacion</div>
            <div class="invite-code" id="detail-class-code" style="font-size:18px;display:inline-block;cursor:pointer" onclick="copyText(this.innerText)">...</div>
          </div>
        </div>
      </div>

      <div class="tabs" id="class-tabs">
        <button class="tab-btn active" data-tab="tab-materials"><i data-lucide="folder-open"></i> Materiales</button>
        <button class="tab-btn" data-tab="tab-students"><i data-lucide="users"></i> Estudiantes</button>
        <button class="tab-btn" data-tab="tab-evals"><i data-lucide="clipboard-check"></i> Evaluaciones</button>
      </div>

      <div id="class-tabs-container">
        <div class="tab-content active" id="tab-materials">
          <div style="display:flex;justify-content:space-between;margin-bottom:16px;gap:12px;flex-wrap:wrap">
            <h3 style="font-size:16px">Material Educativo</h3>
            <button class="btn btn-primary btn-sm" onclick="openModal('modal-upload-material')"><i data-lucide="upload"></i> Subir Material</button>
          </div>
          <div class="card"><div class="card-body" id="materials-list">Cargando...</div></div>
        </div>

        <div class="tab-content" id="tab-students">
          <h3 style="font-size:16px;margin-bottom:16px">Solicitudes y Miembros</h3>
          <div class="card"><div class="card-body" id="students-list">Cargando...</div></div>
        </div>

        <div class="tab-content" id="tab-evals">
          <div style="display:flex;justify-content:space-between;margin-bottom:16px;gap:12px;flex-wrap:wrap">
            <h3 style="font-size:16px">Actividades</h3>
            <button class="btn btn-primary btn-sm" onclick="openModal('modal-create-eval')"><i data-lucide="plus"></i> Crear Evaluacion</button>
          </div>
          <div class="card"><div class="card-body" id="evals-list">Cargando...</div></div>
        </div>
      </div>
    </section>

    <section class="dashboard-section" id="sec-evaluations">
      <div class="card">
        <div class="card-header"><div class="card-title"><i data-lucide="clipboard-check"></i> Actividades Globales</div></div>
        <div class="card-body">
          <?php if(empty($my_evaluations)): ?>
            <div class="empty-state">
              <div class="empty-icon"><i data-lucide="clipboard-list"></i></div>
              <h3>Sin actividades creadas</h3>
              <p>Abre una clase y crea una actividad para que tus estudiantes puedan responder.</p>
            </div>
          <?php else: ?>
            <div class="eval-grid">
              <?php foreach($my_evaluations as $eval): ?>
                <article class="eval-card">
                  <div class="eval-card-body">
                    <div class="eval-title"><?= htmlspecialchars($eval['title']) ?></div>
                    <div class="eval-meta"><?= htmlspecialchars($eval['class_name']) ?> - <?= intval($eval['question_count']) ?> preguntas - <?= intval($eval['completed_count']) ?> entregas<?= intval($eval['pending_grade_count'] ?? 0) ? ' - ' . intval($eval['pending_grade_count']) . ' por calificar' : '' ?></div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:14px">
                      <span class="badge <?= $eval['status'] === 'active' ? 'badge-blue' : ($eval['status'] === 'finished' ? 'badge-gray' : 'badge-amber') ?>"><?= htmlspecialchars($eval['status']) ?></span>
                      <button class="btn btn-outline btn-sm" onclick="openClass(<?= intval($eval['class_id']) ?>)">Gestionar</button>
                    </div>
                    <div class="eval-card-actions">
                      <button class="btn btn-outline btn-sm icon-only" onclick="openEvaluationDetail(<?= intval($eval['id']) ?>, 'questions')" title="Ver evaluacion" aria-label="Ver evaluacion"><i data-lucide="eye"></i></button>
                      <button class="btn btn-outline btn-sm icon-only" onclick="openEvaluationDetail(<?= intval($eval['id']) ?>, 'responses')" title="Ver respuestas" aria-label="Ver respuestas"><i data-lucide="list-checks"></i></button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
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
                <div class="account-meta-row"><span>Rol</span><strong>Docente</strong></div>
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
  </div>
</div>

<div class="modal-overlay" id="modal-create-class">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title"><i data-lucide="book-plus"></i> Crear Nueva Clase</div>
      <button class="modal-close" onclick="closeModal('modal-create-class')" aria-label="Cerrar"><i data-lucide="x"></i></button>
    </div>
    <form id="form-create-class">
      <div class="form-group">
        <label class="form-label">Nombre de la clase</label>
        <input type="text" name="name" class="form-control" placeholder="Ej: Ciencias Naturales 8A" required>
      </div>
      <div class="form-group">
        <label class="form-label">Materia / Tema</label>
        <input type="text" name="subject" class="form-control" placeholder="Ej: Biologia">
      </div>
      <div class="form-group">
        <label class="form-label">Descripcion</label>
        <textarea name="description" class="form-control" placeholder="Breve descripcion..."></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Color distintivo</label>
        <input type="color" name="cover_color" class="form-control" value="#3B82F6" style="height:40px;padding:2px">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-create-class')">Cancelar</button>
        <button type="submit" class="btn btn-primary"><i data-lucide="check"></i> Crear Clase</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modal-upload-material">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title"><i data-lucide="paperclip"></i> Subir Material</div>
      <button class="modal-close" onclick="closeModal('modal-upload-material')" aria-label="Cerrar"><i data-lucide="x"></i></button>
    </div>
    <form id="form-upload-material" enctype="multipart/form-data">
      <input type="hidden" name="class_id" id="mat-class-id">
      <div class="form-group">
        <label class="form-label">Titulo</label>
        <input type="text" name="title" class="form-control" required>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Modulo / Unidad</label>
          <input type="text" name="module_name" class="form-control" placeholder="Ej: Modulo 1 - Reciclaje" value="General">
        </div>
        <div class="form-group">
          <label class="form-label">Tipo de recurso</label>
          <select name="resource_type" class="form-control">
            <option value="">Detectar automaticamente</option>
            <option value="pdf">PDF</option>
            <option value="video">Video</option>
            <option value="image">Imagen</option>
            <option value="link">Enlace</option>
            <option value="document">Documento</option>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Descripcion</label>
        <textarea name="description" class="form-control"></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Archivo local (PDF, imagen, video o documento)</label>
        <input type="file" name="material_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.mp4,.webm,.ogg,.mov,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt">
      </div>
      <div class="form-group">
        <label class="form-label">Enlace externo o video de YouTube (opcional)</label>
        <input type="url" name="external_url" class="form-control" placeholder="https://...">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-upload-material')">Cancelar</button>
        <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Guardar</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modal-create-eval">
  <div class="modal modal-wide">
    <div class="modal-header">
      <div class="modal-title"><i data-lucide="clipboard-plus"></i> Crear Actividad</div>
      <button class="modal-close" onclick="closeModal('modal-create-eval')" aria-label="Cerrar"><i data-lucide="x"></i></button>
    </div>
    <form id="form-create-eval">
      <input type="hidden" name="class_id" id="eval-class-id">
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Titulo de la actividad</label>
          <input type="text" name="title" class="form-control" placeholder="Ej: Quiz de residuos solidos" required>
        </div>
        <div class="form-group">
          <label class="form-label">Estado inicial</label>
          <select name="status" class="form-control">
            <option value="active">Publicar ahora</option>
            <option value="draft">Guardar borrador</option>
          </select>
        </div>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Tiempo sugerido por pregunta (segundos)</label>
          <input type="number" name="time_limit" class="form-control" min="10" max="600" value="30">
        </div>
        <div class="form-group">
          <label class="form-label">Descripcion</label>
          <input type="text" name="description" class="form-control" placeholder="Indicaciones breves para el estudiante">
        </div>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;margin:8px 0 12px">
        <div class="card-title"><i data-lucide="list-checks"></i> Preguntas</div>
        <button type="button" class="btn btn-outline btn-sm" onclick="addQuestionBuilder()"><i data-lucide="plus"></i> Agregar pregunta</button>
      </div>
      <div id="questions-builder"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-create-eval')">Cancelar</button>
        <button type="submit" class="btn btn-primary"><i data-lucide="send"></i> Guardar actividad</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modal-evaluation-detail">
  <div class="modal modal-xl">
    <div class="modal-header">
      <div class="modal-title"><i data-lucide="clipboard-list"></i> Seguimiento de actividad</div>
      <button class="modal-close" onclick="closeModal('modal-evaluation-detail')" aria-label="Cerrar"><i data-lucide="x"></i></button>
    </div>
    <div id="evaluation-detail-content">
      <div class="empty-state"><div class="empty-icon"><i data-lucide="loader"></i></div><h3>Cargando seguimiento</h3></div>
    </div>
  </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
let currentClassId = null;
let questionBuilderIndex = 0;
let currentEvaluationDetailId = null;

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

document.getElementById('form-create-class').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await apiCall('api/docent/create_class.php', serializeForm('form-create-class'));
  if(res.success) { showToast('Clase creada','success'); setTimeout(()=>location.reload(), 800); }
  else showToast(res.message, 'error');
});

function activateSection(sectionId) {
  document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
  document.querySelectorAll('.dashboard-section').forEach(section => section.classList.remove('active'));

  document.getElementById(sectionId)?.classList.add('active');
  const nav = document.querySelector(`[data-section="${sectionId}"]`);
  if(nav) {
    nav.classList.add('active');
    const label = nav.querySelector('.nav-label')?.textContent;
    if(label) document.getElementById('page-title').textContent = label;
  }

  if(sectionId === 'sec-class-detail') {
    document.getElementById('page-title').textContent = 'Detalle de clase';
  }
}

function activateClassTab(target) {
  document.querySelectorAll('#class-tabs .tab-btn').forEach(tab => tab.classList.remove('active'));
  document.querySelectorAll('#class-tabs-container .tab-content').forEach(content => content.classList.remove('active'));
  document.querySelector(`#class-tabs [data-tab="${target}"]`)?.classList.add('active');
  document.getElementById(target)?.classList.add('active');
}

document.querySelectorAll('#class-tabs .tab-btn').forEach(btn => {
  btn.addEventListener('click', () => activateClassTab(btn.dataset.tab));
});

function openClass(id) {
  currentClassId = id;
  document.getElementById('mat-class-id').value = id;
  document.getElementById('eval-class-id').value = id;
  activateSection('sec-class-detail');
  activateClassTab('tab-materials');
  loadClassData(id);
}

async function loadClassData(id) {
  const res = await apiCall('api/docent/get_class_details.php', { id });
  if(!res.success) return showToast('Error al cargar','error');

  document.getElementById('detail-class-name').textContent = res.class.name;
  document.getElementById('detail-class-subject').textContent = res.class.subject || 'General';
  document.getElementById('detail-class-code').textContent = res.class.invite_code;

  renderMaterials(res.materials);
  renderStudents(res.students);
  renderEvaluations(res.evaluations);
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

function renderMaterials(mats) {
  const el = document.getElementById('materials-list');
  if(!mats || !mats.length) {
    el.innerHTML = '<div class="empty-state"><div class="empty-icon"><i data-lucide="file-plus-2"></i></div><h3>Sin materiales</h3><p>Sube enlaces o recursos para esta clase.</p></div>';
    lucide.createIcons();
    return;
  }

  const grouped = mats.reduce((acc, material) => {
    const module = material.module_name || 'General';
    acc[module] = acc[module] || [];
    acc[module].push(material);
    return acc;
  }, {});

  el.innerHTML = Object.entries(grouped).map(([module, items]) => `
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

function renderStudents(st) {
  const el = document.getElementById('students-list');
  if(!st || !st.length) {
    el.innerHTML = '<div class="empty-state"><div class="empty-icon"><i data-lucide="user-round-plus"></i></div><h3>Sin estudiantes</h3><p>Comparte el codigo de invitacion para que se unan.</p></div>';
    lucide.createIcons();
    return;
  }

  let html = '<div class="table-wrap"><table><thead><tr><th>Estudiante</th><th>Estado</th><th>Accion</th></tr></thead><tbody>';
  st.forEach(s => {
    const isPending = s.status === 'pending';
    const initial = (s.name || '?').charAt(0).toUpperCase();
    html += `<tr>
      <td><div class="student-name-cell"><span class="student-avatar-sm">${escapeHtml(initial)}</span><span>${escapeHtml(s.name)}</span></div></td>
      <td><span class="badge ${isPending ? 'badge-amber' : 'badge-green'}">${isPending ? 'Pendiente' : 'Aceptado'}</span></td>
      <td>
        ${isPending ? `
          <button class="btn btn-sm btn-success icon-only" onclick="handleStudent(${s.id}, 'accepted')" title="Aceptar estudiante" aria-label="Aceptar estudiante"><i data-lucide="check"></i></button>
          <button class="btn btn-sm btn-danger icon-only" onclick="handleStudent(${s.id}, 'rejected')" title="Rechazar estudiante" aria-label="Rechazar estudiante"><i data-lucide="x"></i></button>
        ` : '<span class="text-muted">Sin acciones</span>'}
      </td>
    </tr>`;
  });
  html += '</tbody></table></div>';
  el.innerHTML = html;
  lucide.createIcons();
}

async function handleStudent(cm_id, status) {
  const res = await apiCall('api/docent/handle_student.php', { id: cm_id, status });
  if(res.success) { showToast('Actualizado','success'); loadClassData(currentClassId); }
}

function renderEvaluations(evaluations) {
  const el = document.getElementById('evals-list');
  if(!evaluations || !evaluations.length) {
    el.innerHTML = '<div class="empty-state"><div class="empty-icon"><i data-lucide="clipboard-list"></i></div><h3>Sin actividades</h3><p>Crea una actividad para que los estudiantes respondan desde su panel.</p></div>';
    lucide.createIcons();
    return;
  }

  el.innerHTML = `<div class="eval-grid">${evaluations.map(activity => {
    const statusClass = activity.status === 'active' ? 'badge-blue' : (activity.status === 'finished' ? 'badge-gray' : 'badge-amber');
    const statusLabel = activity.status === 'active' ? 'Publicada' : (activity.status === 'finished' ? 'Cerrada' : 'Borrador');
    const pendingCount = Number(activity.pending_grade_count || 0);
    const manualCount = Number(activity.manual_question_count || 0);
    const publishAction = activity.status === 'active'
      ? `<button class="btn btn-secondary btn-sm icon-only" onclick="changeEvaluationStatus(${Number(activity.id)}, 'finished')" title="Cerrar evaluacion" aria-label="Cerrar evaluacion"><i data-lucide="lock"></i></button>`
      : `<button class="btn btn-primary btn-sm icon-only" onclick="changeEvaluationStatus(${Number(activity.id)}, 'active')" title="Publicar evaluacion" aria-label="Publicar evaluacion"><i data-lucide="send"></i></button>`;
    return `
      <article class="eval-card">
        <div class="eval-card-body">
          <div class="eval-title">${escapeHtml(activity.title)}</div>
          <div class="eval-meta">${Number(activity.question_count)} preguntas - ${Number(activity.total_points)} puntos - ${Number(activity.completed_count)} entregas${manualCount ? ` - ${manualCount} manuales` : ''}</div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:14px">
            <span class="badge ${statusClass}">${statusLabel}</span>
            ${pendingCount ? `<span class="badge badge-amber">${pendingCount} por calificar</span>` : ''}
          </div>
          <div class="eval-card-actions">
            <button class="btn btn-outline btn-sm icon-only" onclick="openEvaluationDetail(${Number(activity.id)}, 'questions')" title="Ver evaluacion" aria-label="Ver evaluacion"><i data-lucide="eye"></i></button>
            <button class="btn btn-outline btn-sm icon-only" onclick="openEvaluationDetail(${Number(activity.id)}, 'responses')" title="Ver respuestas" aria-label="Ver respuestas"><i data-lucide="list-checks"></i></button>
            ${activity.status === 'finished' ? '' : publishAction}
          </div>
        </div>
      </article>`;
  }).join('')}</div>`;
  lucide.createIcons();
}

function renderQuestionReview(question, index) {
  const options = question.options || [];
  const correct = options.find(option => Number(option.is_correct) === 1);
  return `
    <article class="question-review-card">
      <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start">
        <div>
          <div class="badge badge-blue"><i data-lucide="${questionTypeIcon(question.question_type)}"></i> ${questionTypeLabel(question.question_type)}</div>
          <h4 style="margin:10px 0 4px">Pregunta ${index + 1}</h4>
          <div>${escapeHtml(question.question_text)}</div>
        </div>
        <span class="badge badge-gray">${Number(question.points)} pts</span>
      </div>
      ${options.length ? `
        <div class="answer-text-box">
          ${options.map(option => `${Number(option.is_correct) === 1 ? '<strong>Correcta:</strong> ' : ''}${escapeHtml(option.option_text)}`).join('<br>')}
        </div>` : ''}
      ${correct ? `<div class="text-muted" style="margin-top:8px">Respuesta correcta: ${escapeHtml(correct.option_text)}</div>` : ''}
    </article>`;
}

function renderAnswerReview(answer) {
  const type = answer.question_type || 'multiple';
  const maxPoints = Number(answer.points || 0);
  const awarded = answer.points_awarded === null || answer.points_awarded === undefined ? '' : Number(answer.points_awarded);

  if(type === 'multiple' || type === 'truefalse') {
    const correct = Number(answer.is_correct) === 1;
    return `
      <article class="answer-review-card">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
          <div>
            <strong>${escapeHtml(answer.question_text)}</strong>
            <div class="answer-text-box">
              Respuesta: ${escapeHtml(answer.selected_option || 'Sin respuesta')}<br>
              Correcta: ${escapeHtml(answer.correct_option || 'No definida')}
            </div>
          </div>
          <span class="badge ${correct ? 'badge-green' : 'badge-red'}">${Number(answer.points_awarded || 0)}/${maxPoints} pts</span>
        </div>
      </article>`;
  }

  const body = type === 'file'
    ? `<a class="btn btn-outline btn-sm" href="${escapeHtml(answer.file_url || '#')}" target="_blank" rel="noopener"><i data-lucide="download"></i> ${escapeHtml(answer.file_name || 'Ver archivo')}</a>`
    : `<div class="answer-text-box">${escapeHtml(answer.answer_text || 'Sin respuesta escrita')}</div>`;

  return `
    <article class="answer-review-card">
      <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
        <div>
          <span class="badge badge-amber"><i data-lucide="${questionTypeIcon(type)}"></i> Calificacion manual</span>
          <h4 style="margin:10px 0 4px">${escapeHtml(answer.question_text)}</h4>
          ${body}
          ${answer.feedback ? `<div class="text-muted" style="margin-top:8px">Retroalimentacion: ${escapeHtml(answer.feedback)}</div>` : ''}
        </div>
        <span class="badge ${answer.points_awarded === null ? 'badge-amber' : 'badge-green'}">${answer.points_awarded === null ? 'Pendiente' : `${Number(answer.points_awarded)}/${maxPoints} pts`}</span>
      </div>
      <div class="grade-form-row">
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Puntos</label>
          <input class="form-control" type="number" min="0" max="${maxPoints}" step="0.1" id="grade-points-${Number(answer.id)}" value="${awarded}" placeholder="0 - ${maxPoints}">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Retroalimentacion</label>
          <input class="form-control" type="text" id="grade-feedback-${Number(answer.id)}" value="${escapeHtml(answer.feedback || '')}" placeholder="Comentario opcional">
        </div>
        <button class="btn btn-primary" onclick="saveManualGrade(${Number(answer.id)}, ${maxPoints})"><i data-lucide="save"></i> Guardar</button>
      </div>
    </article>`;
}

function renderSubmission(submission) {
  const answered = submission.session_status === 'finished';
  const pending = submission.grading_status === 'pending_manual';
  const grade = answered ? (pending ? 'Pendiente' : gradeText(submission.score)) : 'Sin entrega';
  const points = answered ? `${Number(submission.earned_points || 0)}/${Number(submission.total_points || 0)} pts` : '';

  return `
    <details class="submission-accordion" ${answered ? '' : 'disabled'}>
      <summary class="submission-summary">
        <div class="student-name-cell">
          <span class="student-avatar-sm">${escapeHtml((submission.name || '?').charAt(0).toUpperCase())}</span>
          <span>
            ${escapeHtml(submission.name || 'Estudiante')}
            <span class="text-muted" style="display:block">${escapeHtml(submission.email || '')}</span>
          </span>
        </div>
        <span class="badge ${answered ? 'badge-green' : 'badge-gray'}">${answered ? 'Respondio' : 'Pendiente'}</span>
        <span class="badge ${pending ? 'badge-amber' : (answered ? 'badge-blue' : 'badge-gray')}">Nota: ${grade}</span>
        <span class="text-muted">${points}</span>
      </summary>
      <div class="submission-body">
        ${answered ? (submission.answers || []).map(renderAnswerReview).join('') : '<div class="empty-state"><h3>Sin respuestas</h3><p>Este estudiante aun no ha enviado la actividad.</p></div>'}
      </div>
    </details>`;
}

async function openEvaluationDetail(id, focus = 'responses') {
  currentEvaluationDetailId = id;
  const container = document.getElementById('evaluation-detail-content');
  container.innerHTML = '<div class="empty-state"><div class="empty-icon"><i data-lucide="loader"></i></div><h3>Cargando seguimiento</h3></div>';
  openModal('modal-evaluation-detail');
  lucide.createIcons();

  const res = await apiCall('api/docent/get_evaluation_details.php', { id });
  if(!res.success) {
    container.innerHTML = `<div class="empty-state"><div class="empty-icon"><i data-lucide="circle-x"></i></div><h3>${escapeHtml(res.message || 'No se pudo cargar')}</h3></div>`;
    lucide.createIcons();
    return;
  }

  const evaluation = res.evaluation;
  const submissions = res.submissions || [];
  const completed = submissions.filter(item => item.session_status === 'finished').length;
  const pendingGrades = submissions.filter(item => item.grading_status === 'pending_manual').length;
  const totalPoints = (res.questions || []).reduce((sum, question) => sum + Number(question.points || 0), 0);

  container.innerHTML = `
    <div>
      <div class="text-muted">${escapeHtml(evaluation.class_name)} - ${escapeHtml(evaluation.class_subject || 'General')}</div>
      <h2 style="margin:6px 0">${escapeHtml(evaluation.title)}</h2>
      <p class="text-muted">${escapeHtml(evaluation.description || 'Sin descripcion')}</p>
      <div class="eval-detail-grid">
        <div class="mini-stat"><strong>${res.questions.length}</strong><span>Preguntas</span></div>
        <div class="mini-stat"><strong>${totalPoints}</strong><span>Puntos</span></div>
        <div class="mini-stat"><strong>${completed}/${submissions.length}</strong><span>Entregas</span></div>
        <div class="mini-stat"><strong>${pendingGrades}</strong><span>Por calificar</span></div>
      </div>

      <div class="grid-2">
        <section id="eval-questions-panel">
          <div class="card-title" style="margin-bottom:12px"><i data-lucide="eye"></i> Evaluacion</div>
          <div class="question-review-list">${res.questions.map(renderQuestionReview).join('')}</div>
        </section>
        <section id="eval-responses-panel">
          <div class="card-title" style="margin-bottom:12px"><i data-lucide="list-checks"></i> Respuestas y notas</div>
          <div class="submission-list">${submissions.map(renderSubmission).join('')}</div>
        </section>
      </div>
    </div>`;

  if(focus === 'responses') {
    document.getElementById('eval-responses-panel')?.scrollIntoView({ block: 'start' });
  }
  lucide.createIcons();
}

async function saveManualGrade(answerId, maxPoints) {
  const pointsInput = document.getElementById(`grade-points-${answerId}`);
  const feedbackInput = document.getElementById(`grade-feedback-${answerId}`);
  const points = Number(pointsInput?.value);

  if(Number.isNaN(points) || points < 0 || points > maxPoints) {
    showToast(`Ingresa puntos entre 0 y ${maxPoints}`, 'warning');
    return;
  }

  const res = await apiCall('api/docent/grade_answer.php', {
    answer_id: answerId,
    points_awarded: points,
    feedback: feedbackInput?.value || ''
  });

  if(res.success) {
    showToast('Calificacion guardada', 'success');
    if(currentEvaluationDetailId) openEvaluationDetail(currentEvaluationDetailId, 'responses');
    if(currentClassId) loadClassData(currentClassId);
  } else {
    showToast(res.message || 'No se pudo guardar', 'error');
  }
}

async function changeEvaluationStatus(id, status) {
  const res = await apiCall('api/docent/update_evaluation_status.php', { id, status });
  if(res.success) {
    showToast(status === 'active' ? 'Actividad publicada' : 'Actividad cerrada', 'success');
    loadClassData(currentClassId);
  } else {
    showToast(res.message || 'No se pudo actualizar', 'error');
  }
}

document.getElementById('form-upload-material').addEventListener('submit', async e => {
  e.preventDefault();
  const form = e.currentTarget;
  const btn = form.querySelector('[type="submit"]');
  btn.disabled = true;
  const response = await fetch('api/docent/upload_material.php', {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body: new FormData(form)
  });
  const res = await response.json();
  if(res.success) {
    showToast('Material guardado','success');
    closeModal('modal-upload-material');
    form.reset();
    document.getElementById('mat-class-id').value = currentClassId || '';
    loadClassData(currentClassId);
  } else showToast(res.message, 'error');
  btn.disabled = false;
});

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

function resetEvaluationBuilder() {
  questionBuilderIndex = 0;
  document.getElementById('questions-builder').innerHTML = '';
  addQuestionBuilder();
}

function addQuestionBuilder() {
  questionBuilderIndex += 1;
  const id = questionBuilderIndex;
  const wrapper = document.createElement('div');
  wrapper.className = 'question-builder';
  wrapper.dataset.question = String(id);
  wrapper.innerHTML = `
    <div class="question-builder-head">
      <div class="form-group" style="margin-bottom:0">
        <label class="form-label">Texto de la pregunta</label>
        <input type="text" class="form-control eval-question-text" placeholder="Escribe la pregunta" required>
      </div>
      <div class="form-group" style="margin-bottom:0">
        <label class="form-label">Tipo</label>
        <select class="form-control eval-question-type" onchange="syncQuestionBuilderType(this.closest('.question-builder'))">
          <option value="multiple">Opcion multiple</option>
          <option value="written">Respuesta escrita</option>
          <option value="file">Entrega de archivo</option>
        </select>
      </div>
      <div class="form-group" style="margin-bottom:0">
        <label class="form-label">Puntos</label>
        <input type="number" class="form-control eval-question-points" min="1" value="1">
      </div>
      <button type="button" class="btn btn-secondary btn-sm" onclick="this.closest('.question-builder').remove()"><i data-lucide="trash-2"></i> Quitar</button>
    </div>
    <div class="multiple-options">
      <label class="form-label">Opciones de respuesta (marca la correcta)</label>
      <div class="option-grid">
        ${[0,1,2,3].map(index => `
          <label class="option-row">
            <input type="radio" name="correct_${id}" value="${index}" ${index === 0 ? 'checked' : ''}>
            <input type="text" class="form-control eval-option" placeholder="Opcion ${index + 1}" ${index < 2 ? 'required' : ''}>
          </label>
        `).join('')}
      </div>
    </div>`;
  document.getElementById('questions-builder').appendChild(wrapper);
  lucide.createIcons();
}

function syncQuestionBuilderType(card) {
  const type = card.querySelector('.eval-question-type')?.value || 'multiple';
  const options = card.querySelector('.multiple-options');
  if(!options) return;

  if(type === 'multiple') {
    options.style.display = '';
    options.querySelectorAll('.eval-option').forEach((input, index) => {
      input.disabled = false;
      input.required = index < 2;
    });
    options.querySelectorAll('input[type="radio"]').forEach(input => input.disabled = false);
    card.querySelector('.question-type-note')?.remove();
    return;
  }

  options.style.display = 'none';
  options.querySelectorAll('.eval-option').forEach(input => {
    input.disabled = true;
    input.required = false;
  });
  options.querySelectorAll('input[type="radio"]').forEach(input => input.disabled = true);

  if(!card.querySelector('.question-type-note')) {
    const note = document.createElement('div');
    note.className = 'question-type-note';
    card.appendChild(note);
  }
  card.querySelector('.question-type-note').innerHTML = type === 'written'
    ? '<strong>Respuesta escrita:</strong> el estudiante redacta su respuesta y queda pendiente hasta que asignes puntos.'
    : '<strong>Entrega de archivo:</strong> el estudiante sube un PDF, documento, imagen o archivo permitido; luego lo calificas manualmente.';
}

document.getElementById('form-create-eval').addEventListener('submit', async e => {
  e.preventDefault();
  const form = e.currentTarget;
  const questions = [...form.querySelectorAll('.question-builder')].map(card => {
    const type = card.querySelector('.eval-question-type')?.value || 'multiple';
    const options = type === 'multiple'
      ? [...card.querySelectorAll('.eval-option')].map(input => input.value.trim()).filter(Boolean)
      : [];
    const checked = card.querySelector('input[type="radio"]:checked');
    return {
      text: card.querySelector('.eval-question-text').value.trim(),
      type,
      points: Number(card.querySelector('.eval-question-points').value || 1),
      options,
      correct_index: Number(checked?.value || 0)
    };
  });

  const payload = {
    class_id: Number(document.getElementById('eval-class-id').value || currentClassId),
    title: form.querySelector('[name="title"]').value.trim(),
    description: form.querySelector('[name="description"]').value.trim(),
    time_limit: Number(form.querySelector('[name="time_limit"]').value || 30),
    status: form.querySelector('[name="status"]').value,
    questions
  };

  const res = await apiCall('api/docent/create_evaluation.php', payload);
  if(res.success) {
    showToast('Actividad creada correctamente', 'success');
    closeModal('modal-create-eval');
    form.reset();
    resetEvaluationBuilder();
    loadClassData(currentClassId);
  } else {
    showToast(res.message || 'No se pudo crear la actividad', 'error');
  }
});

resetEvaluationBuilder();
</script>
</body>
</html>
