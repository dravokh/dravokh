<?php
login_required();
if (!can('types.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }
$pdo = db();

/* Add type */
if (is_post() && ($_POST['__action'] ?? '') === 'add_type') {
  $code = trim($_POST['code'] ?? '');
  $name = trim($_POST['name'] ?? '');
  if ($code!=='' && $name!=='') {
    try {
      $st = $pdo->prepare("INSERT INTO types (code,name,active) VALUES (?,?,1)");
      $st->execute([$code,$name]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ტიპი დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

/* Save flow */
if (is_post() && ($_POST['__action'] ?? '') === 'save_flow') {
  $type_id = (int)($_POST['type_id'] ?? 0);
  $step_role = $_POST['step_role'] ?? []; // array by order
  $require_comment = $_POST['require_comment'] ?? []; // step index => '1'

  if ($type_id>0) {
    $pdo->beginTransaction();
    try {
      $pdo->prepare("DELETE FROM type_flow_steps WHERE type_id=?")->execute([$type_id]);
      $ins = $pdo->prepare("INSERT INTO type_flow_steps (type_id,step_order,approver_role,require_comment) VALUES (?,?,?,?)");
      $order = 1;
      foreach ($step_role as $i => $roleName) {
        $roleName = trim($roleName);
        if ($roleName==='') continue;
        $ins->execute([$type_id,$order,$roleName, isset($require_comment[$i])?1:0 ]);
        $order++;
      }
      $pdo->commit();
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ფლოუ შენახულია.</div>";
    } catch (Throwable $e) {
      $pdo->rollBack();
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

$types = $pdo->query("SELECT id,code,name,active FROM types ORDER BY id DESC")->fetchAll();
$roles = $pdo->query("SELECT name FROM roles ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

$selected = isset($_GET['tid']) ? (int)$_GET['tid'] : (isset($types[0]['id'])?(int)$types[0]['id']:0);
$flow = [];
if ($selected) {
  $st = $pdo->prepare("SELECT id,step_order,approver_role,require_comment FROM type_flow_steps WHERE type_id=? ORDER BY step_order");
  $st->execute([$selected]);
  $flow = $st->fetchAll();
}
?>
<h2>ტიპები & ფლოუ</h2>

<div class="card" style="margin-bottom:12px">
  <form method="post" style="display:grid; grid-template-columns:1fr 1fr auto; gap:8px; align-items:end;">
    <input type="hidden" name="__action" value="add_type">
    <div><label>კოდი</label><input name="code" placeholder="vacation" required></div>
    <div><label>სახელი</label><input name="name" placeholder="შვებულება" required></div>
    <button type="submit">დამატება</button>
  </form>
</div>

<form method="get" style="margin-bottom:12px">
  <input type="hidden" name="page" value="types">
  <label>აირჩიე ტიპი</label>
  <select name="tid" onchange="this.form.submit()">
    <?php foreach ($types as $t): ?>
      <option value="<?=$t['id']?>" <?=$selected===$t['id']?'selected':''?>>
        <?=htmlspecialchars($t['name'])?> (<?=htmlspecialchars($t['code'])?>)
      </option>
    <?php endforeach; ?>
  </select>
</form>

<?php if ($selected): ?>
  <form method="post">
    <input type="hidden" name="__action" value="save_flow">
    <input type="hidden" name="type_id" value="<?=$selected?>">
    <h3>ფლოუ (ნაბიჯები)</h3>
    <div id="steps" style="display:grid; gap:8px">
      <?php
        $rows = max( count($flow), 3 );
        for ($i=0; $i<$rows; $i++):
          $role = $flow[$i]['approver_role'] ?? '';
          $reqC = !empty($flow[$i]['require_comment']);
      ?>
      <div class="card" style="display:flex; gap:10px; align-items:center">
        <div style="width:40px"><b><?=$i+1?>.</b></div>
        <div style="flex:1">
          <label>Approver Role</label>
          <select name="step_role[<?=$i?>]">
            <option value="">(not set)</option>
            <?php foreach ($roles as $r): ?>
              <option value="<?=$r?>" <?=$role===$r?'selected':''?>><?=$r?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <label style="display:flex; gap:6px; align-items:center">
          <input type="checkbox" name="require_comment[<?=$i?>]" value="1" <?=$reqC?'checked':''?>>
          მოთხოვნა კომენტარზე
        </label>
      </div>
      <?php endfor; ?>
    </div>
    <button type="submit">შენახვა</button>
  </form>
<?php endif; ?>
