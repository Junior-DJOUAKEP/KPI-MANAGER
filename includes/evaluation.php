<?php
/**
 * KPI Manager — Evaluation workflow helpers
 *
 * Workflow: draft → submitted → (returned ↺) → manager_approved → validated
 * With validation_levels = 1 the manager approval is final.
 *
 * Developed by Ing. DJOUAKEP DIEKEP Junior
 * © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
declare(strict_types=1);

/** Create an evaluation (snapshot of the KPI sheet) for one employee. Returns id or null if it exists. */
function create_evaluation(int $campaignId, int $userId, int $templateId): ?int
{
    if (val('SELECT id FROM evaluations WHERE campaign_id = ? AND user_id = ?', [$campaignId, $userId])) {
        return null;
    }
    $managerId = val('SELECT manager_id FROM users WHERE id = ?', [$userId]) ?: null;
    q('INSERT INTO evaluations (campaign_id, user_id, template_id, manager_id) VALUES (?,?,?,?)', [$campaignId, $userId, $templateId, $managerId]);
    $id = (int)db()->lastInsertId();
    q('UPDATE evaluations SET reference = ? WHERE id = ?', [sprintf('EV-%s-%05d', date('Y'), $id), $id]);
    $items = all('SELECT * FROM kpi_items WHERE template_id = ? ORDER BY sort_order, id', [$templateId]);
    foreach ($items as $it) {
        q('INSERT INTO evaluation_items (evaluation_id, kpi_item_id, name, description, unit, measure_type, formula, variables, target, weight, direction, requires_evidence, sort_order)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $id, $it['id'], $it['name'], $it['description'], $it['unit'], $it['measure_type'], $it['formula'], $it['variables'],
            $it['target'], $it['weight'], $it['direction'], $it['requires_evidence'], $it['sort_order'],
        ]);
    }
    log_evaluation($id, 'created');
    return $id;
}

function log_evaluation(int $evaluationId, string $action, string $comment = ''): void
{
    q('INSERT INTO evaluation_history (evaluation_id, user_id, action, comment) VALUES (?,?,?,?)', [$evaluationId, $_SESSION['uid'] ?? null, $action, $comment ?: null]);
}

function history_label(string $a): string
{
    return match ($a) {
        'created'   => t('Évaluation créée', 'Evaluation created'),
        'saved'     => t('Brouillon enregistré', 'Draft saved'),
        'submitted' => t('Soumise au manager (signée)', 'Submitted to manager (signed)'),
        'returned'  => t('Renvoyée pour correction', 'Returned for correction'),
        'approved'  => t('Approuvée par le manager (signée)', 'Approved by manager (signed)'),
        'validated' => t('Validation finale (signée)', 'Final validation (signed)'),
        'reopened'  => t('Rouverte', 'Reopened'),
        default     => $a,
    };
}

/** Load an evaluation with joins, or null */
function load_evaluation(int $id): ?array
{
    return one('SELECT e.*, c.name AS campaign_name, c.deadline, c.status AS campaign_status, c.start_date, c.end_date, c.period_type,
                       t.name AS template_name,
                       u.first_name, u.last_name, u.email, u.employee_code, u.entity_id,
                       en.name AS entity_name, p.title AS position_title,
                       m.first_name AS m_first, m.last_name AS m_last,
                       vu.first_name AS v_first, vu.last_name AS v_last
                FROM evaluations e
                JOIN campaigns c ON c.id = e.campaign_id
                JOIN kpi_templates t ON t.id = e.template_id
                JOIN users u ON u.id = e.user_id
                LEFT JOIN entities en ON en.id = u.entity_id
                LEFT JOIN positions p ON p.id = u.position_id
                LEFT JOIN users m ON m.id = e.manager_id
                LEFT JOIN users vu ON vu.id = e.validator_id
                WHERE e.id = ?', [$id]);
}

/** Can the current user act as reviewer (manager step) on this evaluation? */
function is_reviewer(array $u, array $ev): bool
{
    if ((int)$ev['user_id'] === (int)$u['id']) return false;
    return (int)$ev['manager_id'] === (int)$u['id'] || in_array($u['role'], ['superadmin', 'admin'], true);
}

/** Can the current user give the final validation? */
function is_validator(array $u, array $ev): bool
{
    return can('final_validate', $u) && (int)$ev['user_id'] !== (int)$u['id'];
}

function valid_signature(?string $data): bool
{
    return is_string($data) && str_starts_with($data, 'data:image/png;base64,') && strlen($data) > 1500 && strlen($data) < 600000;
}

/** Users to notify for the final validation step */
function validators(): array
{
    return all("SELECT id FROM users WHERE role IN ('admin','director') AND is_active = 1");
}
