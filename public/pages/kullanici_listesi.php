<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

is_post();
require_role('admin');
$pdo = db();

$per = 25;
$page = max(1, input_int($_GET, 'p', 1));
$st = $pdo->prepare('SELECT COUNT(*) FROM users');
$st->execute();
$pages = max(1, (int)ceil((int)$st->fetchColumn() / $per));
$page = min($page, $pages);
$st = $pdo->prepare("SELECT u.id, u.name, u.email, u.role, u.is_active, u.credit_cents, u.created_at, f.name AS firm_name
                     FROM users u LEFT JOIN firms f ON f.id=u.firm_id
                     ORDER BY u.id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute();
$rows = $st->fetchAll();

page_start(t('users.title'));
?>
<div class="container section">
  <h1><?= e(t('users.title')) ?></h1>
  <?= flashes_html() ?>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th><?= e(t('auth.name')) ?></th><th><?= e(t('auth.email')) ?></th><th><?= e(t('users.role')) ?></th><th><?= e(t('common.firm')) ?></th><th><?= e(t('common.status')) ?></th><th><?= e(t('users.wallet')) ?></th><th><?= e(t('users.created')) ?></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="8"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
        $active = (int)$r['is_active'] === 1; ?>
      <tr>
        <td class="num"><?= e($r['id']) ?></td>
        <td><?= e($r['name']) ?></td>
        <td><?= e($r['email']) ?></td>
        <td><?= e(t('role.' . $r['role'])) ?></td>
        <td><?= e($r['firm_name'] ?? '—') ?></td>
        <td><span class="badge badge-<?= $active ? 'good' : 'off' ?>"><?= e(t($active ? 'common.active' : 'common.passive')) ?></span></td>
        <td class="num"><?= e(money((int)$r['credit_cents'])) ?></td>
        <td class="num"><?= e(fmt_datetime($r['created_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pager_html('kullanici_listesi', [], $page, $pages) ?>
</div>
<?php page_end();
