<?php
require_once '../auth.php';
requireRole('Administrador');
require_once '../config.php';

$name = htmlspecialchars($_SESSION['name'], ENT_QUOTES, 'UTF-8');
$initial = strtoupper(substr($name, 0, 1));

// Stats
$total_users = $conn->query("SELECT COUNT(*) c FROM users")->fetch_assoc()['c'];
$total_docents = $conn->query("SELECT COUNT(*) c FROM users WHERE role='docent'")->fetch_assoc()['c'];
$total_students = $conn->query("SELECT COUNT(*) c FROM users WHERE role='student'")->fetch_assoc()['c'];
$total_classes = $conn->query("SELECT COUNT(*) c FROM classes")->fetch_assoc()['c'] ?? 0;

// Users list
$users = $conn->query("SELECT id, name, email, role, created_at FROM users ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);

// Pending students (no role assigned = student, for role upgrade)
$pending_docents = $conn->query("SELECT id, name, email, created_at FROM users WHERE role='student' ORDER BY name")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Administrador Dashboard  EduAmbiental</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">`r`n  <script src="https://unpkg.com/lucide@latest"></script>
  <script src='https://unpkg.com/lucide@latest'></script>
  <link rel="stylesheet" href="../assets/css/dashboard.css">
  <style>
    .role-badge { cursor: pointer; }
    .user-avatar-sm {
      width: 32px; height: 32px; border-radius: 50%;
      background: linear-gradient(135deg,var(--primary),var(--accent));
      display: inline-flex; align-items: center; justify-content: center;
      font-size: 12px; font-weight: 700; color: white;
    }
    .dashboard-section { display: none; }
    .dashboard-section.active { display: block; }
    .activity-dot { width:8px;height:8px;border-radius:50%;flex-shrink:0;margin-top:5px; }
  </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
  <div class="sidebar-logo">
    <div class="logo-icon"><i data-lucide="leaf"></i></div>
    <div>
      <div class="logo-text">EduAmbiental</div>
      <div class="logo-sub">Panel Administrador</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Principal</div>
    <button class="nav-item active" data-section="sec-overview">
      <span class="nav-icon"><i data-lucide="layout-dashboard"></i></span>
      <span class="nav-label">Resumen</span>
    </button>
    <button class="nav-item" data-section="sec-users">
      <span class="nav-icon"><i data-lucide="users"></i></span>
      <span class="nav-label">Usuarios</span>
    </button>
    <button class="nav-item" data-section="sec-roles">
      <span class="nav-icon"><i data-lucide="badge-check"></i></span>
      <span class="nav-label">Asignar Roles</span>
    </button>
    <button class="nav-item" data-section="sec-classes">
      <span class="nav-icon"><i data-lucide="book-open"></i></span>
      <span class="nav-label">Clases</span>
    </button>

    <div class="nav-section-label" style="margin-top:12px;">Sistema</div>
    <button class="nav-item" data-section="sec-settings">
      <span class="nav-icon"><i data-lucide="settings"></i></span>
      <span class="nav-label">Configuración</span>
    </button>
  </nav>

  <div class="sidebar-footer">
    <div class="user-card">
      <div class="user-avatar"><?= $initial ?></div>
      <div class="user-info">
        <div class="user-name"><?= $name ?></div>
        <div class="user-role">Administradoristrador</div>
      </div>
      <a href="../logout.php" class="logout-btn" title="Cerrar sesión"><i data-lucide="log-out"></i></a>
    </div>
  </div>
</aside>

<!-- MAIN -->
<div class="main-content">
  <header class="topbar">
    <div>
      <div class="topbar-title" id="page-title">Resumen</div>
      <div class="topbar-subtitle">Panel de Administradoristración EduAmbiental</div>
    </div>
    <div class="topbar-actions" style="margin-left:auto; position:relative;">
      <button class="icon-btn" id="notif-btn"><i data-lucide="bell"></i><span class="notif-dot"></span></button>
        <div class="notif-panel" id="notif-panel">
          <div class="notif-panel-header">
            <div class="notif-panel-title">Notificaciones</div>
            <button type="button" class="notif-panel-link">Marcar todo</button>
          </div>
          <div class="notif-list">
            <div class="notif-item">
              <div class="notif-dot-sm"></div>
              <div><p>Plataforma iniciada correctamente</p><span>Ahora</span></div>
            </div>
            <div class="notif-item">
              <div class="notif-dot-sm"></div>
              <div><p>Hay usuarios listos para Revisión</p><span>Hace 12 min</span></div>
            </div>
            <div class="notif-item">
              <div class="notif-dot-sm"></div>
              <div><p>La conexión con la base de datos está activa</p><span>Hace 1 hora</span></div>
            </div>
          </div>
        </div>
      <button class="btn btn-primary btn-sm" onclick="openModal('modal-create-user')">+ Nuevo Usuario</button>
    </div>
  </header>

  <div class="page-content">

    <!--  OVERVIEW  -->
    <section class="dashboard-section active" id="sec-overview">
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="users"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_users ?></div>
            <div class="stat-label">Usuarios Totales</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><i data-lucide="badge-check"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_docents ?></div>
            <div class="stat-label">Docentes</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="graduation-cap"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_students ?></div>
            <div class="stat-label">Estudiantes</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon amber"><i data-lucide="book-open"></i></div>
          <div class="stat-info">
            <div class="stat-value"><?= $total_classes ?></div>
            <div class="stat-label">Clases Activas</div>
          </div>
        </div>
      </div>

      <div class="grid-2">
        <!-- Recent Users -->
        <div class="card">
          <div class="card-header">
            <div class="card-title"><i data-lucide="users-round"></i> Usuarios Recientes</div>
            <button class="btn btn-outline btn-sm" onclick="activateSection('sec-users')">Ver todos</button>
          </div>
          <div class="card-body">
            <?php foreach(array_slice($users, 0, 5) as $u): ?>
            <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--gray-100);">
              <div class="user-avatar-sm"><?= strtoupper(substr($u['name'],0,1)) ?></div>
              <div style="flex:1">
                <div style="font-size:14px;font-weight:600;color:var(--gray-800)"><?= htmlspecialchars($u['name']) ?></div>
                <div style="font-size:12px;color:var(--gray-400)"><?= htmlspecialchars($u['email']) ?></div>
              </div>
              <span class="badge <?= $u['role']==='Administrador'?'badge-red':($u['role']==='docent'?'badge-purple':'badge-blue') ?>">
                <?= $u['role'] ?>
              </span>
            </div>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Distribution Chart -->
        <div class="card">
          <div class="card-header"><div class="card-title"><i data-lucide="chart-column"></i> Distribucion de Roles</div></div>
          <div class="card-body">
            <?php
            $roles = [
              ['Estudiantes', $total_students, '#3B82F6', ''],
              ['Docentes', $total_docents, '#8B5CF6', ''],
              ['Administradors', $conn->query("SELECT COUNT(*) c FROM users WHERE role='Administrador'")->fetch_assoc()['c'], '#10B981', ''],
            ];
            foreach($roles as $r):
              $pct = $total_users > 0 ? round(($r[1]/$total_users)*100) : 0;
            ?>
            <div style="margin-bottom:16px">
              <div style="display:flex;justify-content:space-between;margin-bottom:6px">
                <span style="font-size:13px;font-weight:600"><?= $r[3].' '.$r[0] ?></span>
                <span style="font-size:13px;color:var(--gray-400)"><?= $r[1] ?> (<?= $pct ?>%)</span>
              </div>
              <div class="progress-bar">
                <div class="progress-fill" style="width:<?= $pct ?>%;background:<?= $r[2] ?>"></div>
              </div>
            </div>
            <?php endforeach; ?>

            <div style="margin-top:24px;padding:16px;background:var(--primary-xlight);border-radius:10px;text-align:center">
              <div style="font-size:13px;color:var(--gray-500);margin-bottom:4px">Acceso rápido</div>
              <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:8px">
                <button class="btn btn-primary btn-sm" onclick="openModal('modal-create-user')">+ Crear Usuario</button>
                <button class="btn btn-outline btn-sm" onclick="activateSection('sec-roles')">Asignar Roles</button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!--  USERS  -->
    <section class="dashboard-section" id="sec-users">
      <div class="card">
        <div class="card-header">
          <div class="card-title"><i data-lucide="users"></i> Gestión de Usuarios</div>
          <div style="display:flex;gap:10px;align-items:center">
            <div class="search-box" style="width:220px">
              <span></span>
              <input type="text" placeholder="Buscar usuario..." id="user-search" oninput="filterUsers()">
            </div>
            <button class="btn btn-primary btn-sm" onclick="openModal('modal-create-user')">+ Nuevo</button>
          </div>
        </div>
        <div class="card-body" style="padding-top:0">
          <div class="table-wrap">
            <table id="users-table">
              <thead>
                <tr>
                  <th>Usuario</th>
                  <th>Email</th>
                  <th>Rol</th>
                  <th>Registrado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach($users as $u): ?>
                <tr data-name="<?= strtolower(htmlspecialchars($u['name'])) ?>" data-email="<?= strtolower(htmlspecialchars($u['email'])) ?>">
                  <td>
                    <div style="display:flex;align-items:center;gap:10px">
                      <div class="user-avatar-sm"><?= strtoupper(substr($u['name'],0,1)) ?></div>
                      <span style="font-weight:600"><?= htmlspecialchars($u['name']) ?></span>
                    </div>
                  </td>
                  <td><?= htmlspecialchars($u['email']) ?></td>
                  <td>
                    <span class="badge <?= $u['role']==='Administrador'?'badge-red':($u['role']==='docent'?'badge-purple':'badge-blue') ?>">
                      <?= $u['role'] ?>
                    </span>
                  </td>
                  <td style="color:var(--gray-400);font-size:13px"><?= date('d/m/Y', strtotime($u['created_at'])) ?></td>
                  <td>
                    <div style="display:flex;gap:6px">
                      <button class="btn btn-sm btn-outline" onclick="editUser(<?= $u['id'] ?>,'<?= htmlspecialchars($u['name'],ENT_QUOTES) ?>','<?= htmlspecialchars($u['email'],ENT_QUOTES) ?>','<?= $u['role'] ?>')"> Editar</button>
                      <?php if($u['email'] !== $_SESSION['email']): ?>
                      <button class="btn btn-sm btn-danger icon-only" onclick="deleteUser(<?= $u['id'] ?>)" aria-label="Eliminar usuario" title="Eliminar usuario">
                        <i data-lucide="trash-2"></i>
                      </button>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </section>

    <!--  ROLES  -->
    <section class="dashboard-section" id="sec-roles">
      <div class="card">
        <div class="card-header">
          <div class="card-title"> Asignar Roles a Docentes</div>
        </div>
        <div class="card-body" style="padding-top:0">
          <?php if(empty($pending_docents)): ?>
          <div class="empty-state"><div class="empty-icon"></div><h3>Sin estudiantes pendientes</h3></div>
          <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Estudiante</th><th>Email</th><th>Registrado</th><th>Acciones</th></tr></thead>
              <tbody>
                <?php foreach($pending_docents as $s): ?>
                <tr>
                  <td>
                    <div style="display:flex;align-items:center;gap:10px">
                      <div class="user-avatar-sm"><?= strtoupper(substr($s['name'],0,1)) ?></div>
                      <span style="font-weight:600"><?= htmlspecialchars($s['name']) ?></span>
                    </div>
                  </td>
                  <td><?= htmlspecialchars($s['email']) ?></td>
                  <td style="font-size:13px;color:var(--gray-400)"><?= date('d/m/Y', strtotime($s['created_at'])) ?></td>
                  <td>
                    <button class="btn btn-sm btn-success" onclick="promoteToDocent(<?= $s['id'] ?>,'<?= htmlspecialchars($s['name'],ENT_QUOTES) ?>')">
                       Hacer Docente
                    </button>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!--  CLASSES  -->
    <section class="dashboard-section" id="sec-classes">
      <div class="card" id="classes-card">
        <div class="card-header"><div class="card-title"> Todas las Clases</div></div>
        <div class="card-body" id="all-classes-body">
          <div style="text-align:center;padding:24px;color:var(--gray-400)">
            <div style="font-size:40px"></div>
            <p style="margin-top:8px">Cargando clases...</p>
          </div>
        </div>
      </div>
    </section>

    <!--  SETTINGS  -->
    <section class="dashboard-section" id="sec-settings">
      <div class="card">
        <div class="card-header"><div class="card-title"> Configuración del Sistema</div></div>
        <div class="card-body">
          <div style="background:var(--primary-xlight);border-radius:10px;padding:20px;margin-bottom:16px">
            <div style="font-weight:700;color:var(--primary-dark);margin-bottom:8px"> EduAmbiental Platform</div>
            <div style="font-size:13px;color:var(--gray-600)">Versión 1.0.0 - PHP + MySQL</div>
          </div>
          <div class="grid-2">
            <div class="form-group">
              <label class="form-label">Nombre de la plataforma</label>
              <input type="text" class="form-control" value="EduAmbiental">
            </div>
            <div class="form-group">
              <label class="form-label">Email de soporte</label>
              <input type="email" class="form-control" value="Administrador@eduambiental.com">
            </div>
          </div>
          <button class="btn btn-primary" onclick="showToast('Configuración guardada','success')">Guardar Cambios</button>
        </div>
      </div>
    </section>

  </div><!-- /page-content -->
