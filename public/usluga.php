<?php
declare(strict_types=1);

/*
    Szczegóły pojedynczej usługi oferty.

    Zalogowany użytkownik widzi szczegóły wewnątrz panelu, a gość otrzymuje
    samodzielną stronę publiczną — strona nie wymaga logowania i nie pokazuje
    terminów. Dostępność jest ograniczona do liczby oraz listy aktywnych
    pracowników wykonujących usługę. W panelu nagłówek sekcji prowadzi do
    formularza rezerwacji z preselekcją tej usługi — wyłącznie dla ról,
    które mogą tworzyć rezerwacje.
*/
require_once dirname(__DIR__) . '/app/panel_layout.php';
require_once dirname(__DIR__) . '/app/oferta.php';

$basePath = auth_base_path();
$user = current_user();
$serviceId = oferta_id_value($_GET['id'] ?? null);
$service = $serviceId !== null ? oferta_usluga_find($serviceId) : null;

function usluga_guest_brand(string $basePath): void
{
    ?>
    <header class="mb-6">
        <a href="<?= htmlspecialchars($basePath . '/', ENT_QUOTES, 'UTF-8') ?>"
            class="inline-flex items-center gap-2.5 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-zinc-400 dark:focus-visible:ring-zinc-700">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-zinc-900 text-white shadow-sm dark:bg-zinc-50 dark:text-zinc-900">
                <?= layout_logo('h-5 w-5') ?>
            </span>
            <span class="min-w-0">
                <span class="block truncate text-sm font-semibold tracking-tight">WeFixIT</span>
                <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">Serwis komputerowy</span>
            </span>
        </a>
    </header>
    <?php
}

function usluga_view_card(
    string $basePath,
    array $service,
    array $employees,
    bool $showTitle,
    ?array $primaryAction
): void
{
    $employeeCount = count($employees);
    ?>
    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-8">
        <p class="text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
            <a href="<?= htmlspecialchars($basePath . '/oferta?kategoria=' . $service['kategoria_id'], ENT_QUOTES, 'UTF-8') ?>"
                class="underline-offset-4 hover:underline">
                <?= htmlspecialchars($service['kategoria_nazwa'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        </p>

        <?php if ($showTitle): ?>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                <?= htmlspecialchars($service['nazwa'], ENT_QUOTES, 'UTF-8') ?>
            </h1>
        <?php endif; ?>

        <?php if ($service['opis'] !== null && $service['opis'] !== ''): ?>
            <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300">
                <?= htmlspecialchars($service['opis'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <dl class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950/50">
                <dt class="text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Cena</dt>
                <dd class="mt-1 text-lg font-semibold">
                    <?= number_format((float) $service['cena'], 2, ',', ' ') ?> zł
                </dd>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950/50">
                <dt class="text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Czas trwania</dt>
                <dd class="mt-1 text-lg font-semibold"><?= $service['czas_trwania_minuty'] ?> min</dd>
            </div>
        </dl>

        <section class="mt-6">
            <h2 class="text-lg font-semibold tracking-tight">Dostępność</h2>

            <?php if ($employeeCount === 0): ?>
                <p class="mt-2 <?= LAYOUT_ALERT_WARNING_CLASS ?>">
                    Usługa jest chwilowo niedostępna — brak aktywnego pracownika.
                </p>
            <?php else: ?>
                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    Aktywni pracownicy wykonujący usługę: <?= $employeeCount ?>
                </p>
                <ul class="mt-3 space-y-2">
                    <?php foreach ($employees as $employee): ?>
                        <li class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 text-sm dark:border-zinc-800 dark:bg-zinc-950/50">
                            <span class="font-medium">
                                <?= htmlspecialchars($employee['imie'] . ' ' . $employee['nazwisko'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <?php if ($employee['opis'] !== null && $employee['opis'] !== ''): ?>
                                <span class="mt-1 block text-zinc-500 dark:text-zinc-400">
                                    <?= htmlspecialchars($employee['opis'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <div class="mt-6 flex flex-col gap-2 sm:flex-row">
            <?php if ($primaryAction !== null): ?>
                <a href="<?= htmlspecialchars($primaryAction['href'], ENT_QUOTES, 'UTF-8') ?>"
                    class="<?= panel_button_classes('primary') ?>">
                    <?= htmlspecialchars($primaryAction['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($basePath . '/oferta', ENT_QUOTES, 'UTF-8') ?>"
                class="<?= panel_button_classes('secondary') ?>">
                Wróć do oferty
            </a>
        </div>
    </div>
    <?php
}

if ($service === null) {
    http_response_code(404);

    if ($user !== null) {
        panel_layout_head($user, 'Nie znaleziono usługi — WeFixIT', 'oferta');
        ?>
        <section class="mx-auto w-full max-w-xl">
            <?php
            panel_empty_state(
                'Nie znaleziono usługi',
                'Ta usługa nie jest dostępna w ofercie.',
                ['label' => 'Wróć do oferty', 'href' => $basePath . '/oferta']
            );
            ?>
        </section>
        <?php
        panel_layout_foot();
    } else {
        layout_head('Nie znaleziono usługi — WeFixIT', LAYOUT_PUBLIC_BODY_CLASS);
        ?>
        <main class="mx-auto w-full max-w-xl p-4 sm:p-8">
            <?php usluga_guest_brand($basePath); ?>
            <?php
            panel_empty_state(
                'Nie znaleziono usługi',
                'Ta usługa nie jest dostępna w ofercie.',
                ['label' => 'Wróć do oferty', 'href' => $basePath . '/oferta']
            );
            ?>
        </main>
        <?php
        layout_foot();
    }

    exit;
}

$employees = oferta_pracownicy_uslugi($service['id']) ?? [];

if ($user !== null) {
    // Rezerwację może zainicjować klient i administrator; pracownik nie ma
    // dostępu do formularza rezerwacji, więc nie dostaje przycisku.
    $canReserve = in_array((string) $user['rola'], ['klient', 'admin'], true);
    $primaryAction = $canReserve
        ? ['label' => 'Zarezerwuj termin', 'href' => $basePath . '/rezerwacja?usluga=' . $service['id']]
        : null;

    panel_layout_head($user, $service['nazwa'] . ' — WeFixIT', 'oferta');
    ?>
    <section class="mx-auto w-full max-w-xl">
        <?php panel_section_header($service['nazwa'], 'Szczegóły usługi z oferty.'); ?>
        <?php usluga_view_card($basePath, $service, $employees, false, $primaryAction); ?>
    </section>
    <?php
    panel_layout_foot();
} else {
    layout_head($service['nazwa'] . ' — WeFixIT', LAYOUT_PUBLIC_BODY_CLASS);
    ?>
    <main class="mx-auto w-full max-w-xl p-4 sm:p-8">
        <?php usluga_guest_brand($basePath); ?>
        <?php usluga_view_card(
            $basePath,
            $service,
            $employees,
            true,
            ['label' => 'Zaloguj się, aby zarezerwować', 'href' => $basePath . '/login']
        ); ?>
    </main>
    <?php
    layout_foot();
}
