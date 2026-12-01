/*
    Reset hasła przez fetch().

    Dwa formularze strony /reset-hasla: prośba o link resetujący oraz
    ustawienie nowego hasła tokenem. Sukces pokazujemy toastem, a błędy pól
    wypisujemy pod konkretnymi inputami — tak jak na stronie rejestracji.
*/
(function () {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.content : '';

    function showFieldError(prefix, field, message) {
        const element = document.getElementById(prefix + '-error-' + field);

        if (!element) return;

        element.textContent = message;
        element.classList.remove('hidden');
    }

    function clearFieldErrors(prefix, fields) {
        fields.forEach(function (field) {
            const element = document.getElementById(prefix + '-error-' + field);

            if (!element) return;

            element.textContent = '';
            element.classList.add('hidden');
        });
    }

    function showGeneralError(id, message) {
        const element = document.getElementById(id);

        if (!element) return;

        element.textContent = message;
        element.classList.remove('hidden');
    }

    function hideGeneralError(id) {
        const element = document.getElementById(id);

        if (!element) return;

        element.textContent = '';
        element.classList.add('hidden');
    }

    async function postJson(action, payload) {
        const response = await fetch(action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify(payload)
        });

        return { status: response.status, data: await response.json() };
    }

    const forgotForm = document.getElementById('forgot-form');

    if (forgotForm) {
        const button = forgotForm.querySelector('button[type="submit"]');

        forgotForm.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (button.disabled) return;

            clearFieldErrors('forgot', ['email']);
            hideGeneralError('forgot-error');
            button.disabled = true;
            button.textContent = 'Wysyłanie…';

            try {
                const result = await postJson(forgotForm.action, {
                    email: forgotForm.elements.email.value.trim()
                });

                if (!result.data || result.data.success !== true) {
                    const errors = (result.data && result.data.errors) || {};
                    const fields = Object.keys(errors);

                    if (fields.length > 0) {
                        fields.forEach(function (field) {
                            showFieldError('forgot', field, errors[field]);
                        });
                    } else {
                        showGeneralError(
                            'forgot-error',
                            (result.data && result.data.error) || 'Nie udało się wysłać linku.'
                        );
                    }

                    return;
                }

                window.showToast(result.data.message || 'Jeśli konto istnieje, wysłaliśmy link resetujący.', 'success');
            } catch {
                showGeneralError('forgot-error', 'Nie udało się połączyć z serwerem. Spróbuj ponownie.');
            } finally {
                button.disabled = false;
                button.textContent = 'Wyślij link resetujący';
            }
        });
    }

    const resetForm = document.getElementById('reset-form');

    if (resetForm) {
        const button = resetForm.querySelector('button[type="submit"]');

        resetForm.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (button.disabled) return;

            clearFieldErrors('reset', ['token', 'password', 'password_powtorzenie']);
            hideGeneralError('reset-error');
            button.disabled = true;
            button.textContent = 'Ustawianie…';

            try {
                const result = await postJson(resetForm.action, {
                    token: resetForm.elements.token.value.trim(),
                    password: resetForm.elements.password.value,
                    password_powtorzenie: resetForm.elements.password_powtorzenie.value
                });

                if (!result.data || result.data.success !== true) {
                    const errors = (result.data && result.data.errors) || {};
                    const fields = Object.keys(errors);

                    if (fields.length > 0) {
                        fields.forEach(function (field) {
                            showFieldError('reset', field, errors[field]);
                        });
                    } else {
                        showGeneralError(
                            'reset-error',
                            (result.data && result.data.error) || 'Nie udało się ustawić hasła.'
                        );
                    }

                    return;
                }

                window.showToast(result.data.message || 'Hasło zostało zmienione.', 'success');

                window.setTimeout(function () {
                    window.location.href = 'login';
                }, 1200);
            } catch {
                showGeneralError('reset-error', 'Nie udało się połączyć z serwerem. Spróbuj ponownie.');
            } finally {
                button.disabled = false;
                button.textContent = 'Ustaw nowe hasło';
            }
        });
    }
})();