</div><!-- /main-content -->

<!--  MODAL: CREATE USER  -->
<div class="modal-overlay" id="modal-create-user">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title"><i data-lucide="user-round-plus"></i> Crear Nuevo Usuario</div>
      <button class="modal-close" onclick="closeModal('modal-create-user')"></button>
    </div>
    <form id="form-create-user">
      <div class="form-group">
        <label class="form-label">Nombre completo</label>
        <input type="text" name="name" class="form-control" placeholder="Juan Perez"required>
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" placeholder="juan@email.com" required>
      </div>
      <div class="form-group">
        <label class="form-label">Contrasea</label>
        <input type="password" name="password" class="form-control" placeholder="" required>
      </div>
      <div class="form-group">
        <label class="form-label">Rol</label>
        <select name="role" class="form-control">
          <option value="student">Estudiante</option>
          <option value="docent">Docente</option>
          <option value="Administrador">Administrador</option>
        </select>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-create-user')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Crear Usuario</button>
      </div>
    </form>
  </div>
</div>

<!--  MODAL: EDIT USER  -->
<div class="modal-overlay" id="modal-edit-user">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title"><i data-lucide="user-round-pen"></i> Editar Usuario</div>
      <button class="modal-close" onclick="closeModal('modal-edit-user')"></button>
    </div>
    <form id="form-edit-user">
      <input type="hidden" name="id" id="edit-user-id">
      <div class="form-group">
        <label class="form-label">Nombre completo</label>
        <input type="text" name="name" id="edit-user-name" class="form-control" required>
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" name="email" id="edit-user-email" class="form-control" required>
      </div>
      <div class="form-group">
        <label class="form-label">Nueva contraseña <span style="color:var(--gray-400)">(dejar vacío para no cambiar)</span></label>
        <input type="password" name="password" class="form-control" placeholder="">
      </div>
      <div class="form-group">
        <label class="form-label">Rol</label>
        <select name="role" id="edit-user-role" class="form-control">
          <option value="student">Estudiante</option>
          <option value="docent">Docente</option>
          <option value="Administrador">Administrador</option>
        </select>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-edit-user')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Guardar Cambios</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modal-confirm-action">
  <div class="modal" style="max-width: 420px;">
    <div class="modal-header">
      <div class="modal-title modal-title-confirm">
        <span class="modal-title-icon"><i data-lucide="triangle-alert"></i></span>
        <span>Confirmar acción</span>
      </div>
      <button class="modal-close" onclick="closeModal('modal-confirm-action')">×</button>
    </div>
    <div class="modal-body" style="color: var(--gray-600); font-size: 14px; line-height: 1.6;">
      <p id="confirm-action-message">¿Estás seguro de realizar esta acción?</p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeModal('modal-confirm-action')">Cancelar</button>
      <button type="button" class="btn btn-danger" id="confirm-action-accept">Sí, eliminar</button>
    </div>
  </div>
