<?php
declare(strict_types=1);

/*
    Strona resetu hasła: prośba o link i formularz nowego hasła.

    Pierwszy formularz wysyła adres e-mail, a drugi ustawia nowe hasło tokenem
    z otrzymanego linku. Zalogowany użytkownik nie ma tu czego szukać, więc
    trafia na swój panel jak na stronie logowania.
*/
require_once dirname(__DIR__) . '/app/layout.php';

$user = current_user();

if ($user !== null) {
    header('Location: ' . auth_base_path() . '/' . auth_role_home_path($user['rola']));
    exit;
}

// Token z linku podkładamy tylko w poprawnym formacie; resztę odrzucamy,
// żeby nie wypisywać w value losowych danych z adresu.
$tokenFromLink = $_GET['token'] ?? '';
$tokenSafe = '';

if (is_string($tokenFromLink) && preg_match('/^[0-9a-f]{64}$/D', $tokenFromLink) === 1) {
    $tokenSafe = $tokenFromLink;
}

$tokenValue = htmlspecialchars($tokenSafe, ENT_QUOTES, 'UTF-8');

layout_head('Reset hasła — WeFixIT');
?>
    <main class="<?= LAYOUT_CARD_CLASS ?>">
        <div class="mb-6 flex flex-col items-center text-center">
            <span class="mb-4 flex h-11 w-11 items-center justify-center rounded-xl bg-zinc-900 text-white shadow-sm dark:bg-zinc-50 dark:text-zinc-900">
                <?= layout_logo('h-6 w-6') ?>
            </span>
            <p class="text-xs font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">WeFixIT</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">Reset hasła</h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Odzyskaj dostęp do swojego konta.</p>
        </div>

        <form id="forgot-form" action="api/auth/forgot-password" method="post" class="space-y-4">
            <div>
                <label for="email" class="<?= LAYOUT_LABEL_CLASS ?>">E-mail konta</label>
                <input id="email" name="email" type="email" autocomplete="username" maxlength="254" required
                    class="<?= LAYOUT_INPUT_CLASS ?>">
                <p id="forgot-error-email" class="<?= LAYOUT_HINT_CLASS ?> hidden text-red-600 dark:text-red-400"></p>
            </div>

            <p id="forgot-error" role="alert" class="hidden text-sm text-red-600 dark:text-red-400"></p>

            <button type="submit" class="<?= LAYOUT_BUTTON_CLASS ?>">
                Wyślij link resetujący
            </button>
        </form>

        <p class="mt-6 text-center text-xs font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Masz już link z wiadomości?</p>

        <form id="reset-form" action="api/auth/reset-password" method="post" class="space-y-4">
            <div>
                <label for="token" class="<?= LAYOUT_LABEL_CLASS ?>">Token z wiadomości</label>
                <input id="token" name="token" type="text" maxlength="64" required value="<?= $tokenValue ?>"
                    class="<?= LAYOUT_INPUT_CLASS ?>">
                <p id="reset-error-token" class="<?= LAYOUT_HINT_CLASS ?> hidden text-red-600 dark:text-red-400"></p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="password" class="<?= LAYOUT_LABEL_CLASS ?>">Nowe hasło</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required
                        class="<?= LAYOUT_INPUT_CLASS ?>">
                    <p id="reset-error-password" class="<?= LAYOUT_HINT_CLASS ?> hidden text-red-600 dark:text-red-400"></p>
                </div>

                <div>
                    <label for="password_powtorzenie" class="<?= LAYOUT_LABEL_CLASS ?>">Powtórz hasło</label>
                    <input id="password_powtorzenie" name="password_powtorzenie" type="password"
                        autocomplete="new-password" minlength="8" required
                        class="<?= LAYOUT_INPUT_CLASS ?>">
                    <p id="reset-error-password_powtorzenie" class="<?= LAYOUT_HINT_CLASS ?> hidden text-red-600 dark:text-red-400"></p>
                </div>
            </div>

            <p id="reset-error" role="alert" class="hidden text-sm text-red-600 dark:text-red-400"></p>

            <button type="submit" class="<?= LAYOUT_BUTTON_CLASS ?>">
                Ustaw nowe hasło
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
            Przypomniałeś sobie hasło?
            <a href="login" class="font-medium text-zinc-900 underline-offset-4 hover:underline dark:text-zinc-100">Wróć do logowania</a>
        </p>

        <noscript>
            <p class="mt-4 text-sm text-red-600 dark:text-red-400">Włącz JavaScript, aby zresetować hasło.</p>
        </noscript>
    </main>

<?php
layout_script('reset-password.js');
layout_foot();
?>
