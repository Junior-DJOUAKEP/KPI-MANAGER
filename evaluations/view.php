<?php
/**
 * KPI Manager — Evaluation detail, manager review and final validation
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login();
$id = (int)($_GET['id'] ?? 0);
$ev = load_evaluation($id);
if (!$ev || !can_see_user($u, (int)$ev['user_id'])) {
    flash('danger', t('Évaluation introuvable.', 'Evaluation not found.'));
    redirect('dashboard.php');
}
$levels = (int)setting('validation_levels', '2');
$canReview = $ev['status'] === 'submitted' && is_reviewer($u, $ev);
$canValidate = $ev['status'] === 'manager_approved' && $levels >= 2 && is_validator($u, $ev);
$canReopen = $ev['status'] === 'validated' && in_array($u['role'], ['superadmin', 'admin'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $comment = trim((string)($_POST['comment'] ?? ''));
    $sig = (string)($_POST['signature'] ?? '');
    $who = full_name($u);
    $employee = (int)$ev['user_id'];

    if ($canReview && in_array($action, ['approve', 'return'], true)) {
        // Manager can adjust qualitative ratings and add notes
        foreach (all('SELECT * FROM evaluation_items WHERE evaluation_id = ?', [$id]) as $it) {
            $note = trim((string)($_POST['note'][$it['id']] ?? ''));
            $fields = ['manager_note' => $note ?: null];
            if ($it['measure_type'] === 'qualitative' && isset($_POST['rating'][$it['id']]) && $_POST['rating'][$it['id']] !== '') {
                $inputs = ['value' => max(1, min(5, (int)$_POST['rating'][$it['id']]))];
                [$actual, $ach, $score] = compute_item($it, $inputs);
                q('UPDATE evaluation_items SET inputs = ?, actual = ?, achievement = ?, score = ? WHERE id = ?', [json_encode($inputs), $actual, $ach, $score, $it['id']]);
            }
            q('UPDATE evaluation_items SET manager_note = ? WHERE id = ?', [$fields['manager_note'], $it['id']]);
        }
        recompute_evaluation($id);
        if ($action === 'return') {
            if ($comment === '') { flash('danger', t('Indiquez au collaborateur ce qu\'il doit corriger.', 'Tell the employee what to correct.')); redirect('evaluations/view.php?id=' . $id); }
            q("UPDATE evaluations SET status = 'returned', manager_comment = ?, employee_signature = NULL, employee_signed_at = NULL WHERE id = ?", [$comment, $id]);
            log_evaluation($id, 'returned', $comment);
            notify($employee, sprintf(t('Votre évaluation (%s) vous a été renvoyée pour correction.', 'Your evaluation (%s) was returned for correction.'), $ev['campaign_name']), 'evaluations/fill.php?id=' . $id);
            audit('evaluation_returned', $ev['reference']);
            flash('success', t('Évaluation renvoyée au collaborateur.', 'Evaluation returned to the employee.'));
        } else {
            if (!valid_signature($sig)) { flash('danger', t('Signez avant d\'approuver.', 'Sign before approving.')); redirect('evaluations/view.php?id=' . $id); }
            $final = $levels < 2;
            if ($final) {
                q("UPDATE evaluations SET status = 'validated', manager_comment = ?, manager_signature = ?, manager_signed_at = NOW(), validator_id = ?, validated_at = NOW() WHERE id = ?", [$comment ?: null, $sig, $u['id'], $id]);
            } else {
                q("UPDATE evaluations SET status = 'manager_approved', manager_comment = ?, manager_signature = ?, manager_signed_at = NOW() WHERE id = ?", [$comment ?: null, $sig, $id]);
            }
            log_evaluation($id, $final ? 'validated' : 'approved', $comment);
            audit('evaluation_approved', $ev['reference']);
            if ($final) {
                notify($employee, sprintf(t('Votre évaluation (%s) a été validée.', 'Your evaluation (%s) has been validated.'), $ev['campaign_name']), 'evaluations/view.php?id=' . $id);
            } else {
                foreach (validators() as $vu) {
                    if ((int)$vu['id'] !== (int)$u['id']) notify((int)$vu['id'], sprintf(t('Validation finale attendue : %s (%s)', 'Final validation pending: %s (%s)'), $ev['first_name'] . ' ' . mb_strtoupper($ev['last_name']), $ev['campaign_name']), 'evaluations/view.php?id=' . $id);
                }
                notify($employee, sprintf(t('Votre évaluation (%s) a été approuvée par votre manager.', 'Your evaluation (%s) was approved by your manager.'), $ev['campaign_name']), 'evaluations/view.php?id=' . $id);
            }
            flash('success', $final ? t('Évaluation validée.', 'Evaluation validated.') : t('Évaluation approuvée et transmise pour validation finale.', 'Evaluation approved and sent for final validation.'));
        }
    } elseif ($canValidate && in_array($action, ['validate', 'return_manager'], true)) {
        if ($action === 'return_manager') {
            if ($comment === '') { flash('danger', t('Indiquez le motif du renvoi.', 'Give the reason for returning it.')); redirect('evaluations/view.php?id=' . $id); }
            q("UPDATE evaluations SET status = 'returned', final_comment = ?, manager_signature = NULL, manager_signed_at = NULL, employee_signature = NULL, employee_signed_at = NULL WHERE id = ?", [$comment, $id]);
            log_evaluation($id, 'returned', $comment);
            notify($employee, sprintf(t('Votre évaluation (%s) vous a été renvoyée pour correction.', 'Your evaluation (%s) was returned for correction.'), $ev['campaign_name']), 'evaluations/fill.php?id=' . $id);
            if ($ev['manager_id']) notify((int)$ev['manager_id'], sprintf(t('Évaluation de %s renvoyée par la direction.', 'Evaluation of %s returned by management.'), $ev['first_name'] . ' ' . mb_strtoupper($ev['last_name'])), 'evaluations/view.php?id=' . $id);
            flash('success', t('Évaluation renvoyée.', 'Evaluation returned.'));
        } else {
            if (!valid_signature($sig)) { flash('danger', t('Signez avant de valider.', 'Sign before validating.')); redirect('evaluations/view.php?id=' . $id); }
            q("UPDATE evaluations SET status = 'validated', final_comment = ?, validator_id = ?, validator_signature = ?, validated_at = NOW() WHERE id = ?", [$comment ?: null, $u['id'], $sig, $id]);
            log_evaluation($id, 'validated', $comment);
            audit('evaluation_validated', $ev['reference']);
            notify($employee, sprintf(t('Votre évaluation (%s) a été validée.', 'Your evaluation (%s) has been validated.'), $ev['campaign_name']), 'evaluations/view.php?id=' . $id);
            flash('success', t('Évaluation validée.', 'Evaluation validated.'));
        }
    } elseif ($canReopen && $action === 'reopen') {
        q("UPDATE evaluations SET status = 'draft', employee_signature = NULL, employee_signed_at = NULL, manager_signature = NULL, manager_signed_at = NULL, validator_signature = NULL, validator_id = NULL, validated_at = NULL WHERE id = ?", [$id]);
        log_evaluation($id, 'reopened', $comment);
        audit('evaluation_reopened', $ev['reference']);
        notify($employee, sprintf(t('Votre évaluation (%s) a été rouverte.', 'Your evaluation (%s) was reopened.'), $ev['campaign_name']), 'evaluations/fill.php?id=' . $id);
        flash('success', t('Évaluation rouverte.', 'Evaluation reopened.'));
    }
    redirect('evaluations/view.php?id=' . $id);
}

$items = all('SELECT * FROM evaluation_items WHERE evaluation_id = ? ORDER BY sort_order, id', [$id]);
$evidences = [];
foreach (all('SELECT * FROM evidences WHERE evaluation_id = ? ORDER BY id', [$id]) as $f) $evidences[$f['evaluation_item_id']][] = $f;
$history = all('SELECT h.*, u.first_name, u.last_name FROM evaluation_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.evaluation_id = ? ORDER BY h.id', [$id]);
$rating = rating_for($ev['total_score'] !== null ? (float)$ev['total_score'] : null);
$savedSig = val('SELECT signature FROM users WHERE id = ?', [$u['id']]);
$pageTitle = $ev['first_name'] . ' ' . mb_strtoupper($ev['last_name']) . ' — ' . $ev['campaign_name'];
$activeNav = (int)$ev['user_id'] === (int)$u['id'] ? 'my' : ($canReview || $canValidate ? 'review' : 'evaluations');
include ROOT_PATH . '/includes/header.php';
?>
<div class="page-actions no-print">
  <div class="d-flex align-items-center gap-2"><?= status_badge($ev['status']) ?><span class="text-muted small"><?= e($ev['reference']) ?></span></div>
  <div class="d-flex gap-2">
    <?php if ((int)$ev['user_id'] === (int)$u['id'] && in_array($ev['status'], ['draft', 'returned'], true) && $ev['campaign_status'] === 'open'): ?>
      <a class="btn btn-primary btn-sm" href="fill.php?id=<?= $id ?>"><i class="bi bi-pencil-square"></i> <?= t('Remplir', 'Fill in') ?></a>
    <?php endif; ?>
    <a class="btn btn-light btn-sm" href="print.php?id=<?= $id ?>" target="_blank"><i class="bi bi-printer"></i> <?= t('Fiche imprimable', 'Printable sheet') ?></a>
  </div>
</div>

<div class="row g-4">
  <div class="col-xl-8">
    <div class="card mb-4"><div class="card-body d-flex flex-wrap gap-4 align-items-center">
      <div class="avatar" style="width:52px;height:52px;font-size:1.1rem"><?= e(mb_strtoupper(mb_substr($ev['first_name'], 0, 1) . mb_substr($ev['last_name'], 0, 1))) ?></div>
      <div class="flex-grow-1"><div class="fw-bold fs-5"><?= e($ev['first_name'] . ' ' . mb_strtoupper($ev['last_name'])) ?></div>
        <div class="text-muted small"><?= e(($ev['position_title'] ?? '') . ' · ' . ($ev['entity_name'] ?? '')) ?> · <?= e($ev['employee_code']) ?></div>
        <div class="text-muted small"><?= e($ev['template_name']) ?> · <?= fmt_date($ev['start_date']) ?> → <?= fmt_date($ev['end_date']) ?></div></div>
      <div class="text-center"><div class="small text-muted"><?= t('Score global', 'Overall score') ?></div>
        <div class="score-pill fs-5 px-3" style="background:<?= e($rating['color']) ?>"><?= $ev['total_score'] !== null ? fmt_num($ev['total_score'], 1) : '—' ?></div>
        <div class="small fw-semibold mt-1" style="color:<?= e($rating['color']) ?>"><?= e($rating['label']) ?></div></div>
    </div></div>

    <form method="post" id="reviewForm">
    <?= csrf_field() ?>
    <div class="card mb-4">
      <div class="card-header"><?= t('Indicateurs', 'Indicators') ?></div>
      <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>KPI</th><th class="text-end"><?= t('Objectif', 'Target') ?></th><th class="text-end"><?= t('Réalisé', 'Actual') ?></th><th class="text-end"><?= t('Atteinte', 'Achievement') ?></th><th class="text-end"><?= t('Poids', 'Weight') ?></th><th class="text-end">Points</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): $in = json_decode((string)$it['inputs'], true) ?: []; $ach = $it['achievement'] !== null ? (float)$it['achievement'] : null; ?>
          <tr>
            <td style="min-width:200px">
              <div class="fw-semibold"><?= e($it['name']) ?></div>
              <?php if ($it['measure_type'] === 'formula' && $in): ?><div class="small text-muted"><?php foreach (parse_variables($it['variables']) as $c => $l) echo e($l) . ' : ' . fmt_num($in[$c] ?? null, 0) . ' · '; ?><code><?= e($it['formula']) ?></code></div><?php endif; ?>
              <?php if ($it['comment']): ?><div class="small"><i class="bi bi-chat-left-text text-muted"></i> <?= e($it['comment']) ?></div><?php endif; ?>
              <?php foreach ($evidences[$it['id']] ?? [] as $f): ?><a class="badge text-bg-light border fw-normal text-decoration-none me-1" href="evidence.php?id=<?= $f['id'] ?>"><i class="bi bi-paperclip"></i> <?= e($f['original_name']) ?></a><?php endforeach; ?>
              <?php if ($canReview): ?>
                <input class="form-control form-control-sm mt-2" name="note[<?= $it['id'] ?>]" placeholder="<?= e(t('Note du manager (facultatif)', 'Manager note (optional)')) ?>" value="<?= e($it['manager_note']) ?>">
              <?php elseif ($it['manager_note']): ?><div class="small text-primary"><i class="bi bi-person-check"></i> <?= e($it['manager_note']) ?></div><?php endif; ?>
            </td>
            <td class="text-end text-nowrap"><?= fmt_num($it['target'], $it['target'] == floor((float)$it['target']) ? 0 : 2) ?> <small class="text-muted"><?= e($it['unit']) ?></small><div class="small text-muted"><?= $it['direction'] === 'lower' ? '↓' : '↑' ?></div></td>
            <td class="text-end text-nowrap">
              <?php if ($canReview && $it['measure_type'] === 'qualitative'): ?>
                <select class="form-select form-select-sm d-inline-block w-auto" name="rating[<?= $it['id'] ?>]"><?php for ($k = 1; $k <= 5; $k++): ?><option value="<?= $k ?>" <?= (string)($in['value'] ?? '') === (string)$k ? 'selected' : '' ?>><?= $k ?></option><?php endfor; ?></select>
              <?php else: ?><?= fmt_num($it['actual'], $it['actual'] !== null && $it['actual'] == floor((float)$it['actual']) ? 0 : 2) ?> <small class="text-muted"><?= e($it['unit']) ?></small><?php endif; ?>
            </td>
            <td class="text-end" style="min-width:96px"><?= $ach !== null ? fmt_num($ach, 1) . ' %' : '—' ?>
              <?php if ($ach !== null): ?><div class="progress mt-1"><div class="progress-bar" style="width:<?= min(100, $ach) ?>%;background:<?= $ach >= 100 ? '#16a34a' : ($ach >= 75 ? '#ca8a04' : '#dc2626') ?>"></div></div><?php endif; ?></td>
            <td class="text-end"><?= fmt_num($it['weight'], 0) ?></td>
            <td class="text-end fw-semibold"><?= fmt_num($it['score'], 1) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <div class="card mb-4"><div class="card-body">
      <h3 class="h6"><?= t('Commentaires', 'Comments') ?></h3>
      <dl class="mb-0">
        <dt class="small text-muted"><?= t('Collaborateur', 'Employee') ?></dt><dd><?= $ev['self_comment'] ? nl2br(e($ev['self_comment'])) : '—' ?></dd>
        <dt class="small text-muted"><?= t('Manager', 'Manager') ?></dt><dd><?= $ev['manager_comment'] ? nl2br(e($ev['manager_comment'])) : '—' ?></dd>
        <dt class="small text-muted"><?= t('Validation finale', 'Final validation') ?></dt><dd class="mb-0"><?= $ev['final_comment'] ? nl2br(e($ev['final_comment'])) : '—' ?></dd>
      </dl>
    </div></div>

    <?php if ($canReview || $canValidate || $canReopen): ?>
    <div class="card border-primary mb-4 no-print">
      <div class="card-header bg-primary-subtle"><i class="bi bi-check2-square me-1"></i>
        <?= $canReview ? t('Votre décision (manager)', 'Your decision (manager)') : ($canValidate ? t('Validation finale', 'Final validation') : t('Administration', 'Administration')) ?></div>
      <div class="card-body">
        <label class="form-label"><?= t('Commentaire', 'Comment') ?></label>
        <textarea class="form-control mb-3" name="comment" rows="3" maxlength="3000" placeholder="<?= e($canReopen ? t('Motif de la réouverture', 'Reason for reopening') : t('Obligatoire en cas de renvoi', 'Required when returning')) ?>"></textarea>
        <?php if (!$canReopen): ?>
        <label class="form-label"><?= t('Signature', 'Signature') ?> <small class="text-muted fw-normal">(<?= t('obligatoire pour approuver', 'required to approve') ?>)</small></label>
        <input type="hidden" name="signature">
        <div class="sig-wrap mb-2" data-target="signature" style="max-width:520px"><canvas></canvas><div class="sig-hint"><?= t('Signez ici', 'Sign here') ?></div></div>
        <div class="d-flex gap-2 mb-3">
          <button type="button" class="btn btn-sm btn-light" data-clear="signature"><i class="bi bi-eraser"></i> <?= t('Effacer', 'Clear') ?></button>
          <?php if ($savedSig): ?><button type="button" class="btn btn-sm btn-outline-primary" data-use-saved="signature" data-src="<?= e($savedSig) ?>"><i class="bi bi-pen"></i> <?= t('Ma signature', 'My signature') ?></button><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2">
          <?php if ($canReview): ?>
            <button class="btn btn-success" name="action" value="approve"><i class="bi bi-check-lg"></i> <?= $levels < 2 ? t('Signer et valider', 'Sign and validate') : t('Signer et approuver', 'Sign and approve') ?></button>
            <button class="btn btn-outline-warning" name="action" value="return" data-confirm="<?= e(t('Renvoyer l\'évaluation au collaborateur ?', 'Return the evaluation to the employee?')) ?>"><i class="bi bi-arrow-return-left"></i> <?= t('Renvoyer pour correction', 'Return for correction') ?></button>
          <?php elseif ($canValidate): ?>
            <button class="btn btn-success" name="action" value="validate"><i class="bi bi-patch-check"></i> <?= t('Signer et valider', 'Sign and validate') ?></button>
            <button class="btn btn-outline-warning" name="action" value="return_manager" data-confirm="<?= e(t('Renvoyer l\'évaluation pour correction ?', 'Return the evaluation for correction?')) ?>"><i class="bi bi-arrow-return-left"></i> <?= t('Renvoyer', 'Return') ?></button>
          <?php else: ?>
            <button class="btn btn-outline-danger" name="action" value="reopen" data-confirm="<?= e(t('Rouvrir cette évaluation validée ? Les signatures seront effacées.', 'Reopen this validated evaluation? Signatures will be cleared.')) ?>"><i class="bi bi-unlock"></i> <?= t('Rouvrir', 'Reopen') ?></button>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
    </form>
  </div>

  <div class="col-xl-4">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-pen me-1"></i><?= t('Signatures', 'Signatures') ?></div>
      <ul class="list-group list-group-flush">
        <?php foreach ([
            [t('Collaborateur', 'Employee'), $ev['first_name'] . ' ' . mb_strtoupper($ev['last_name']), $ev['employee_signature'], $ev['employee_signed_at']],
            [t('Manager', 'Manager'), $ev['m_first'] ? $ev['m_first'] . ' ' . mb_strtoupper($ev['m_last']) : '—', $ev['manager_signature'], $ev['manager_signed_at']],
            [t('Validation finale', 'Final validation'), $ev['v_first'] ? $ev['v_first'] . ' ' . mb_strtoupper($ev['v_last']) : '—', $ev['validator_signature'], $ev['validated_at']],
        ] as [$role, $name, $sigImg, $at]): if ($role === t('Validation finale', 'Final validation') && $levels < 2 && !$sigImg) continue; ?>
          <li class="list-group-item">
            <div class="d-flex justify-content-between small"><span class="text-muted"><?= e($role) ?></span><span><?= $at ? fmt_date($at, true) : '' ?></span></div>
            <div class="fw-semibold small"><?= e($name) ?></div>
            <?php if ($sigImg): ?><img class="sig-img mt-1" src="<?= e($sigImg) ?>" alt=""><?php else: ?><div class="text-muted small fst-italic"><?= t('En attente', 'Pending') ?></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul></div>
    <div class="card"><div class="card-header"><i class="bi bi-clock-history me-1"></i><?= t('Historique', 'History') ?></div>
      <div class="card-body"><ul class="timeline">
        <?php foreach ($history as $h): ?>
          <li><div class="small fw-semibold"><?= e(history_label($h['action'])) ?></div>
            <div class="small text-muted"><?= fmt_date($h['created_at'], true) ?><?= $h['first_name'] ? ' · ' . e($h['first_name'] . ' ' . $h['last_name']) : '' ?></div>
            <?php if ($h['comment']): ?><div class="small">« <?= e($h['comment']) ?> »</div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul></div></div>
  </div>
</div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
