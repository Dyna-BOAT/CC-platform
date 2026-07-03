<style>
    .password-toggle-group .form-control {
        border-right: 0;
    }

    .password-toggle-group .password-toggle-btn {
        border-color: #ced4da;
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 2.5rem;
        padding-left: 0.6rem;
        padding-right: 0.6rem;
    }

    .password-toggle-group .form-control:focus {
        box-shadow: none;
    }

    .password-toggle-group .form-control:focus + .password-toggle-btn {
        border-color: #86b7fe;
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
    }

    [data-bs-theme="dark"] .password-toggle-group .password-toggle-btn {
        border-color: #555555 !important;
        background-color: #1a1a1a !important;
        color: #ffffff !important;
    }
</style>

<script>
    window.initPasswordToggles = function (root) {
        (root || document).querySelectorAll('.password-toggle-group').forEach(function (group) {
            if (group.dataset.toggleInit === '1') {
                return;
            }
            group.dataset.toggleInit = '1';

            const input = group.querySelector('input');
            const btn = group.querySelector('.password-toggle-btn');
            const showIcon = group.querySelector('.password-toggle-show');
            const hideIcon = group.querySelector('.password-toggle-hide');

            if (!input || !btn) {
                return;
            }

            btn.addEventListener('click', function () {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                if (showIcon) {
                    showIcon.classList.toggle('d-none', show);
                }
                if (hideIcon) {
                    hideIcon.classList.toggle('d-none', !show);
                }
                btn.setAttribute('aria-label', show ? 'Sakrij lozinku' : 'Prikaži lozinku');
                btn.setAttribute('title', show ? 'Sakrij lozinku' : 'Prikaži lozinku');
            });
        });
    };

    document.addEventListener('DOMContentLoaded', function () {
        window.initPasswordToggles(document);
    });
</script>
