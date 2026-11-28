<?php
declare(strict_types=1);
/** @var array $user */

apply_purge();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $filter = (string) ($_POST['filter'] ?? '');
    $back = 'admin/bewerbungen' . ($filter !== '' && isset(APPLY_STATES[$filter]) ? '?status=' . $filter : '');
    $row = q('SELECT id, game_name FROM applications WHERE id = ?', [$id])->fetch();
    if (!$row) {
        flash('error', 'Diese Bewerbung gibt es nicht mehr.');
        redirect($back);
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'update') {
        $status = (string) ($_POST['status'] ?? 'new');
        $status = isset(APPLY_STATES[$status]) ? $status : 'new';
        $note = mb_substr(trim(str_replace("\r\n", "\n", (string) ($_POST['note'] ?? ''))), 0, 2000);
        q('UPDATE applications SET status = ?, note = ?, handled_by = ?, handled_at = ? WHERE id = ?', [$status, $note !== '' ? $note : null, (int) $user['id'], now(), $id]);
        flash('success', 'Bewerbung von ' . $row['game_name'] . ' gespeichert.');
        redirect($back . '#b' . $id);
    }
    if ($action === 'delete') {
        q('DELETE FROM applications WHERE id = ?', [$id]);
        flash('success', 'Bewerbung von ' . $row['game_name'] . ' endgültig gelöscht.');
        redirect($back);
    }
    redirect($back);
}

$filter = (string) ($_GET['status'] ?? '');
$filter = isset(APPLY_STATES[$filter]) ? $filter : '';
$counts = q('SELECT status, COUNT(*) FROM applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$apps = $filter !== ''
    ? q('SELECT a.*, u.nickname AS handler FROM applications a LEFT JOIN users u ON u.id = a.handled_by WHERE a.status = ? ORDER BY a.created_at DESC', [$filter])->fetchAll()
    : q('SELECT a.*, u.nickname AS handler FROM applications a LEFT JOIN users u ON u.id = a.handled_by ORDER BY (a.status = \'new\') DESC, a.created_at DESC')->fetchAll();
$confirmDelete = (int) ($_GET['loeschen'] ?? 0);
$cfg = apply_config();

render('applications', compact('user', 'apps', 'counts', 'filter', 'confirmDelete', 'cfg') + [
    'title' => 'Bewerbungen', 'nav' => 'bewerbungen', 'canManage' => can($user, 'apply.manage'),
]);
