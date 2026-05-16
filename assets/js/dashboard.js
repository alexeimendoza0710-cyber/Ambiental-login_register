function showToast(message, type = 'info', duration = 3500) {
  let container = document.querySelector('.toast-container');
  if (!container) {
    container = document.createElement('div');
    container.className = 'toast-container';
    document.body.appendChild(container);
  }

  const icons = {
    info: 'info',
    success: 'check-circle-2',
    error: 'circle-x',
    warning: 'triangle-alert'
  };

  const toast = document.createElement('div');
  toast.className = `toast ${type}`;
  toast.innerHTML = `<span data-lucide="${icons[type] || 'info'}"></span><span>${message}</span>`;
  container.appendChild(toast);

  if (window.lucide) window.lucide.createIcons({ nodes: [toast] });

  setTimeout(() => {
    toast.style.animation = 'fadeOut .3s ease forwards';
    setTimeout(() => toast.remove(), 300);
  }, duration);
}

function openModal(id) {
  const modal = document.getElementById(id);
  if (modal) modal.classList.add('open');
}

function closeModal(id) {
  const modal = document.getElementById(id);
  if (modal) modal.classList.remove('open');
}

document.addEventListener('click', event => {
  if (event.target.classList.contains('modal-overlay')) {
    event.target.classList.remove('open');
  }
});

function initTabs(containerId) {
  const container = document.getElementById(containerId);
  if (!container) return;

  container.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.tab;
      container.querySelectorAll('.tab-btn').forEach(tab => tab.classList.remove('active'));
      container.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
      btn.classList.add('active');
      const targetContent = container.querySelector(`#${target}`);
      if (targetContent) targetContent.classList.add('active');
    });
  });
}

function initNav() {
  document.querySelectorAll('.nav-item[data-section]').forEach(item => {
    item.addEventListener('click', () => {
      const section = item.dataset.section;
      document.querySelectorAll('.nav-item').forEach(nav => nav.classList.remove('active'));
      document.querySelectorAll('.dashboard-section').forEach(sec => sec.classList.remove('active'));
      item.classList.add('active');
      const activeSection = document.getElementById(section);
      if (activeSection) activeSection.classList.add('active');
      const title = document.getElementById('page-title');
      if (title) title.textContent = item.querySelector('.nav-label')?.textContent || '';
    });
  });
}

function copyText(text) {
  navigator.clipboard.writeText(text).then(() => showToast('Copiado al portapapeles', 'success'));
}

async function apiCall(url, data = {}, method = 'POST') {
  try {
    const response = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: method !== 'GET' ? JSON.stringify(data) : undefined
    });

    const contentType = response.headers.get('content-type') || '';
    if (contentType.includes('application/json')) {
      return await response.json();
    }

    const text = await response.text();
    return { success: false, message: text || 'Respuesta inesperada del servidor' };
  } catch (error) {
    showToast('Error de conexión', 'error');
    return { success: false, message: 'Error de red' };
  }
}

function serializeForm(formId) {
  const form = document.getElementById(formId);
  if (!form) return {};

  const data = {};
  new FormData(form).forEach((value, key) => {
    data[key] = value;
  });
  return data;
}

function confirmAction(message, callback) {
  const modal = document.getElementById('modal-confirm-action');
  if (!modal) {
    showToast(message, 'warning');
    return;
  }

  const messageNode = document.getElementById('confirm-action-message');
  const confirmBtn = document.getElementById('confirm-action-accept');
  if (messageNode) messageNode.textContent = message;

  const newConfirmBtn = confirmBtn.cloneNode(true);
  confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);
  newConfirmBtn.addEventListener('click', () => {
    closeModal('modal-confirm-action');
    callback();
  });

  openModal('modal-confirm-action');
  if (window.lucide) window.lucide.createIcons();
}

function formatDate(dateStr) {
  if (!dateStr) return '—';
  return new Date(dateStr).toLocaleDateString('es-ES', {
    day: '2-digit',
    month: 'short',
    year: 'numeric'
  });
}

function initNotifPanel() {
  const button = document.getElementById('notif-btn');
  const panel = document.getElementById('notif-panel');
  if (!button || !panel) return;

  button.addEventListener('click', event => {
    event.stopPropagation();
    panel.classList.toggle('open');
  });

  document.addEventListener('click', () => panel.classList.remove('open'));
}

document.addEventListener('DOMContentLoaded', () => {
  initNav();
  initNotifPanel();
  if (window.lucide) window.lucide.createIcons();
});
