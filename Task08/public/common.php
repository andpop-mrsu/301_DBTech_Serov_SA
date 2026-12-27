<?php
declare(strict_types=1);
session_start();
const DB_FILE = __DIR__ . '/../data/carwash.db';
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        if (!is_file(DB_FILE)) {
            http_response_code(500);
            exit('База не найдена. Скопируйте Task07/test_updated.db в Task08/data/carwash.db.');
        }
        $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 3000');
    }
    return $pdo;
}
function h(mixed $value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function id(string $key): int { return filter_var($_GET[$key] ?? $_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(24)); }
function verify_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403); exit('Недопустимый запрос.');
    }
}
function go(string $url): never { header('Location: ' . $url, true, 303); exit; }
function notice(string $message): void { $_SESSION['flash'] = $message; }
function take_notice(): string { $message = (string)($_SESSION['flash'] ?? ''); unset($_SESSION['flash']); return $message; }
function sql_error(Throwable $e): string {
    $message = $e->getMessage();
    if (str_contains($message, 'Box or employee is busy')) return 'Бокс или мастер заняты в выбранное время.';
    if (str_contains($message, 'FOREIGN KEY constraint failed')) return 'Нельзя удалить запись: на неё ссылаются другие данные.';
    if (str_contains($message, 'UNIQUE constraint failed')) return 'Такая запись уже существует (проверьте номер телефона или номер бокса).';
    if (str_contains($message, 'CHECK constraint failed')) return 'Данные не соответствуют ограничениям базы.';
    return 'Не удалось сохранить данные. Проверьте заполнение полей.';
}
function required_text(string $field, string $label): string {
    $v = trim((string)($_POST[$field] ?? ''));
    if ($v === '') throw new InvalidArgumentException('Заполните поле «'.$label.'».');
    return $v;
}
function positive_id(string $field): int {
    $v = filter_var($_POST[$field] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$v) throw new InvalidArgumentException('Выберите значение в поле «'.$field.'».');
    return $v;
}
function money(string $field): float {
    $v = str_replace(',', '.', (string)($_POST[$field] ?? ''));
    if (!is_numeric($v) || (float)$v < 0) throw new InvalidArgumentException('Укажите неотрицательную стоимость.');
    return (float)$v;
}
function percent(string $field): float {
    $v = str_replace(',', '.', (string)($_POST[$field] ?? ''));
    if (!is_numeric($v) || (float)$v < 0 || (float)$v > 100) throw new InvalidArgumentException('Процент должен быть от 0 до 100.');
    return (float)$v;
}
function optional_date(string $field): ?string { $v = trim((string)($_POST[$field] ?? '')); return $v === '' ? null : $v; }
function to_sql_datetime(string $value): string {
    $value = trim(str_replace('T',' ', $value));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(?::\d{2})?$/', $value)) throw new InvalidArgumentException('Укажите корректные дату и время.');
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', strlen($value) === 16 ? $value.':00' : $value);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== (strlen($value) === 16 ? $value.':00' : $value)) throw new InvalidArgumentException('Некорректная дата или время.');
    return $dt->format('Y-m-d H:i:s');
}
function to_local_input(?string $value): string { return $value ? str_replace(' ', 'T', substr($value, 0, 16)) : ''; }
function render_header(string $title): void {
    $flash = take_notice();
    ?>
<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> — Автомойка</title><link rel="stylesheet" href="/style.css"></head>
<body><header class="top"><div class="wrap top-inner"><a href="/index.php" class="brand">Автомойка <span>· Учёт</span></a><span class="top-label">Лабораторная №8 · PHP + SQLite</span></div></header>
<main class="wrap"><nav class="breadcrumbs"><a href="/index.php">Мастера</a> <span>/</span> <?= h($title) ?></nav>
<?php if ($flash !== ''): ?><div class="alert success"><?= h($flash) ?></div><?php endif; ?>
<?php
}
function render_footer(): void { ?>
</main><footer class="wrap footer">Учебное CRUD-приложение · Данные хранятся в SQLite</footer></body></html>
<?php }
