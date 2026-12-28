<?php
require __DIR__.'/common.php';
$pdo=db(); $employeeId=id('employee_id'); $workId=id('id'); $action=(string)($_GET['action'] ?? 'list'); $error='';
$q=$pdo->prepare('SELECT * FROM employees WHERE id=?'); $q->execute([$employeeId]); $employee=$q->fetch();
if (!$employee) {http_response_code(404);exit('Мастер не найден.');}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post(); $op=(string)($_POST['op'] ?? ''); $workId=id('id');
    try {
        if ($op === 'save') {
            $appointment=positive_id('appointment_id'); $priceId=positive_id('service_price_id');
            $completed=to_sql_datetime(required_text('completed_at','Дата выполнения'));
            $price=money('actual_price'); $rate=percent('salary_percent');
            $check=$pdo->prepare("SELECT COUNT(*) FROM appointments a JOIN vehicles v ON v.id=a.vehicle_id JOIN service_prices sp ON sp.category_id=v.category_id JOIN appointment_services aps ON aps.appointment_id=a.id AND aps.service_price_id=sp.id WHERE a.id=? AND a.employee_id=? AND a.status='completed' AND sp.id=?");
            $check->execute([$appointment,$employeeId,$priceId]);
            if (!(int)$check->fetchColumn()) throw new InvalidArgumentException('Выберите выполненную запись мастера и услугу, включённую в неё и подходящую категории автомобиля.');
            if ($workId) {
                $q=$pdo->prepare('UPDATE completed_works SET appointment_id=?, service_price_id=?, completed_at=?, actual_price=?,salary_percent=? WHERE id=? AND employee_id=?');
                $q->execute([$appointment,$priceId,$completed,$price,$rate,$workId,$employeeId]);
            } else {
                $q=$pdo->prepare('INSERT INTO completed_works(appointment_id,employee_id,service_price_id,completed_at,actual_price,salary_percent) VALUES(?,?,?,?,?,?)');
                $q->execute([$appointment,$employeeId,$priceId,$completed,$price,$rate]);
            }
            notice('Выполненная работа сохранена.'); go('/works.php?employee_id='.$employeeId);
        }
        if ($op === 'delete' && $workId) {
            $q=$pdo->prepare('DELETE FROM completed_works WHERE id=? AND employee_id=?'); $q->execute([$workId,$employeeId]);
            notice('Работа удалена.'); go('/works.php?employee_id='.$employeeId);
        }
        throw new InvalidArgumentException('Некорректная операция.');
    } catch (Throwable $e) { $error=$e instanceof InvalidArgumentException ? $e->getMessage() : sql_error($e); $action=$op === 'delete' ? 'delete' : 'form'; }
}
$work=null;
if ($workId) { $q=$pdo->prepare('SELECT * FROM completed_works WHERE id=? AND employee_id=?'); $q->execute([$workId,$employeeId]); $work=$q->fetch(); if (!$work) { http_response_code(404);exit('Работа не найдена.'); } }
$q=$pdo->prepare('SELECT w.*, s.name AS service_name, v.plate_number FROM completed_works w JOIN service_prices sp ON sp.id=w.service_price_id JOIN services s ON s.id=sp.service_id JOIN appointments a ON a.id=w.appointment_id JOIN vehicles v ON v.id=a.vehicle_id WHERE w.employee_id=? ORDER BY w.completed_at DESC,w.id DESC'); $q->execute([$employeeId]); $entries=$q->fetchAll();
$q=$pdo->prepare("SELECT a.id, a.start_time, v.plate_number FROM appointments a JOIN vehicles v ON v.id=a.vehicle_id WHERE a.employee_id=? AND a.status='completed' ORDER BY a.start_time DESC"); $q->execute([$employeeId]); $appointments=$q->fetchAll();
$prices=$pdo->query('SELECT sp.id,s.name,v.name AS category,sp.price FROM service_prices sp JOIN services s ON s.id=sp.service_id JOIN vehicle_categories v ON v.id=sp.category_id ORDER BY s.name,v.name')->fetchAll();
render_header('Выполненные работы — '.$employee['full_name']);
?>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
<div class="heading"><div><h1>Выполненные работы</h1><p><?= h($employee['full_name']) ?> · оказанные услуги и стоимость</p></div><a href="/works.php?employee_id=<?= $employeeId ?>&action=form" class="btn primary">+ Добавить работу</a></div>
<?php if ($action === 'form'): ?>
<form method="post" class="panel form-grid"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="op" value="save"><input type="hidden" name="employee_id" value="<?= $employeeId ?>"><input type="hidden" name="id" value="<?= $workId ?>">
<label class="span2">Выполненная запись <select name="appointment_id" required><?php foreach ($appointments as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)($_POST['appointment_id'] ?? $work['appointment_id'] ?? 0) === (int)$a['id'] ? 'selected':'' ?>>№<?= (int)$a['id'] ?> — <?= h($a['start_time'].' · '.$a['plate_number']) ?></option><?php endforeach; ?></select></label>
<label class="span2">Услуга и категория <select name="service_price_id" required><?php foreach ($prices as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)($_POST['service_price_id'] ?? $work['service_price_id'] ?? 0) === (int)$p['id'] ? 'selected':'' ?>><?= h($p['name'].' · '.$p['category'].' · '.$p['price'].' ₽') ?></option><?php endforeach; ?></select><small>Выберите услугу, назначенную в выбранной записи.</small></label>
<label>Дата выполнения <input type="datetime-local" name="completed_at" required value="<?= h($_POST['completed_at'] ?? to_local_input($work['completed_at'] ?? date('Y-m-d H:i:s'))) ?>"></label>
<label>Стоимость, ₽ <input type="number" name="actual_price" min="0" step="0.01" required value="<?= h($_POST['actual_price'] ?? $work['actual_price'] ?? '0') ?>"></label>
<label>Процент мастера <input type="number" name="salary_percent" min="0" max="100" step="0.01" required value="<?= h($_POST['salary_percent'] ?? $work['salary_percent'] ?? $employee['salary_percent']) ?>"></label>
<div class="span2 actions"><button class="btn primary">Сохранить</button><a class="btn" href="/works.php?employee_id=<?= $employeeId ?>">Отмена</a></div></form>
<?php elseif ($action === 'delete' && $work): ?>
<div class="panel"><h2>Удалить выполненную работу?</h2><p>Дата: <?= h($work['completed_at']) ?>, стоимость: <?= h($work['actual_price']) ?> ₽.</p><form method="post" class="actions"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="op" value="delete"><input type="hidden" name="employee_id" value="<?= $employeeId ?>"><input type="hidden" name="id" value="<?= $workId ?>"><button class="btn danger">Удалить работу</button><a class="btn" href="/works.php?employee_id=<?= $employeeId ?>">Отмена</a></form></div>
<?php else: ?>
<div class="panel table-scroll"><table><thead><tr><th>Дата</th><th>Услуга</th><th>Автомобиль</th><th>Стоимость</th><th>Начислено мастеру</th><th>Действия</th></tr></thead><tbody>
<?php $total=0; $salary=0; foreach ($entries as $w): $total += (float)$w['actual_price']; $salary += (float)$w['actual_price']*(float)$w['salary_percent']/100; ?><tr><td><?= h($w['completed_at']) ?></td><td class="name"><?= h($w['service_name']) ?></td><td><?= h($w['plate_number']) ?></td><td><?= number_format((float)$w['actual_price'],2,',',' ') ?> ₽</td><td><?= number_format((float)$w['actual_price']*(float)$w['salary_percent']/100,2,',',' ') ?> ₽</td><td class="actions"><a href="/works.php?employee_id=<?= $employeeId ?>&action=form&id=<?= (int)$w['id'] ?>">Редактировать</a><a class="link-danger" href="/works.php?employee_id=<?= $employeeId ?>&action=delete&id=<?= (int)$w['id'] ?>">Удалить</a></td></tr><?php endforeach; ?>
<?php if (!$entries): ?><tr><td colspan="6">Выполненных работ пока нет.</td></tr><?php endif; ?></tbody></table></div>
<div class="summary"><span>Выручка: <strong><?= number_format($total,2,',',' ') ?> ₽</strong></span><span>Зарплата: <strong><?= number_format($salary,2,',',' ') ?> ₽</strong></span></div>
<?php endif; ?>
<p><a class="back" href="/index.php">← К списку мастеров</a></p>
<?php render_footer(); ?>
