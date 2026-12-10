<?php
/**
 * KPI Manager — Formula engine & scoring
 *
 * The formula engine is a small, sandboxed arithmetic parser (no eval):
 * numbers, variables, + - * / %, parentheses and the functions
 * min(), max(), abs(), round().
 *
 * Developed by Ing. DJOUAKEP DIEKEP Junior
 * © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
declare(strict_types=1);

final class Formula
{
    private array $tokens = [];
    private int $pos = 0;
    private array $vars = [];

    /** @throws InvalidArgumentException */
    public static function evaluate(string $expr, array $vars = []): float
    {
        $f = new self();
        $f->vars = array_change_key_case($vars, CASE_LOWER);
        $f->tokens = self::tokenize($expr);
        $f->pos = 0;
        $v = $f->parseExpr();
        if ($f->pos < count($f->tokens)) {
            throw new InvalidArgumentException('Unexpected token: ' . $f->tokens[$f->pos][1]);
        }
        if (!is_finite($v)) {
            throw new InvalidArgumentException('Result is not a number');
        }
        return $v;
    }

    /** Variable names used by an expression */
    public static function variables(string $expr): array
    {
        $out = [];
        foreach (self::tokenize($expr) as $i => [$type, $val]) {
            if ($type === 'id' && !in_array(strtolower($val), ['min', 'max', 'abs', 'round'], true)) {
                $out[strtolower($val)] = true;
            }
        }
        return array_keys($out);
    }

    public static function validate(string $expr): ?string
    {
        try {
            $vars = array_fill_keys(self::variables($expr), 1);
            self::evaluate($expr, $vars);
            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    private static function tokenize(string $s): array
    {
        $tokens = [];
        $len = strlen($s);
        for ($i = 0; $i < $len;) {
            $c = $s[$i];
            if (ctype_space($c)) { $i++; continue; }
            if (ctype_digit($c) || ($c === '.' && $i + 1 < $len && ctype_digit($s[$i + 1]))) {
                $j = $i;
                while ($j < $len && (ctype_digit($s[$j]) || $s[$j] === '.')) $j++;
                $tokens[] = ['num', (float)substr($s, $i, $j - $i)];
                $i = $j; continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                $j = $i;
                while ($j < $len && (ctype_alnum($s[$j]) || $s[$j] === '_')) $j++;
                $tokens[] = ['id', substr($s, $i, $j - $i)];
                $i = $j; continue;
            }
            if (str_contains('+-*/%(),', $c)) {
                $tokens[] = ['op', $c];
                $i++; continue;
            }
            throw new InvalidArgumentException("Invalid character: $c");
        }
        return $tokens;
    }

    private function peek(): ?array { return $this->tokens[$this->pos] ?? null; }
    private function eat(string $op): bool
    {
        $t = $this->peek();
        if ($t && $t[0] === 'op' && $t[1] === $op) { $this->pos++; return true; }
        return false;
    }

    private function parseExpr(): float
    {
        $v = $this->parseTerm();
        while (true) {
            if ($this->eat('+')) $v += $this->parseTerm();
            elseif ($this->eat('-')) $v -= $this->parseTerm();
            else return $v;
        }
    }

    private function parseTerm(): float
    {
        $v = $this->parseFactor();
        while (true) {
            if ($this->eat('*')) $v *= $this->parseFactor();
            elseif ($this->eat('/')) {
                $d = $this->parseFactor();
                if ($d == 0.0) throw new InvalidArgumentException('Division by zero');
                $v /= $d;
            } elseif ($this->eat('%')) {
                $d = $this->parseFactor();
                if ($d == 0.0) throw new InvalidArgumentException('Division by zero');
                $v = fmod($v, $d);
            } else return $v;
        }
    }

    private function parseFactor(): float
    {
        if ($this->eat('-')) return -$this->parseFactor();
        if ($this->eat('+')) return $this->parseFactor();
        $t = $this->peek();
        if (!$t) throw new InvalidArgumentException('Unexpected end of formula');
        if ($t[0] === 'num') { $this->pos++; return $t[1]; }
        if ($this->eat('(')) {
            $v = $this->parseExpr();
            if (!$this->eat(')')) throw new InvalidArgumentException('Missing )');
            return $v;
        }
        if ($t[0] === 'id') {
            $this->pos++;
            $name = strtolower($t[1]);
            if (in_array($name, ['min', 'max', 'abs', 'round'], true)) {
                if (!$this->eat('(')) throw new InvalidArgumentException("Missing ( after $name");
                $args = [$this->parseExpr()];
                while ($this->eat(',')) $args[] = $this->parseExpr();
                if (!$this->eat(')')) throw new InvalidArgumentException('Missing )');
                return match ($name) {
                    'min'   => min($args),
                    'max'   => max($args),
                    'abs'   => abs($args[0]),
                    'round' => round($args[0], (int)($args[1] ?? 0)),
                };
            }
            if (!array_key_exists($name, $this->vars)) {
                throw new InvalidArgumentException("Unknown variable: {$t[1]}");
            }
            return (float)$this->vars[$name];
        }
        throw new InvalidArgumentException('Unexpected token: ' . $t[1]);
    }
}

/** Parse "variables" column: one per line "code|Label" */
function parse_variables(?string $raw): array
{
    $out = [];
    foreach (preg_split('/\R/', (string)$raw) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        [$code, $label] = array_pad(explode('|', $line, 2), 2, '');
        $code = strtolower(preg_replace('/[^A-Za-z0-9_]/', '', $code));
        if ($code !== '') $out[$code] = trim($label) !== '' ? trim($label) : $code;
    }
    return $out;
}

/**
 * Compute actual / achievement / weighted score for one evaluation item.
 * Returns [actual, achievement %, score points] (nulls if not computable).
 */
function compute_item(array $item, array $inputs): array
{
    $cap = (float)(setting('achievement_cap', '120') ?: 120);
    $actual = null;
    switch ($item['measure_type']) {
        case 'formula':
            $vars = [];
            foreach (array_keys(parse_variables($item['variables'])) as $code) {
                if (!isset($inputs[$code]) || $inputs[$code] === '' || !is_numeric($inputs[$code])) {
                    return [null, null, null];
                }
                $vars[$code] = (float)$inputs[$code];
            }
            try {
                $actual = Formula::evaluate((string)$item['formula'], $vars);
            } catch (Throwable $e) {
                return [null, null, null];
            }
            break;
        case 'qualitative':
            if (!isset($inputs['value']) || !is_numeric($inputs['value'])) return [null, null, null];
            $actual = max(0, min(5, (float)$inputs['value']));
            break;
        default:
            if (!isset($inputs['value']) || $inputs['value'] === '' || !is_numeric($inputs['value'])) return [null, null, null];
            $actual = (float)$inputs['value'];
    }

    $target = (float)$item['target'];
    if ($item['measure_type'] === 'qualitative') {
        $achievement = $target > 0 ? $actual / $target * 100 : $actual * 20;
    } elseif ($item['direction'] === 'lower') {
        // Lower is better (e.g. delays, incidents, costs)
        $achievement = $actual <= 0 ? $cap : ($target / $actual) * 100;
    } else {
        $achievement = $target != 0.0 ? ($actual / $target) * 100 : ($actual > 0 ? $cap : 0);
    }
    $achievement = max(0, min($cap, $achievement));
    $score = $achievement * (float)$item['weight'] / 100;
    return [round($actual, 2), round($achievement, 2), round($score, 2)];
}

/** Recalculate the total score (0-100 scale, weights normalised) of an evaluation */
function recompute_evaluation(int $evaluationId): ?float
{
    $items = all('SELECT weight, score FROM evaluation_items WHERE evaluation_id = ?', [$evaluationId]);
    $totalWeight = array_sum(array_map(fn($i) => (float)$i['weight'], $items));
    $scored = array_filter($items, fn($i) => $i['score'] !== null);
    if (!$items || $totalWeight <= 0 || !$scored) {
        q('UPDATE evaluations SET total_score = NULL, rating = NULL WHERE id = ?', [$evaluationId]);
        return null;
    }
    $sum = array_sum(array_map(fn($i) => (float)$i['score'], $scored));
    $total = round($sum / $totalWeight * 100, 2);
    q('UPDATE evaluations SET total_score = ?, rating = ? WHERE id = ?', [$total, rating_for($total)['key'], $evaluationId]);
    return $total;
}

/** Campaign used for rankings: latest closed campaign with validated evaluations (else latest with any) */
function reference_campaign_id(): int
{
    return (int)(val("SELECT c.id FROM campaigns c WHERE c.status = 'closed' AND EXISTS (SELECT 1 FROM evaluations e WHERE e.campaign_id = c.id AND e.status = 'validated') ORDER BY c.start_date DESC LIMIT 1")
        ?: val("SELECT c.id FROM campaigns c WHERE EXISTS (SELECT 1 FROM evaluations e WHERE e.campaign_id = c.id AND e.status = 'validated') ORDER BY c.start_date DESC LIMIT 1")
        ?: 0);
}

function rating_bands(): array
{
    $b = json_decode(setting('rating_bands', '[]') ?: '[]', true) ?: [];
    usort($b, fn($a, $c) => $c['min'] <=> $a['min']);
    return $b;
}

/** Rating band for a score: ['key','label','color'] */
function rating_for(?float $score): array
{
    if ($score === null) return ['key' => '', 'label' => '—', 'color' => '#94a3b8'];
    foreach (rating_bands() as $band) {
        if ($score >= (float)$band['min']) {
            return ['key' => $band['fr'], 'label' => lang() === 'en' ? $band['en'] : $band['fr'], 'color' => $band['color']];
        }
    }
    return ['key' => '', 'label' => '—', 'color' => '#94a3b8'];
}

function status_label(string $s): array
{
    return match ($s) {
        'draft'            => [t('À remplir', 'To fill in'), 'secondary'],
        'submitted'        => [t('Soumise au manager', 'Submitted to manager'), 'primary'],
        'returned'         => [t('Renvoyée pour correction', 'Returned for correction'), 'warning'],
        'manager_approved' => [t('Approuvée par le manager', 'Approved by manager'), 'info'],
        'validated'        => [t('Validée', 'Validated'), 'success'],
        default            => [$s, 'secondary'],
    };
}

function status_badge(string $s): string
{
    [$label, $color] = status_label($s);
    return '<span class="badge text-bg-' . $color . '">' . e($label) . '</span>';
}

function period_label(string $p): string
{
    return match ($p) {
        'monthly'    => t('Mensuelle', 'Monthly'),
        'quarterly'  => t('Trimestrielle', 'Quarterly'),
        'semiannual' => t('Semestrielle', 'Half-yearly'),
        'annual'     => t('Annuelle', 'Annual'),
        default      => $p,
    };
}

function measure_label(string $m): string
{
    return match ($m) {
        'formula'     => t('Calculé (formule)', 'Calculated (formula)'),
        'qualitative' => t('Appréciation (1 à 5)', 'Rating (1 to 5)'),
        default       => t('Valeur saisie', 'Entered value'),
    };
}
