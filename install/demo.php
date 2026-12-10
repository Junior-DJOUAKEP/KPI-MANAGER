<?php
/**
 * KPI Manager — Demo data (optional, loaded by the installer)
 * All names and figures are fictitious.
 *
 * Developed by Ing. DJOUAKEP DIEKEP Junior
 * © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
declare(strict_types=1);

const DEMO_PASSWORD = 'Demo2026!';

function demo_signature(int $seed): string
{
    if (!function_exists('imagecreatetruecolor')) return '';
    mt_srand($seed);
    $w = 420; $h = 140;
    $im = imagecreatetruecolor($w, $h);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
    $ink = imagecolorallocate($im, 15, 23, 42);
    imagesetthickness($im, 3);
    $x = 30; $y = 85;
    for ($i = 0; $i < 46; $i++) {
        $nx = $x + mt_rand(4, 9);
        $ny = (int)(80 + sin($i / mt_rand(2, 4)) * mt_rand(18, 34) + mt_rand(-6, 6));
        imageline($im, $x, $y, $nx, $ny, $ink);
        $x = $nx; $y = $ny;
    }
    imageline($im, 40, 110, $x - 10, 104, $ink);
    ob_start(); imagepng($im); imagedestroy($im);
    return 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
}

function seed_demo_data(int $adminId): void
{
    $hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);

    // Structure
    $entities = ['Direction Générale' => 'DG', 'Commercial' => 'COM', 'Informatique' => 'DSI', 'Finance & Comptabilité' => 'FIN', 'Ressources Humaines' => 'RH'];
    $eid = [];
    foreach ($entities as $name => $code) {
        q('INSERT INTO entities (name, code, parent_id) VALUES (?,?,?)', [$name, $code, $code === 'DG' ? null : ($eid['DG'] ?? null)]);
        $eid[$code] = (int)db()->lastInsertId();
    }
    $positions = ['Directeur Général', 'Responsable Commercial', 'Commercial terrain', 'Responsable IT', 'Technicien support', 'Développeur', 'Chef comptable', 'Comptable', 'Responsable RH', 'Chargé de recrutement'];
    $pid = [];
    foreach ($positions as $p) { q('INSERT INTO positions (title) VALUES (?)', [$p]); $pid[$p] = (int)db()->lastInsertId(); }
    q('UPDATE users SET entity_id = ? WHERE id = ?', [$eid['RH'], $adminId]);

    $mk = function (string $code, string $fn, string $ln, string $role, string $ent, string $pos, ?int $mgr) use ($hash, $eid, $pid): int {
        $email = mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $fn) . '.' . iconv('UTF-8', 'ASCII//TRANSLIT', $ln)) . '@demo.cm';
        $email = preg_replace('/[^a-z0-9.@]/', '', $email);
        q('INSERT INTO users (employee_code, first_name, last_name, email, password_hash, role, entity_id, position_id, manager_id, hire_date, must_change_password)
           VALUES (?,?,?,?,?,?,?,?,?,?,0)', [$code, $fn, $ln, $email, $hash, $role, $eid[$ent], $pid[$pos], $mgr, date('Y-m-d', strtotime('-' . mt_rand(200, 2400) . ' days'))]);
        return (int)db()->lastInsertId();
    };
    mt_srand(42);
    $dg   = $mk('EMP-001', 'Paul', 'Mbarga', 'director', 'DG', 'Directeur Général', null);
    $com  = $mk('EMP-002', 'Estelle', 'Ngo Biyong', 'manager', 'COM', 'Responsable Commercial', $dg);
    $it   = $mk('EMP-003', 'Hervé', 'Fotso', 'manager', 'DSI', 'Responsable IT', $dg);
    $fin  = $mk('EMP-004', 'Carine', 'Essomba', 'manager', 'FIN', 'Chef comptable', $dg);
    q('UPDATE entities SET head_user_id = ? WHERE id = ?', [$dg, $eid['DG']]);
    q('UPDATE entities SET head_user_id = ? WHERE id = ?', [$com, $eid['COM']]);
    q('UPDATE entities SET head_user_id = ? WHERE id = ?', [$it, $eid['DSI']]);
    q('UPDATE entities SET head_user_id = ? WHERE id = ?', [$fin, $eid['FIN']]);

    $sales = [];
    foreach ([['Brice', 'Kamga'], ['Aline', 'Tchoua'], ['Serge', 'Njoya'], ['Mireille', 'Atangana'], ['Yannick', 'Bella']] as $i => [$f, $l]) {
        $sales[] = $mk('EMP-1' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), $f, $l, 'employee', 'COM', 'Commercial terrain', $com);
    }
    $tech = [];
    foreach ([['Arnaud', 'Ekani', 'Technicien support'], ['Grâce', 'Tagne', 'Technicien support'], ['Joël', 'Nana', 'Développeur'], ['Sandrine', 'Wamba', 'Développeur']] as $i => [$f, $l, $p]) {
        $tech[] = $mk('EMP-2' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), $f, $l, 'employee', 'DSI', $p, $it);
    }
    $acc = [];
    foreach ([['Marie', 'Onana'], ['Christian', 'Moukoko'], ['Larissa', 'Ebogo']] as $i => [$f, $l]) {
        $acc[] = $mk('EMP-3' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), $f, $l, 'employee', 'FIN', 'Comptable', $fin);
    }

    // KPI sheets
    $tpl = function (string $name, string $desc, array $items) use ($adminId): int {
        q('INSERT INTO kpi_templates (name, description, period_type, created_by) VALUES (?,?,?,?)', [$name, $desc, 'monthly', $adminId]);
        $id = (int)db()->lastInsertId();
        foreach ($items as $i => $it) {
            q('INSERT INTO kpi_items (template_id, name, description, unit, measure_type, formula, variables, target, weight, direction, requires_evidence, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
              [$id, $it[0], $it[1], $it[2], $it[3], $it[4], $it[5], $it[6], $it[7], $it[8], $it[9], $i]);
        }
        return $id;
    };
    $tCom = $tpl('Fiche Commercial terrain', 'Objectifs mensuels des commerciaux terrain', [
        ["Chiffre d'affaires réalisé", 'CA facturé sur le mois', 'FCFA', 'direct', null, null, 15000000, 35, 'higher', 1],
        ['Taux de transformation', 'Devis signés / devis émis', '%', 'formula', 'signes / emis * 100', "signes|Devis signés\nemis|Devis émis", 30, 25, 'higher', 0],
        ['Nouveaux clients', 'Nouveaux comptes ouverts', 'clients', 'direct', null, null, 8, 20, 'higher', 0],
        ['Délai moyen de recouvrement', 'Jours moyens entre facture et paiement', 'jours', 'direct', null, null, 30, 10, 'lower', 0],
        ['Qualité de la relation client', 'Appréciation du manager (1 à 5)', '/5', 'qualitative', null, null, 4, 10, 'higher', 0],
    ]);
    $tIt = $tpl('Fiche Support & Développement IT', 'Niveau de service et qualité des livraisons', [
        ['Taux de résolution des tickets', 'Tickets résolus / tickets reçus', '%', 'formula', 'resolus / recus * 100', "resolus|Tickets résolus\nrecus|Tickets reçus", 90, 30, 'higher', 1],
        ['Délai moyen de résolution', 'Heures moyennes par ticket', 'h', 'direct', null, null, 8, 20, 'lower', 0],
        ['Disponibilité des systèmes', 'Temps de service / temps total', '%', 'formula', '(total - panne) / total * 100', "total|Heures totales\npanne|Heures de panne", 99, 25, 'higher', 0],
        ['Livrables projet à temps', 'Livrables livrés dans les délais', 'livrables', 'direct', null, null, 4, 15, 'higher', 0],
        ['Esprit d\'équipe', 'Appréciation du manager (1 à 5)', '/5', 'qualitative', null, null, 4, 10, 'higher', 0],
    ]);
    $tFin = $tpl('Fiche Comptabilité', 'Fiabilité et délais de production comptable', [
        ['Clôture mensuelle dans les délais', 'Jours de retard sur la clôture', 'jours', 'direct', null, null, 1, 30, 'lower', 0],
        ['Taux de pièces rapprochées', 'Pièces rapprochées / pièces reçues', '%', 'formula', 'rapprochees / recues * 100', "rapprochees|Pièces rapprochées\nrecues|Pièces reçues", 98, 30, 'higher', 1],
        ['Erreurs de saisie', "Nombre d'erreurs relevées à l'audit", 'erreurs', 'direct', null, null, 3, 20, 'lower', 0],
        ['Rigueur et organisation', 'Appréciation du manager (1 à 5)', '/5', 'qualitative', null, null, 4, 20, 'higher', 0],
    ]);

    // Campaigns: 2 closed months + current open month
    $campaigns = [];
    foreach ([[-2, 'closed'], [-1, 'closed'], [0, 'open']] as [$offset, $status]) {
        $start = date('Y-m-01', strtotime("first day of $offset month"));
        $end   = date('Y-m-t', strtotime($start));
        $label = demo_month_label($start);
        q('INSERT INTO campaigns (name, period_type, start_date, end_date, deadline, status, created_by) VALUES (?,?,?,?,?,?,?)',
          ['Évaluation ' . $label, 'monthly', $start, $end, date('Y-m-d', strtotime($end . ' +7 days')), $status, $adminId]);
        $campaigns[] = (int)db()->lastInsertId();
    }

    $groups = [[$tCom, $sales], [$tIt, $tech], [$tFin, $acc]];
    $_SESSION['uid'] = $adminId;
    foreach ($campaigns as $ci => $cid) {
        $isCurrent = $ci === count($campaigns) - 1;
        foreach ($groups as [$tid, $people]) {
            foreach ($people as $pi => $uid) {
                $_SESSION['uid'] = $adminId; $evId = create_evaluation($cid, $uid, $tid);
                if (!$evId) continue;
                $skill = 0.52 + (($uid * 37 + $ci * 11) % 50) / 100; // performance profile 0.52 – 1.01
                if ($isCurrent && $pi === 0) continue; // leave some drafts untouched
                demo_fill($evId, $skill);
                $ev = one('SELECT * FROM evaluations WHERE id = ?', [$evId]);
                $now = date('Y-m-d H:i:s', strtotime(date('Y-m-d', strtotime(one('SELECT end_date FROM campaigns WHERE id=?', [$cid])['end_date'])) . ' +2 days 10:00'));
                $sig = demo_signature($uid);
                q("UPDATE evaluations SET status='submitted', self_comment=?, employee_signature=?, employee_signed_at=?, submitted_at=? WHERE id=?",
                  ['Objectifs globalement tenus ce mois-ci. Plan d\'action en cours sur les points faibles.', $sig, $now, $now, $evId]);
                $_SESSION['uid'] = $uid; log_evaluation($evId, 'submitted');
                if ($isCurrent && $pi === 1) continue; // waiting for manager
                if ($isCurrent && $pi === 2 && $tid === $tCom) {
                    q("UPDATE evaluations SET status='returned', manager_comment=? WHERE id=?", ['Merci de joindre le justificatif du chiffre d\'affaires.', $evId]);
                    $_SESSION['uid'] = (int)$ev['manager_id']; log_evaluation($evId, 'returned', 'Merci de joindre le justificatif du chiffre d\'affaires.');
                    continue;
                }
                $msig = demo_signature((int)$ev['manager_id'] + 1000);
                q("UPDATE evaluations SET status='manager_approved', manager_comment=?, manager_signature=?, manager_signed_at=? WHERE id=?",
                  ['Bon travail, continuez sur cette dynamique.', $msig, $now, $evId]);
                $_SESSION['uid'] = (int)$ev['manager_id']; log_evaluation($evId, 'approved');
                if ($isCurrent && $pi % 2 === 1) continue; // waiting for final validation
                q("UPDATE evaluations SET status='validated', final_comment=?, validator_id=?, validator_signature=?, validated_at=? WHERE id=?",
                  ['Validé.', $dg, demo_signature($dg + 2000), $now, $evId]);
                $_SESSION['uid'] = $dg; log_evaluation($evId, 'validated');
            }
        }
    }
    // Managers' own evaluations (sheet IT for IT manager etc. kept simple: none) — notifications sample
    notify($com, 'Nouvelle évaluation à valider : Aline TCHOUA', 'evaluations/review.php');
    notify($adminId, 'Bienvenue dans KPI Manager. Les données de démonstration sont chargées.', 'dashboard.php');
    unset($_SESSION['uid']);
}

function demo_fill(int $evId, float $skill): void
{
    foreach (all('SELECT * FROM evaluation_items WHERE evaluation_id = ?', [$evId]) as $it) {
        $t = (float)$it['target'];
        $noise = 1 + (mt_rand(-12, 12) / 100);
        $f = $skill * $noise;
        if ($it['measure_type'] === 'formula') {
            $vars = array_keys(parse_variables($it['variables']));
            if ($vars === ['signes', 'emis']) { $emis = mt_rand(20, 40); $inputs = ['signes' => max(1, (int)round($emis * $t / 100 * $f)), 'emis' => $emis]; }
            elseif ($vars === ['resolus', 'recus']) { $recus = mt_rand(80, 160); $inputs = ['resolus' => min($recus, (int)round($recus * $t / 100 * $f)), 'recus' => $recus]; }
            elseif ($vars === ['total', 'panne']) { $inputs = ['total' => 720, 'panne' => max(0, round(720 * (1 - min(0.999, $t / 100 * min(1.009, $f))), 1))]; }
            else { $recues = mt_rand(300, 600); $inputs = ['rapprochees' => min($recues, (int)round($recues * $t / 100 * min(1.02, $f))), 'recues' => $recues]; }
        } elseif ($it['measure_type'] === 'qualitative') {
            $inputs = ['value' => max(1, min(5, (int)round($t * $f)))];
        } elseif ($it['direction'] === 'lower') {
            $inputs = ['value' => max(0, round($t / max(0.3, $f), $t < 10 ? 0 : 1))];
        } else {
            $inputs = ['value' => round($t * $f, $t > 1000 ? -3 : 0)];
        }
        [$actual, $ach, $score] = compute_item($it, $inputs);
        q('UPDATE evaluation_items SET inputs = ?, actual = ?, achievement = ?, score = ? WHERE id = ?', [json_encode($inputs), $actual, $ach, $score, $it['id']]);
    }
    recompute_evaluation($evId);
}

function demo_month_label(string $date): string
{
    $m = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $m[(int)date('n', strtotime($date)) - 1] . ' ' . date('Y', strtotime($date));
}