</div>

<script src="../assets/js/dashboard.js?v=<?= filemtime(__DIR__ . '/../assets/js/dashboard.js') ?>"></script>
<script>
//  SECTION NAVIGATION 
function activateSection(sectionId) {
  document.querySelectorAll('.nav-item').forEach(i => i.classList.remove('active'));
  document.querySelectorAll('.dashboard-section').forEach(s => s.classList.remove('active'));
  document.getElementById(sectionId)?.classList.add('active');
  const nav = document.querySelector(`[data-section="${sectionId}"]`);
  if(nav) nav.classList.add('active');
  const label = nav?.querySelector('.nav-label')?.textContent;
  if(label) document.getElementById('page-title').textContent = label;
}

//  FILTER USERS 
function filterUsers() {
  const q = document.getElementById('user-search').value.toLowerCase();
  document.querySelectorAll('#users-table tbody tr').forEach(row => {
    const name = row.dataset.name || '';
    const email = row.dataset.email || '';
    row.style.display = (name.includes(q) || email.includes(q)) ? '' : 'none';
  });
}

//  CREATE USER 
document.getElementById('form-create-user').addEventListener('submit', async function(e) {
  e.preventDefault();
  const btn = this.querySelector('[type=submit]');
  btn.disabled = true; btn.textContent = 'Creando...';
  const data = serializeForm('form-create-user');
  const res = await apiCall('api/admin/create_user.php', data);
  if(res.success) {
    showToast('Usuario creado correctamente', 'success');
    closeModal('modal-create-user');
    setTimeout(() => location.reload(), 1000);
  } else {
    showToast(res.message || 'Error al crear usuario', 'error');
  }
  btn.disabled = false; btn.textContent = 'Crear Usuario';
});

