<?php
require_once __DIR__ . '/../core.php';

$pdo = db();

try {
  $pdo->beginTransaction();

  // Ensure roles (if not created via UI)
  $pdo->exec("INSERT IGNORE INTO roles (name) VALUES ('Manager'),('Director')");

  // Permissions catalog
  $perms = [
    ['types.manage',          'ტიპების & ფლოუების მართვა'],
    ['requests.submit',       'განაცხადის შექმნა'],
    ['requests.view.mine',    'ჩემი განაცხადების ნახვა'],
    ['approvals.view',        'დამტკიცებების პანელის ნახვა'],
    ['approvals.review.manager',  'მენეჯერის დამტკიცება/უარყოფა'],
    ['approvals.review.director', 'დირექტორის დამტკიცება/უარყოფა'],
    ['approvals.review.hr',       'HR დამტკიცება/უარყოფა'],
    ['requests.export.pdf',   'HR ბეჭდვა/ექსპორტი'],
  ];
  $insP = $pdo->prepare("INSERT IGNORE INTO permissions (code,label) VALUES (?,?)");
  foreach ($perms as [$c,$l]) $insP->execute([$c,$l]);

  // Map perms
  $pm = [];
  foreach ($pdo->query("SELECT id,code FROM permissions") as $r) $pm[$r['code']] = (int)$r['id'];

  // Roles map
  $rm = [];
  foreach ($pdo->query("SELECT id,name FROM roles") as $r) $rm[$r['name']] = (int)$r['id'];

  // Grants
  $grant = function(string $role, array $codes) use ($pdo,$rm,$pm) {
    if (!isset($rm[$role])) return;
    $rid = $rm[$role];
    $pdo->prepare("DELETE FROM role_permissions WHERE role_id=?")->execute([$rid]);
    $ins = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (?,?)");
    foreach ($codes as $code) if (isset($pm[$code])) $ins->execute([$rid,$pm[$code]]);
  };

  // Defaults
  // Admin has '*'
  $grant('Moderator', [
    'view.dashboard','types.manage','approvals.view','requests.view.mine'
  ]);
  $grant('Employee', [
    'view.dashboard','requests.submit','requests.view.mine'
  ]);
  $grant('Manager', [
    'view.dashboard','approvals.view','approvals.review.manager'
  ]);
  $grant('Director', [
    'view.dashboard','approvals.view','approvals.review.director'
  ]);
  $grant('HR', [
    'view.dashboard','approvals.view','approvals.review.hr','requests.export.pdf'
  ]);

  // Demo types (optional)
  $pdo->exec("INSERT IGNORE INTO types (code,name) VALUES
    ('vacation','შვებულება'),
    ('lateness','დაგვიანება')
  ");

  // Demo flows (if not exist)
  $getType = $pdo->prepare("SELECT id FROM types WHERE code=?");
  $getType->execute(['vacation']); $vac = $getType->fetchColumn();
  if ($vac) {
    $cnt = $pdo->query("SELECT COUNT(*) FROM type_flow_steps WHERE type_id=".(int)$vac)->fetchColumn();
    if ((int)$cnt===0) {
      $ins = $pdo->prepare("INSERT INTO type_flow_steps (type_id,step_order,approver_role) VALUES (?,?,?)");
      $ins->execute([$vac,1,'Manager']);
      $ins->execute([$vac,2,'Director']);
      $ins->execute([$vac,3,'HR']);
    }
  }
  $pdo->commit();
  echo "Phase 3 seed OK.\n";
} catch (Throwable $e) {
  $pdo->rollBack();
  http_response_code(500);
  echo "Seed error: ".$e->getMessage();
}
