<?php
require __DIR__.'/common.php';
$pdo = db(); $error = ''; $action = (string)($_GET['action'] ?? 'list'); $masterId = id('id');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post(); $op = (string)($_POST['op'] ?? ''); $masterId = id('id');
    try {
        if ($op === 'save') {
            $name = required_text('full_name', 'ФИО');
            $phone = trim((string)($_POST['phone'] ?? ''));
            $hire = required_text('hire_date','Дата приёма');
            $dismiss = optional_date('dismissal_date'); $rate = percent('salary_percent');
            if ($dismiss !== null && $dismiss < $hire) throw new InvalidArgumentException('Дата увольнения не может быть раньше даты приёма.');
            if ($masterId) {
                $q=$pdo->prepare('UPDATE employees SET full_name=?,phone=?,hire_date=?,dismissal_date=?,salary_percent=? WHERE id=?');
                $q->execute([$name,$phone !== '' ? $phone:null,$hire,$dismiss,$rate,$masterId]);
            } else {
                $q=$pdo->prepare('INSERT INTO employees(full_name,phone,hire_date,dismissal_date,salary_percent) VALUES (?,?,?,?,?)');
                $q->execute([$name,$phone !== '' ? $phone:null,$hire,$dismiss,$rate]);
            }
            notice('Данные мастера сохранены.'); go('/index.php');
        }
        if ($op === 'delete' && $masterId) {
            $q=$pdo->prepare('DELETE FROM employees WHERE id=?'); $q->execute([$masterId]);
            notice('Мастер удалён.'); go('/index.php');
        }
        throw new InvalidArgumentException('Некорректная операция.');
    } catch (Throwable $e) { $error = $e instanceof InvalidArgumentException ? $e->getMessage() : sql_error($e); $action = $op === 'delete' ? 'delete' : 'form'; }
}
$master = null;
if ($masterId) { $q=$pdo->prepare('SELECT * FROM employees WHERE id=?'); $q->execute([$masterId]); $master=$q->fetch(); if (!$master) { http_response_code(404); exit('Мастер не найден.'); } }
$masters=$pdo->query("SELECT e.*, (SELECT COUNT(*) FROM appointments a WHERE a.employee_id=e.id) AS shifts, (SELECT COUNT(*) FROM completed_works w WHERE w.employee_id=e.id) AS works FROM employees e WHERE e.dismissal_date IS NULL ORDER BY e.full_name COLLATE NOCASE, e.id")->fetchAll();
render_header($action === 'list' ? 'Действующие мастера' : ($action === 'delete' ? 'Удаление мастера' : ($masterId ? 'Редактирование мастера' : 'Новый мастер')));
?>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
<?php if ($action === 'form'): ?>
<div class="heading"><div><h1><?= $masterId ? 'Редактировать мастера' : 'Добавить мастера' ?></h1><p>Персональные данные сотрудника</p></div></div>
<form method="post" class="panel form-grid">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="op" value="save"><input type="hidden" name="id" value="<?= $masterId ?>">
<label class="span2">ФИО <input name="full_name" required maxlength="160" value="<?= h($_POST['full_name'] ?? $master['full_name'] ?? '') ?>"></label>
<label>Телефон <input name="phone" maxlength="32" value="<?= h($_POST['phone'] ?? $master['phone'] ?? '') ?>"></label>
<label>Процент от выручки <input type="number" min="0" max="100" step="0.01" name="salary_percent" required value="<?= h($_POST['salary_percent'] ?? $master['salary_percent'] ?? '30') ?>"></label>
<label>Дата приёма <input type="date" name="hire_date" required value="<?= h($_POST['hire_date'] ?? $master['hire_date'] ?? date('Y-m-d')) ?>"></label>
<label>Дата увольнения (необязательно) <input type="date" name="dismissal_date" value="<?= h($_POST['dismissal_date'] ?? $master['dismissal_date'] ?? '') ?>"></label>
<div class="actions span2"><button class="btn primary">Сохранить</button><a class="btn" href="/index.php">Отмена</a></div>
</form>
<?php elseif ($action === 'delete' && $master): ?>
<div class="panel"><h1>Удалить мастера?</h1><p>«<?= h($master['full_name']) ?>». Если у сотрудника есть связанные записи, SQLite запретит удаление. Для сохранения истории лучше указывать дату увольнения.</p>
<form method="post" class="actions"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= $masterId ?>"><button class="btn danger">Подтвердить удаление</button><a class="btn" href="/index.php">Отмена</a></form></div>
<?php else: ?>
<div class="heading"><div><h1>Действующие мастера</h1><p>Сортировка по фамилии · управление персоналом автомойки</p></div><a href="/index.php?action=form" class="btn primary">+ Добавить мастера</a></div>
<div class="panel table-scroll"><table><thead><tr><th>ФИО</th><th>Телефон</th><th>Ставка</th><th>График</th><th>Работы</th><th>Действия</th></tr></thead><tbody>
<?php foreach ($masters as $m): ?><tr><td class="name"><?= h($m['full_name']) ?></td><td><?= h($m['phone'] ?: '—') ?></td><td><?= h($m['salary_percent']) ?>%</td><td><a class="btn small" href="/schedule.php?employee_id=<?= (int)$m['id'] ?>">График (<?= (int)$m['shifts'] ?>)</a></td><td><a class="btn small" href="/works.php?employee_id=<?= (int)$m['id'] ?>">Выполненные работы (<?= (int)$m['works'] ?>)</a></td><td class="actions"><a href="/index.php?action=form&id=<?= (int)$m['id'] ?>">Редактировать</a><a class="link-danger" href="/index.php?action=delete&id=<?= (int)$m['id'] ?>">Удалить</a></td></tr><?php endforeach; ?>
<?php if (!$masters): ?><tr><td colspan="6" class="muted">Действующих мастеров пока нет.</td></tr><?php endif; ?></tbody></table></div>
<p><a class="btn primary" href="/index.php?action=form">+ Добавить</a></p>
<?php endif; ?>
<?php render_footer(); ?>
