<?php
require __DIR__.'/common.php';
$pdo=db(); $employeeId=id('employee_id'); $appointmentId=id('id'); $action=(string)($_GET['action'] ?? 'list'); $error='';
$q=$pdo->prepare('SELECT * FROM employees WHERE id=?'); $q->execute([$employeeId]); $employee=$q->fetch();
if (!$employee) { http_response_code(404); exit('Мастер не найден.'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post(); $op=(string)($_POST['op'] ?? ''); $appointmentId=id('id');
    try {
        if ($op === 'save') {
            $vehicle=positive_id('vehicle_id'); $box=positive_id('box_id');
            $start=to_sql_datetime(required_text('start_time','Начало')); $end=to_sql_datetime(required_text('end_time','Окончание'));
            $status=(string)($_POST['status'] ?? 'planned');
            if (!in_array($status,['planned','completed','cancelled'],true)) throw new InvalidArgumentException('Некорректный статус.');
            if ($start >= $end) throw new InvalidArgumentException('Окончание должно быть позже начала.');
            if ($appointmentId) {
                $q=$pdo->prepare('UPDATE appointments SET vehicle_id=?, box_id=?, start_time=?, end_time=?, status=? WHERE id=? AND employee_id=?');
                $q->execute([$vehicle,$box,$start,$end,$status,$appointmentId,$employeeId]);
            } else {
                $q=$pdo->prepare('INSERT INTO appointments(vehicle_id,employee_id,box_id,start_time,end_time,status) VALUES (?,?,?,?,?,?)');
                $q->execute([$vehicle,$employeeId,$box,$start,$end,$status]);
            }
            notice('Запись графика сохранена.'); go('/schedule.php?employee_id='.$employeeId);
        }
        if ($op === 'delete' && $appointmentId) {
            $q=$pdo->prepare('DELETE FROM appointments WHERE id=? AND employee_id=?'); $q->execute([$appointmentId,$employeeId]);
            notice('Запись графика удалена.'); go('/schedule.php?employee_id='.$employeeId);
        }
        throw new InvalidArgumentException('Некорректная операция.');
    } catch (Throwable $e) { $error=$e instanceof InvalidArgumentException ? $e->getMessage() : sql_error($e); $action=$op === 'delete' ? 'delete':'form'; }
}
$appointment=null;
if ($appointmentId) { $q=$pdo->prepare('SELECT * FROM appointments WHERE id=? AND employee_id=?'); $q->execute([$appointmentId,$employeeId]); $appointment=$q->fetch(); if (!$appointment) {http_response_code(404);exit('Запись не найдена.');} }
$q=$pdo->prepare('SELECT a.*, v.plate_number, v.brand, b.box_number FROM appointments a JOIN vehicles v ON v.id=a.vehicle_id JOIN boxes b ON b.id=a.box_id WHERE a.employee_id=? ORDER BY a.start_time DESC, a.id DESC'); $q->execute([$employeeId]); $entries=$q->fetchAll();
$vehicles=$pdo->query('SELECT id,brand,model,plate_number FROM vehicles ORDER BY plate_number')->fetchAll();
$boxes=$pdo->query('SELECT id,box_number FROM boxes WHERE is_active=1 ORDER BY box_number')->fetchAll();
render_header('График — '.$employee['full_name']);
?>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
<div class="heading"><div><h1>График мастера</h1><p><?= h($employee['full_name']) ?></p></div><a href="/schedule.php?employee_id=<?= $employeeId ?>&action=form" class="btn primary">+ Добавить запись</a></div>
<?php if ($action === 'form'): ?>
<form method="post" class="panel form-grid"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="op" value="save"><input type="hidden" name="employee_id" value="<?= $employeeId ?>"><input type="hidden" name="id" value="<?= $appointmentId ?>">
<label>Автомобиль <select name="vehicle_id" required><?php foreach ($vehicles as $v): ?><option value="<?= (int)$v['id'] ?>" <?= (int)($_POST['vehicle_id'] ?? $appointment['vehicle_id'] ?? 0) === (int)$v['id'] ? 'selected':'' ?>><?= h($v['brand'].' '.($v['model'] ?? '').' · '.$v['plate_number']) ?></option><?php endforeach; ?></select></label>
<label>Бокс <select name="box_id" required><?php foreach ($boxes as $b): ?><option value="<?= (int)$b['id'] ?>" <?= (int)($_POST['box_id'] ?? $appointment['box_id'] ?? 0) === (int)$b['id'] ? 'selected':'' ?>>Бокс №<?= h($b['box_number']) ?></option><?php endforeach; ?></select></label>
<label>Начало <input type="datetime-local" name="start_time" required value="<?= h($_POST['start_time'] ?? to_local_input($appointment['start_time'] ?? null)) ?>"></label>
<label>Окончание <input type="datetime-local" name="end_time" required value="<?= h($_POST['end_time'] ?? to_local_input($appointment['end_time'] ?? null)) ?>"></label>
<label>Статус <select name="status"><?php foreach (['planned'=>'Запланировано','completed'=>'Выполнено','cancelled'=>'Отменено'] as $key=>$label): ?><option value="<?= h($key) ?>" <?= ($_POST['status'] ?? $appointment['status'] ?? 'planned') === $key ? 'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<div class="span2 actions"><button class="btn primary">Сохранить</button><a class="btn" href="/schedule.php?employee_id=<?= $employeeId ?>">Отмена</a></div></form>
<?php elseif ($action === 'delete' && $appointment): ?>
<div class="panel"><h2>Удалить запись графика?</h2><p><?= h($appointment['start_time']) ?> — <?= h($appointment['end_time']) ?>. Запись с выполненными работами удалить нельзя.</p><form method="post" class="actions"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="op" value="delete"><input type="hidden" name="employee_id" value="<?= $employeeId ?>"><input type="hidden" name="id" value="<?= $appointmentId ?>"><button class="btn danger">Удалить</button><a class="btn" href="/schedule.php?employee_id=<?= $employeeId ?>">Отмена</a></form></div>
<?php else: ?>
<div class="panel table-scroll"><table><thead><tr><th>Начало</th><th>Окончание</th><th>Бокс</th><th>Автомобиль</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach ($entries as $a): ?><tr><td><?= h($a['start_time']) ?></td><td><?= h($a['end_time']) ?></td><td>№<?= h($a['box_number']) ?></td><td><?= h($a['brand'].' · '.$a['plate_number']) ?></td><td><span class="pill"><?= h(['planned'=>'Запланировано','completed'=>'Выполнено','cancelled'=>'Отменено'][$a['status']] ?? $a['status']) ?></span></td><td class="actions"><a href="/schedule.php?employee_id=<?= $employeeId ?>&action=form&id=<?= (int)$a['id'] ?>">Редактировать</a><a class="link-danger" href="/schedule.php?employee_id=<?= $employeeId ?>&action=delete&id=<?= (int)$a['id'] ?>">Удалить</a></td></tr><?php endforeach; ?>
<?php if (!$entries): ?><tr><td colspan="6">Записей пока нет.</td></tr><?php endif; ?></tbody></table></div>
<?php endif; ?>
<p><a href="/index.php" class="back">← К списку мастеров</a></p>
<?php render_footer(); ?>