//  EDIT USER 
function editUser(id, name, email, role) {
  document.getElementById('edit-user-id').value = id;
  document.getElementById('edit-user-name').value = name;
  document.getElementById('edit-user-email').value = email;
  document.getElementById('edit-user-role').value = role;
  openModal('modal-edit-user');
}

document.getElementById('form-edit-user').addEventListener('submit', async function(e) {
  e.preventDefault();
  const btn = this.querySelector('[type=submit]');
  btn.disabled = true; btn.textContent = 'Guardando...';
  const data = serializeForm('form-edit-user');
  const res = await apiCall('api/admin/update_user.php', data);
  if(res.success) {
    showToast('Usuario actualizado', 'success');
    closeModal('modal-edit-user');
    setTimeout(() => location.reload(), 1000);
  } else {
    showToast(res.message || 'Error al actualizar', 'error');
  }
  btn.disabled = false; btn.textContent = 'Guardar Cambios';
});

//  DELETE USER 
function deleteUser(id) {
  confirmAction('¿Estás seguro de eliminar este usuario?', async () => {
    const res = await apiCall('api/admin/delete_user.php', { id });
    if(res.success) {
      showToast('Usuario eliminado', 'success');
      setTimeout(() => location.reload(), 800);
    } else {
      showToast(res.message || 'Error al eliminar', 'error');
    }
  });
}

