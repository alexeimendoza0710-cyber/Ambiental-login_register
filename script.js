let switching = false;

function showForm(formId) {
    if (switching) return;

    const target = document.getElementById(formId);
    const active = document.querySelector('.form-box.active');
    if (!target || target === active) return;

    switching = true;
    document.body.classList.toggle('is-register', formId === 'register-form');
    document.body.classList.toggle('is-login', formId !== 'register-form');

    if (active) active.classList.remove('active');

    window.setTimeout(() => {
        target.classList.add('active');
        if (window.lucide) window.lucide.createIcons();
        window.setTimeout(() => {
            switching = false;
        }, 420);
    }, 80);
}

function togglePassword(id, button) {
    const input = document.getElementById(id);
    if (!input) return;

    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';

    if (button) {
        button.innerHTML = isPassword
            ? '<i data-lucide="eye-off"></i>'
            : '<i data-lucide="eye"></i>';
    }

    if (window.lucide) window.lucide.createIcons();
}

window.addEventListener('DOMContentLoaded', () => {
    if (!document.body.classList.contains('is-register')) {
        document.body.classList.add('is-login');
    }
    if (window.lucide) window.lucide.createIcons();
});
