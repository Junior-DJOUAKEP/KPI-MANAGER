<?php
/**
 * KPI Manager — Fill in an evaluation (employee self-assessment)
 * Results entry, evidence upload, live scoring, electronic signature and submission.
 *
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login();
$id = (int)($_GET['id'] ?? 0);
$ev = load_evaluation($id);
if (!$ev || (int)$ev['user_id'] !== (int)$u['id']) {
    flash('danger', t('Évaluation introuvable.', 'Evaluation not found.'));
    redirect('evaluations/my.php');
}
if (!in_array($ev['status'], ['draft', 'returned'], true) || $ev['campaign_status'] !== 'open') {
    redirect('evaluations/view.php?id=' . $id);
}
$items = all('SELECT * FROM evaluation_items WHERE evaluation_id = ? ORDER BY sort_order, id', [$id]);
$maxMb = (int)(setting('evidence_max_mb', '10') ?: 10);
$allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'webp', 'txt', 'zip'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    db()->beginTransaction();
    foreach ($items as $it) {
        $iid = (int)$it['id'];
        $inputs = [];
        if ($it['measure_type'] === 'formula') {
            foreach (array_keys(parse_variables($it['variables'])) as $code) {
                $raw = str_replace([' ', ','], ['', '.'], (string)($_POST['in'][$iid][$code] ?? ''));
                $inputs[$code] = $raw === '' ? '' : $raw;
            }
        } else {
            $raw = str_replace([' ', ','], ['', '.'], (string)($_POST['in'][$iid]['value'] ?? ''));
            $inputs['value'] = $raw;
        }
        foreach ($inputs as $k => $vv) {
            if ($vv !== '' && !is_numeric($vv)) {
                $errors[] = sprintf(t('« %s » : valeur non numérique.', '"%s": not a number.'), $it['name']);
                $inputs[$k] = '';
            }
        }
        [$actual, $ach, $score] = compute_item($it, $inputs);
        $comment = trim((string)($_POST['comment'][$iid] ?? ''));
        q('UPDATE evaluation_items SET inputs = ?, actual = ?, achievement = ?, score = ?, comment = ? WHERE id = ? AND evaluation_id = ?',
          [json_encode($inputs), $actual, $ach, $score, $comment ?: null, $iid, $id]);

        // Evidence upload
        if (!empty($_FILES['evidence']['name'][$iid])) {
            foreach ((array)$_FILES['evidence']['name'][$iid] as $k => $name) {
                $err = $_FILES['evidence']['error'][$iid][$k];
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                $tmp = $_FILES['evidence']['tmp_name'][$iid][$k];
                $size = (int)$_FILES['evidence']['size'][$iid][$k];
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if ($err !== UPLOAD_ERR_OK) { $errors[] = sprintf(t('Fichier « %s » : échec de l\'envoi.', 'File "%s": upload failed.'), $name); continue; }
                if (!in_array($ext, $allowedExt, true)) { $errors[] = sprintf(t('Fichier « %s » : format non autorisé.', 'File "%s": format not allowed.'), $name); continue; }
                if ($size > $maxMb * 1024 * 1024) { $errors[] = sprintf(t('Fichier « %s » : dépasse %d Mo.', 'File "%s": exceeds %d MB.'), $name, $maxMb); continue; }
                $mime = function_exists('mime_content_type') ? (mime_content_type($tmp) ?: '') : '';
                if (str_contains($mime, 'php') || str_contains($mime, 'x-sh')) { $errors[] = sprintf(t('Fichier « %s » refusé.', 'File "%s" rejected.'), $name); continue; }
                $stored = bin2hex(random_bytes(16)) . '.' . $ext;
                if (!is_dir(UPLOAD_PATH)) mkdir(UPLOAD_PATH, 0755, true);
                if (move_uploaded_file($tmp, UPLOAD_PATH . $stored)) {
                    q('INSERT INTO evidences (evaluation_id, evaluation_item_id, stored_name, original_name, mime, size, uploaded_by) VALUES (?,?,?,?,?,?,?)',
                      [$id, $iid, $stored, mb_substr(basename($name), 0, 250), $mime, $size, $u['id']]);
                }
            }
        }
    }
    q('UPDATE evaluations SET self_comment = ? WHERE id = ?', [trim((string)($_POST['self_comment'] ?? '')) ?: null, $id]);
    $total = recompute_evaluation($id);
    db()->commit();

    if (($_POST['action'] ?? 'save') === 'submit') {
        $items = all('SELECT ei.*, (SELECT COUNT(*) FROM evidences ev WHERE ev.evaluation_item_id = ei.id) AS nb_ev FROM evaluation_items ei WHERE evaluation_id = ?', [$id]);
        foreach ($items as $it) {
            if ($it['score'] === null) $errors[] = sprintf(t('« %s » : résultat manquant.', '"%s": result missing.'), $it['name']);
            if ($it['requires_evidence'] && !$it['nb_ev']) $errors[] = sprintf(t('« %s » : pièce justificative obligatoire.', '"%s": supporting document required.'), $it['name']);
        }
        $sig = (string)($_POST['signature'] ?? '');
        if (!valid_signature($sig)) $errors[] = t('Signez votre évaluation avant de la soumettre.', 'Sign your evaluation before submitting it.');
        if (!$errors) {
            $levels = (int)setting('validation_levels', '2');
            $hasManager = !empty($ev['manager_id']);
            $newStatus = $hasManager ? 'submitted' : 'manager_approved';
            q('UPDATE evaluations SET status = ?, employee_signature = ?, employee_signed_at = NOW(), submitted_at = NOW() WHERE id = ?', [$newStatus, $sig, $id]);
            log_evaluation($id, 'submitted');
            audit('evaluation_submitted', $ev['reference']);
            $who = full_name($u);
            if ($hasManager) {
                notify((int)$ev['manager_id'], sprintf(t('Nouvelle évaluation à valider : %s (%s)', 'New evaluation to review: %s (%s)'), $who, $ev['campaign_name']), 'evaluations/view.php?id=' . $id);
            } else {
                foreach (validators() as $vu) notify((int)$vu['id'], sprintf(t('Évaluation à valider : %s (%s)', 'Evaluation to validate: %s (%s)'), $who, $ev['campaign_name']), 'evaluations/view.php?id=' . $id);
            }
            flash('success', t('Évaluation signée et soumise. Votre manager a été notifié.', 'Evaluation signed and submitted. Your manager has been notified.'));
            redirect('evaluations/view.php?id=' . $id);
        }
    } else {
        log_evaluation($id, 'saved');
    }
    foreach ($errors as $er) flash('danger', $er);
    if (!$errors) flash('success', t('Brouillon enregistré.', 'Draft saved.'));
    redirect('evaluations/fill.php?id=' . $id);
}

$evidences = [];
foreach (all('SELECT * FROM evidences WHERE evaluation_id = ? ORDER BY id', [$id]) as $f) $evidences[$f['evaluation_item_id']][] = $f;
$lastReturn = $ev['status'] === 'returned' ? one("SELECT h.*, u.first_name, u.last_name FROM evaluation_history h LEFT JOIN users u ON u.id = h.user_id WHERE evaluation_id = ? AND action = 'returned' ORDER BY id DESC LIMIT 1", [$id]) : null;
$savedSig = val('SELECT signature FROM users WHERE id = ?', [$u['id']]);
$pageTitle = t('Mon évaluation', 'My evaluation') . ' — ' . $ev['campaign_name'];
$activeNav = 'my';
include ROOT_PATH . '/includes/header.php';
?>
<script>window.KPI_CAP = <?= (float)(setting('achievement_cap', '120') ?: 120) ?>;</script>
<?php if ($lastReturn): ?>
  <div class="alert alert-warning"><strong><i class="bi bi-arrow-return-left me-1"></i><?= t('Renvoyée pour correction par', 'Returned for correction by') ?> <?= e(trim($lastReturn['first_name'] . ' ' . $lastReturn['last_name'])) ?> :</strong> <?= e($lastReturn['comment']) ?></div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" id="evalForm">
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-xl-8">
      <div class="card mb-3"><div class="card-body d-flex flex-wrap gap-4 small">
        <div><span class="text-muted d-block"><?= t('Fiche', 'Sheet') ?></span><strong><?= e($ev['template_name']) ?></strong></div>
        <div><span class="text-muted d-block"><?= t('Période', 'Period') ?></span><strong><?= fmt_date($ev['start_date']) ?> → <?= fmt_date($ev['end_date']) ?></strong></div>
        <div><span class="text-muted d-block"><?= t('Date limite', 'Deadline') ?></span><strong class="<?= $ev['deadline'] < date('Y-m-d') ? 'text-danger' : '' ?>"><?= fmt_date($ev['deadline']) ?></strong></div>
        <div><span class="text-muted d-block"><?= t('Manager', 'Manager') ?></span><strong><?= $ev['m_first'] ? e($ev['m_first'] . ' ' . mb_strtoupper($ev['m_last'])) : '—' ?></strong></div>
      </div></div>

      <?php foreach ($items as $i => $it): $in = json_decode((string)$it['inputs'], true) ?: []; $vars = parse_variables($it['variables']); ?>
      <div class="kpi-row" data-type="<?= e($it['measure_type']) ?>" data-target="<?= e($it['target']) ?>" data-weight="<?= e($it['weight']) ?>" data-direction="<?= e($it['direction']) ?>" data-formula="<?= e($it['formula']) ?>" data-unit="<?= e($it['unit']) ?>">
        <div class="d-flex justify-content-between gap-3 mb-2">
          <div>
            <div class="fw-semibold"><?= ($i + 1) . '. ' . e($it['name']) ?> <?php if ($it['requires_evidence']): ?><span class="badge text-bg-light border"><i class="bi bi-paperclip"></i> <?= t('Justificatif requis', 'Evidence required') ?></span><?php endif; ?></div>
            <div class="kpi-meta"><?= e($it['description']) ?></div>
            <div class="kpi-meta mt-1">
              <?= t('Objectif', 'Target') ?> : <strong><?= fmt_num($it['target'], $it['target'] == floor((float)$it['target']) ? 0 : 2) ?> <?= e($it['unit']) ?></strong>
              · <?= t('Poids', 'Weight') ?> : <strong><?= fmt_num($it['weight'], 0) ?></strong>
              · <?= $it['direction'] === 'lower' ? '<i class="bi bi-arrow-down"></i> ' . t('plus bas = mieux', 'lower is better') : '<i class="bi bi-arrow-up"></i> ' . t('plus haut = mieux', 'higher is better') ?>
              <?php if ($it['measure_type'] === 'formula'): ?> · <code><?= e($it['formula']) ?></code><?php endif; ?>
            </div>
          </div>
          <div class="text-end"><span class="small text-muted d-block"><?= t('Réalisation', 'Achievement') ?></span><span class="kpi-result text-brand">—</span></div>
        </div>
        <div class="row g-2">
          <?php if ($it['measure_type'] === 'formula'): foreach ($vars as $code => $label): ?>
            <div class="col-sm-6 col-md-4"><label class="form-label small mb-1"><?= e($label) ?></label>
              <input class="form-control" inputmode="decimal" name="in[<?= $it['id'] ?>][<?= e($code) ?>]" data-var="<?= e($code) ?>" value="<?= e((string)($in[$code] ?? '')) ?>"></div>
          <?php endforeach; elseif ($it['measure_type'] === 'qualitative'): ?>
            <div class="col-sm-6 col-md-4"><label class="form-label small mb-1"><?= t('Auto-évaluation (1 à 5)', 'Self-rating (1 to 5)') ?></label>
              <select class="form-select" name="in[<?= $it['id'] ?>][value]" data-value><option value=""></option>
                <?php foreach ([1 => t('1 — Insuffisant', '1 — Poor'), 2 => t('2 — À améliorer', '2 — Needs improvement'), 3 => t('3 — Satisfaisant', '3 — Satisfactory'), 4 => t('4 — Très bien', '4 — Very good'), 5 => t('5 — Excellent', '5 — Excellent')] as $k => $lbl): ?>
                  <option value="<?= $k ?>" <?= (string)($in['value'] ?? '') === (string)$k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?></select></div>
          <?php else: ?>
            <div class="col-sm-6 col-md-4"><label class="form-label small mb-1"><?= t('Résultat obtenu', 'Actual result') ?> (<?= e($it['unit']) ?>)</label>
              <input class="form-control" inputmode="decimal" name="in[<?= $it['id'] ?>][value]" data-value value="<?= e((string)($in['value'] ?? '')) ?>"></div>
          <?php endif; ?>
          <div class="col-md"><label class="form-label small mb-1"><?= t('Commentaire', 'Comment') ?></label>
            <input class="form-control" name="comment[<?= $it['id'] ?>]" value="<?= e($it['comment']) ?>" maxlength="1000"></div>
        </div>
        <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
          <?php foreach ($evidences[$it['id']] ?? [] as $f): ?>
            <span class="badge text-bg-light border fw-normal"><a class="text-decoration-none" href="evidence.php?id=<?= $f['id'] ?>"><i class="bi bi-file-earmark"></i> <?= e($f['original_name']) ?></a>
              <a class="text-danger ms-1" href="evidence.php?id=<?= $f['id'] ?>&delete=1&csrf=<?= csrf_token() ?>" data-confirm="<?= e(t('Supprimer ce fichier ?', 'Delete this file?')) ?>"><i class="bi bi-x"></i></a></span>
          <?php endforeach; ?>
          <label class="btn btn-sm btn-outline-secondary mb-0"><i class="bi bi-paperclip"></i> <?= t('Joindre', 'Attach') ?>
            <input type="file" class="d-none" name="evidence[<?= $it['id'] ?>][]" multiple onchange="this.parentNode.nextElementSibling.textContent = this.files.length ? this.files.length + ' <?= e(t('fichier(s) prêt(s)', 'file(s) ready')) ?>' : ''"></label><span class="small text-muted"></span>
        </div>
      </div>
      <?php endforeach; ?>

      <div class="card"><div class="card-body">
        <label class="form-label"><?= t('Commentaire général / bilan de la période', 'General comment / period review') ?></label>
        <textarea class="form-control" name="self_comment" rows="3" maxlength="3000"><?= e($ev['self_comment']) ?></textarea>
      </div></div>
    </div>

    <div class="col-xl-4">
      <div class="card position-sticky" style="top:80px">
        <div class="card-body">
          <div class="text-center mb-3"><span class="text-muted small d-block"><?= t('Score estimé', 'Estimated score') ?></span><span class="display-6 fw-bold text-brand" id="liveTotal">—</span></div>
          <button class="btn btn-light w-100 mb-3" name="action" value="save"><i class="bi bi-save me-1"></i> <?= t('Enregistrer le brouillon', 'Save draft') ?></button>
          <hr>
          <label class="form-label"><?= t('Signature', 'Signature') ?></label>
          <input type="hidden" name="signature">
          <div class="sig-wrap mb-2" data-target="signature"><canvas></canvas><div class="sig-hint"><?= t('Signez ici', 'Sign here') ?></div></div>
          <div class="d-flex gap-2 mb-3">
            <button type="button" class="btn btn-sm btn-light" data-clear="signature"><i class="bi bi-eraser"></i> <?= t('Effacer', 'Clear') ?></button>
            <?php if ($savedSig): ?><button type="button" class="btn btn-sm btn-outline-primary" data-use-saved="signature" data-src="<?= e($savedSig) ?>"><i class="bi bi-pen"></i> <?= t('Ma signature', 'My signature') ?></button><?php endif; ?>
          </div>
          <p class="small text-muted"><?= t("En signant, je certifie l'exactitude des résultats déclarés.", 'By signing, I certify that the results reported are accurate.') ?></p>
          <button class="btn btn-primary w-100" name="action" value="submit" data-confirm="<?= e(t('Soumettre votre évaluation ? Vous ne pourrez plus la modifier, sauf si elle vous est renvoyée.', 'Submit your evaluation? You will not be able to change it unless it is returned to you.')) ?>"><i class="bi bi-send me-1"></i> <?= t('Signer et soumettre', 'Sign and submit') ?></button>
        </div>
      </div>
    </div>
  </div>
</form>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