//  PROMOTE TO DOCENT 
async function promoteToDocent(id, name) {
  confirmAction(`Promover a ${name} como docente?`, async () => {
    const res = await apiCall('api/admin/update_user.php', { id, role: 'docent', name, email: '' });
    if(res.success) {
      showToast(`${name} ahora es docente`, 'success');
      setTimeout(() => location.reload(), 1000);
    } else {
      showToast('Error al asignar rol', 'error');
    }
  });
}

//  LOAD ALL CLASSES 
async function loadAllClasses() {
  const res = await apiCall('api/admin/get_all_classes.php', {}, 'POST');
  const body = document.getElementById('all-classes-body');
  if(!res.success || !res.classes?.length) {
    body.innerHTML = '<div class="empty-state"><div class="empty-icon"></div><h3>Sin clases registradas</h3></div>';
    return;
  }
  let html = '<div class="table-wrap"><table><thead><tr><th>Clase</th><th>Docente</th><th>Cdigo</th><th>Alumnos</th><th>Creada</th></tr></thead><tbody>';
  res.classes.forEach(c => {
    html += `<tr>
      <td><strong>${c.name}</strong><br><span style="font-size:12px;color:var(--gray-400)">${c.subject||''}</span></td>
      <td>${c.docent_name}</td>
      <td><span class="invite-code">${c.invite_code}</span></td>
      <td>${c.member_count}</td>
      <td style="font-size:13px;color:var(--gray-400)">${formatDate(c.created_at)}</td>
    </tr>`;
  });
  html += '</tbody></table></div>';
  body.innerHTML = html;
}

document.querySelector('[data-section="sec-classes"]').addEventListener('click', loadAllClasses);
</script>
</body>
</html>
