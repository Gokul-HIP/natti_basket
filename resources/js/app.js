// Naatibasket Admin Shell & UI helpers (Alpine is bundled by Livewire 4)

window.naatiToast = function (detail) {
    window.dispatchEvent(new CustomEvent('naati-toast', { detail }));
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.getAttribute('data-password-toggle');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }
            const isPassword = input.getAttribute('type') === 'password';
            input.setAttribute('type', isPassword ? 'text' : 'password');
            const icon = button.querySelector('[data-password-icon]');
            if (icon) {
                icon.textContent = isPassword ? 'visibility_off' : 'visibility';
            }
        });
    });
});

// Realtime Echo is bootstrapped from layouts/admin.blade.php (CDN) when Reverb is configured.
// resources/js/echo.js is retained for an optional future Vite bundle of laravel-echo/pusher-js.
