<?php
/**
 * KPI Manager — Printable evaluation sheet (with logo and signatures)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login();
$id = (int)($_GET['id'] ?? 0);
$ev = load_evaluation($id);
if (!$ev || !can_see_user($u, (int)$ev['user_id'])) {
    exit(t('Évaluation introuvable.', 'Evaluation not found.'));
}
$items = all('SELECT * FROM evaluation_items WHERE evaluation_id = ? ORDER BY sort_order, id', [$id]);
$rating = rating_for($ev['total_score'] !== null ? (float)$ev['total_score'] : null);
$logo = setting('logo', '');
$color = setting('primary_color', '#1d4ed8');
audit('evaluation_printed', $ev['reference']);
?>
<!DOCTYPE html>
<html lang="<?= lang() ?>">
<head>
<meta charset="utf-8"><title><?= e($ev['reference']) ?> — <?= e($ev['first_name'] . ' ' . $ev['last_name']) ?></title>
<meta name="author" content="<?= e(APP_AUTHOR) ?>">
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: "Segoe UI", Arial, sans-serif; color: #0f172a; font-size: 11.5px; margin: 0; }
  .sheet { max-width: 190mm; margin: 0 auto; padding: 12px; }
  header { display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid <?= e($color) ?>; padding-bottom: 10px; margin-bottom: 14px; }
  header img { max-height: 56px; }
  h1 { font-size: 18px; margin: 0; color: <?= e($color) ?>; }
  .muted { color: #64748b; }
  .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 18px; margin-bottom: 14px; }
  .grid div span { display: block; color: #64748b; font-size: 10px; text-transform: uppercase; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
  th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; vertical-align: top; }
  th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; }
  td.n { text-align: right; white-space: nowrap; }
  .total { display: flex; justify-content: flex-end; gap: 16px; align-items: center; margin-bottom: 14px; }
  .pill { background: <?= e($rating['color']) ?>; color: #fff; padding: 6px 14px; border-radius: 20px; font-weight: 700; font-size: 15px; }
  .box { border: 1px solid #cbd5e1; padding: 8px; margin-bottom: 10px; min-height: 30px; }
  .sigs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 18px; }
  .sig { border: 1px solid #cbd5e1; padding: 8px; height: 120px; }
  .sig img { max-height: 62px; max-width: 100%; }
  footer { margin-top: 18px; border-top: 1px solid #e2e8f0; padding-top: 6px; display: flex; justify-content: space-between; font-size: 9.5px; color: #64748b; }
  .noprint { text-align: center; margin: 12px; }
  @media print { .noprint { display: none; } }
</style>
</head>
<body>
<div class="noprint"><button onclick="window.print()" style="padding:8px 18px;font-size:14px;cursor:pointer">🖨️ <?= t('Imprimer / Enregistrer en PDF', 'Print / Save as PDF') ?></button></div>
<div class="sheet">
  <header>
    <div style="display:flex;align-items:center;gap:12px">
      <?php if ($logo && is_file(ROOT_PATH . '/' . $logo)): ?><img src="<?= url($logo) ?>" alt=""><?php endif; ?>
      <div><strong style="font-size:14px"><?= e(setting('company_name', '')) ?></strong><div class="muted"><?= e(setting('company_address', '')) ?></div></div>
    </div>
    <div style="text-align:right"><h1><?= t("FICHE D'ÉVALUATION", 'EVALUATION SHEET') ?></h1><div class="muted"><?= e($ev['reference']) ?> · <?= e(status_label($ev['status'])[0]) ?></div></div>
  </header>
  <div class="grid">
    <div><span><?= t('Collaborateur', 'Employee') ?></span><strong><?= e($ev['first_name'] . ' ' . mb_strtoupper($ev['last_name'])) ?></strong></div>
    <div><span><?= t('Matricule', 'Employee ID') ?></span><?= e($ev['employee_code']) ?></div>
    <div><span><?= t('Poste', 'Position') ?></span><?= e($ev['position_title'] ?? '—') ?></div>
    <div><span><?= t('Entité', 'Unit') ?></span><?= e($ev['entity_name'] ?? '—') ?></div>
    <div><span><?= t('Campagne', 'Campaign') ?></span><?= e($ev['campaign_name']) ?></div>
    <div><span><?= t('Période', 'Period') ?></span><?= fmt_date($ev['start_date']) ?> → <?= fmt_date($ev['end_date']) ?></div>
  </div>
  <table>
    <thead><tr><th>#</th><th>KPI</th><th><?= t('Objectif', 'Target') ?></th><th><?= t('Réalisé', 'Actual') ?></th><th><?= t('Atteinte', 'Achiev.') ?></th><th><?= t('Poids', 'Weight') ?></th><th>Points</th><th><?= t('Commentaire', 'Comment') ?></th></tr></thead>
    <tbody>
    <?php foreach ($items as $i => $it): ?>
      <tr><td><?= $i + 1 ?></td><td><strong><?= e($it['name']) ?></strong></td>
        <td class="n"><?= fmt_num($it['target'], $it['target'] == floor((float)$it['target']) ? 0 : 2) ?> <?= e($it['unit']) ?></td>
        <td class="n"><?= fmt_num($it['actual'], $it['actual'] !== null && $it['actual'] == floor((float)$it['actual']) ? 0 : 2) ?> <?= e($it['unit']) ?></td>
        <td class="n"><?= $it['achievement'] !== null ? fmt_num($it['achievement'], 1) . ' %' : '—' ?></td>
        <td class="n"><?= fmt_num($it['weight'], 0) ?></td><td class="n"><strong><?= fmt_num($it['score'], 1) ?></strong></td>
        <td><?= e($it['comment']) ?><?= $it['manager_note'] ? '<div class="muted">' . t('Manager : ', 'Manager: ') . e($it['manager_note']) . '</div>' : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="total"><span><?= t('Score global', 'Overall score') ?> :</span><span class="pill"><?= $ev['total_score'] !== null ? fmt_num($ev['total_score'], 1) . ' / 100' : '—' ?></span><strong style="color:<?= e($rating['color']) ?>"><?= e($rating['label']) ?></strong></div>
  <div><strong><?= t('Commentaire du collaborateur', "Employee's comment") ?></strong><div class="box"><?= nl2br(e($ev['self_comment'] ?? '')) ?></div></div>
  <div><strong><?= t('Avis du manager', "Manager's opinion") ?></strong><div class="box"><?= nl2br(e($ev['manager_comment'] ?? '')) ?></div></div>
  <?php if ($ev['final_comment']): ?><div><strong><?= t('Validation finale', 'Final validation') ?></strong><div class="box"><?= nl2br(e($ev['final_comment'])) ?></div></div><?php endif; ?>
  <div class="sigs">
    <?php foreach ([
        [t('Le collaborateur', 'Employee'), $ev['first_name'] . ' ' . mb_strtoupper($ev['last_name']), $ev['employee_signature'], $ev['employee_signed_at']],
        [t('Le manager', 'Manager'), $ev['m_first'] ? $ev['m_first'] . ' ' . mb_strtoupper($ev['m_last']) : '', $ev['manager_signature'], $ev['manager_signed_at']],
        [t('La direction', 'Management'), $ev['v_first'] ? $ev['v_first'] . ' ' . mb_strtoupper($ev['v_last']) : '', $ev['validator_signature'], $ev['validated_at']],
    ] as [$r, $n, $s, $at]): ?>
      <div class="sig"><span class="muted"><?= e($r) ?></span><br><strong><?= e($n) ?></strong><br>
        <?php if ($s): ?><img src="<?= e($s) ?>" alt=""><br><span class="muted"><?= t('Signé le', 'Signed on') ?> <?= fmt_date($at, true) ?></span><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
  <footer><span><?= t('Édité le', 'Printed on') ?> <?= date('d/m/Y H:i') ?> · <?= e(APP_NAME) ?></span><span><?= t('Développé par', 'Developed by') ?> <?= e(APP_AUTHOR) ?></span></footer>
</div>
</body>
</html>
