@guest
    <dialog id="download-dialog" class="download-dialog" aria-labelledby="download-dialog-title">
        <button type="button" class="download-dialog-close" aria-label="بستن">&times;</button>
        <h3 id="download-dialog-title">وارد حساب کاربری شوید</h3>
        <p id="download-dialog-desc">برای ادامه باید وارد حساب کاربری خود شوید.</p>

        <livewire:download-login />
    </dialog>

    <style>
        .download-dialog {
            width: min(92vw, 400px);
            padding: 24px;
            border: 0;
            border-radius: 16px;
            direction: rtl;
            text-align: right;
        }
        .download-dialog::backdrop { background: rgba(0, 0, 0, .55); }
        .download-dialog-close {
            float: left;
            border: 0;
            background: none;
            color: inherit;
            font-size: 26px;
            line-height: 1;
            cursor: pointer;
        }
        [x-cloak] { display: none !important; }
    </style>

    <script>
        (() => {
            const button = document.getElementById('download-btn');
            const dialog = document.getElementById('download-dialog');
            const desc = document.getElementById('download-dialog-desc');
            if (!dialog) return;

            window.openAuthDialog = (message) => {
                if (desc) desc.textContent = message || 'برای ادامه باید وارد حساب کاربری خود شوید.';
                dialog.showModal();
            };

            if (button) {
                button.addEventListener('click', (event) => {
                    if (button.dataset.auth === '1') return;

                    event.preventDefault();
                    window.__pendingAuthAction = () => {
                        window.location.href = button.href;
                    };
                    window.openAuthDialog('برای دریافت فایل باید وارد حساب کاربری خود شوید.');
                });
            }

            dialog.querySelector('.download-dialog-close')
                .addEventListener('click', () => dialog.close());

            window.addEventListener('download-login-success', (event) => {
                const token = event.detail.token;

                document.querySelectorAll('input[name="_token"]').forEach((el) => el.value = token);
                document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
                document.querySelector('script[data-csrf]')?.setAttribute('data-csrf', token);
                if (window.livewireScriptConfig) window.livewireScriptConfig.csrf = token;

                document.querySelectorAll('[data-auth]').forEach((el) => el.dataset.auth = '1');

                const action = window.__pendingAuthAction;
                window.__pendingAuthAction = null;

                setTimeout(() => {
                    dialog.close();
                    if (typeof action === 'function') action();
                }, 600);
            });

            if (new URLSearchParams(window.location.search).has('login')) {
                window.openAuthDialog('برای دریافت فایل باید وارد حساب کاربری خود شوید.');
            }
        })();
    </script>
@endguest
