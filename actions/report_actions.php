<?php
require_once CORE_PATH . 'accounts.php';
require_once CORE_PATH . 'financial_reports.php';


function ai_report_money($x): string {
    return number_format((float)$x, 2, '.', ',');
}

function ai_report_cell(?string $s): string {
    $v = trim((string)($s ?? ''));
    $v = str_replace(["\r", "\n"], ' ', $v);
    $v = str_replace('|', '\\|', $v);
    return $v;
}

function ai_cash_flow_categorize(PDO $pdo, array $transactions): array {
    $accounts = listAccounts($pdo);
    $types = [];
    foreach ($accounts as $a) {
        $types[$a['code']] = strtolower((string)$a['account_type']);
    }
    $investing = ['investment', 'fixed asset'];
    $financing = ['liability', 'equity'];
    $out = ['operating' => 0.0, 'investing' => 0.0, 'financing' => 0.0, 'transactions' => []];
    foreach ($transactions as $t) {
        $debitType  = $types[$t['debit_account']]  ?? '';
        $creditType = $types[$t['credit_account']] ?? '';
        $amount = (float)$t['amount'];
        if (in_array($debitType, $investing) || in_array($creditType, $investing)) {
            $out['investing'] += $amount;
        } elseif (in_array($debitType, $financing) || in_array($creditType, $financing)) {
            $out['financing'] += $amount;
        } else {
            $out['operating'] += $amount;
        }
        $out['transactions'][] = $t;
    }
    return $out;
}

function ai_report_markdown(string $type, array $rows, ?array $ctx = null): ?string {
    if (empty($rows)) {
        return null;
    }
    switch ($type) {
        case 'trial_balance':       return ai_report_md_trial_balance($rows);
        case 'trial_balance_range': return ai_report_md_trial_balance_range($rows);
        case 'income_statement':    return ai_report_md_income_statement($rows);
        case 'balance_sheet':       return ai_report_md_balance_sheet($rows);
        case 'cash_flow':           return ai_report_md_cash_flow($rows);
        case 'vat_report':          return ai_report_md_vat_report($rows);
        default: return null;
    }
}

function ai_report_md_trial_balance(array $rows): string {
    $td = 0.0; $tc = 0.0;
    $md = "| Code | Account | Type | Debit | Credit |\n|---|---|---|---:|---:|\n";
    foreach ($rows as $r) {
        $d = (float)($r['total_debit'] ?? 0);
        $c = (float)($r['total_credit'] ?? 0);
        $td += $d; $tc += $c;
        if ($d == 0 && $c == 0) {
            continue;
        }
        $md .= "| " . ai_report_cell($r['code']) . " | " . ai_report_cell($r['name'])
            . " | " . ai_report_cell($r['account_type'])
            . " | " . ai_report_money($d) . " | " . ai_report_money($c) . " |\n";
    }
    $md .= "| | **Total** | | **" . ai_report_money($td) . "** | **" . ai_report_money($tc) . "** |\n";
    return $md;
}

function ai_report_md_trial_balance_range(array $rows): string {
    $md = "| Code | Account | Move Dr | Move Cr | Close Dr | Close Cr |\n|---|---|---:|---:|---:|---:|\n";
    $mDr = $mCr = $cDr = $cCr = $bDr = $bCr = 0.0;
    foreach ($rows as $r) {
        $mvD = (float)($r['total_debit'] ?? 0);
        $mvC = (float)($r['total_credit'] ?? 0);
        $clD = (float)($r['closing_debit'] ?? 0);
        $clC = (float)($r['closing_credit'] ?? 0);
        $bD  = (float)($r['bf_debit'] ?? 0);
        $bC  = (float)($r['bf_credit'] ?? 0);
        $bDr += $bD; $bCr += $bC; $mDr += $mvD; $mCr += $mvC; $cDr += $clD; $cCr += $clC;
        if ($mvD == 0 && $mvC == 0 && $clD == 0 && $clC == 0) {
            continue;
        }
        $md .= "| " . ai_report_cell($r['code']) . " | " . ai_report_cell($r['name'])
            . " | " . ai_report_money($mvD) . " | " . ai_report_money($mvC)
            . " | " . ai_report_money($clD) . " | " . ai_report_money($clC) . " |\n";
    }
    $md .= "| | **Total** | **" . ai_report_money($mDr) . "** | **" . ai_report_money($mCr)
        . "** | **" . ai_report_money($cDr) . "** | **" . ai_report_money($cCr) . "** |\n";
    $md .= "\n_Brought forward — Dr: " . ai_report_money($bDr) . " | Cr: " . ai_report_money($bCr) . "_";
    return $md;
}

function ai_report_md_income_statement(array $rows): string {
    $rev = [];
    $exp = [];
    foreach ($rows as $r) {
        $t = strtolower((string)($r['account_type'] ?? ''));
        $amt = (float)($r['total_amount'] ?? 0);
        if ($amt == 0) {
            continue;
        }
        if (in_array($t, ['revenue', 'income'], true)) {
            $rev[] = $r;
        } elseif ($t === 'expense') {
            $exp[] = $r;
        }
    }
    $md = "| Code | Account | Amount |\n|---|---|---:|\n";
    $totRev = 0.0;
    foreach ($rev as $r) {
        $a = (float)$r['total_amount'];
        $totRev += $a;
        $md .= "| " . ai_report_cell($r['code']) . " | " . ai_report_cell($r['name']) . " | " . ai_report_money($a) . " |\n";
    }
    $md .= "| | **Total Revenue** | **" . ai_report_money($totRev) . "** |\n";
    $totExp = 0.0;
    foreach ($exp as $r) {
        $a = (float)$r['total_amount'];
        $totExp += $a;
        $md .= "| " . ai_report_cell($r['code']) . " | " . ai_report_cell($r['name']) . " | " . ai_report_money($a) . " |\n";
    }
    $md .= "| | **Total Expenses** | **" . ai_report_money($totExp) . "** |\n";
    $md .= "| | **Net Income** | **" . ai_report_money($totRev - $totExp) . "** |\n";
    return $md;
}

function ai_report_md_balance_sheet(array $rows): string {
    $md = "| Code | Account | Balance |\n|---|---|---:|\n";
    $totals = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0];
    $labels = ['asset' => 'Total Assets', 'liability' => 'Total Liabilities', 'equity' => 'Total Equity'];
    $grouped = ['asset' => [], 'liability' => [], 'equity' => []];
    foreach ($rows as $r) {
        $t = strtolower((string)($r['account_type'] ?? ''));
        if (!isset($grouped[$t])) {
            $t = 'equity';
        }
        $a = (float)($r['total_amount'] ?? 0);
        $d = (float)($r['total_debit'] ?? 0);
        $c = (float)($r['total_credit'] ?? 0);
        $totals[$t] += $a;
        if ($a == 0 && $d == 0 && $c == 0) {
            continue;
        }
        $grouped[$t][] = $r;
    }
    foreach (['asset', 'liability', 'equity'] as $t) {
        foreach ($grouped[$t] as $r) {
            $md .= "| " . ai_report_cell($r['code']) . " | " . ai_report_cell($r['name']) . " | " . ai_report_money((float)$r['total_amount']) . " |\n";
        }
        $md .= "| | **" . $labels[$t] . "** | **" . ai_report_money($totals[$t]) . "** |\n";
    }
    $le = $totals['liability'] + $totals['equity'];
    $md .= "| | **Total Liabilities + Equity** | **" . ai_report_money($le) . "** |\n";
    return $md;
}

function ai_report_md_cash_flow(array $cat): string {
    $op = (float)($cat['operating'] ?? 0);
    $iv = (float)($cat['investing'] ?? 0);
    $fn = (float)($cat['financing'] ?? 0);
    $md = "| Category | Amount |\n|---|---:|\n";
    $md .= "| Operating activities | " . ai_report_money($op) . " |\n";
    $md .= "| Investing activities | " . ai_report_money($iv) . " |\n";
    $md .= "| Financing activities | " . ai_report_money($fn) . " |\n";
    $md .= "| **Net cash movement** | **" . ai_report_money($op + $iv + $fn) . "** |\n";
    return $md;
}

function ai_report_md_vat_report(array $rows): string {
    $tn = 0.0;
    $md = "| Code | Account | Debit | Credit | Net Change |\n|---|---|---:|---:|---:|\n";
    foreach ($rows as $r) {
        $d = (float)($r['total_debit'] ?? 0);
        $c = (float)($r['total_credit'] ?? 0);
        $n = (float)($r['net_change'] ?? 0);
        $tn += $n;
        $md .= "| " . ai_report_cell($r['account_code']) . " | " . ai_report_cell($r['account_name'])
            . " | " . ai_report_money($d) . " | " . ai_report_money($c) . " | " . ai_report_money($n) . " |\n";
    }
    $md .= "| | **Total Net Change** | | | **" . ai_report_money($tn) . "** |\n";
    if ($tn > 0) {
        $md .= "\n_Pay VAT of " . ai_report_money($tn) . "_";
    } elseif ($tn < 0) {
        $md .= "\n_Refundable VAT of " . ai_report_money(abs($tn)) . "_";
    } else {
        $md .= "\n_No VAT payable or credit at this time._";
    }
    return $md;
}


function ai_report_layout_file(string $rt): string {
    $map = [
        'trial_balance'       => 'Default_Trail_Balance.layout',
        'trial_balance_range' => 'Default_Trail_Balance.layout',
        'income_statement'    => 'Default_Income_Statement.layout',
        'balance_sheet'       => 'Default_Balance_Sheet.layout',
        'cash_flow'           => 'Default_Cash_Flow.layout',
        'vat_report'          => 'Default_VAT_Report.layout',
    ];
    return $map[$rt] ?? '';
}

function ai_report_role(string $rt): string {
    $map = [
        'trial_balance'       => 'trial_balance',
        'trial_balance_range' => 'trial_balance',
        'income_statement'    => 'income_statement',
        'balance_sheet'       => 'balance_sheet',
        'cash_flow'           => 'cash_flow_statement',
        'vat_report'          => 'vat_report',
    ];
    return $map[$rt] ?? '';
}

function ai_report_valid_date(?string $s): bool {
    return $s !== null && $s !== '' && (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $s);
}

function ai_report_dialog_data(string $rt, array $args): array {
    switch ($rt) {
        case 'trial_balance':
            return ['financial_period_id' => 0, 'start_date' => '2000-01-01', 'end_date' => '2099-12-31'];
        case 'trial_balance_range':
            return ['financial_period_id' => 0, 'start_date' => $args['start_date'], 'end_date' => $args['end_date']];
        case 'income_statement':
            return ['financial_period_id' => 0, 'start_date' => $args['start_date'], 'end_date' => $args['end_date']];
        case 'balance_sheet':
            return ['as_of_date' => $args['as_of_date'], 'financial_period_id' => 0];
        case 'cash_flow':
            return ['financial_period_id' => 0, 'start_date' => $args['start_date'], 'end_date' => $args['end_date']];
        case 'vat_report':
            return ['vat_period_id' => (int)($args['vat_period_id'] ?? 0), 'start_date' => (string)($args['start_date'] ?? ''), 'end_date' => (string)($args['end_date'] ?? '')];
        default:
            return [];
    }
}

function ai_report_file_name(string $rt, array $args): string {
    switch ($rt) {
        case 'trial_balance':
            return 'Trial Balance (All Time).pdf';
        case 'trial_balance_range':
            return 'Trial Balance ' . $args['start_date'] . ' - ' . $args['end_date'] . '.pdf';
        case 'income_statement':
            return 'Income Statement ' . $args['start_date'] . ' to ' . $args['end_date'] . '.pdf';
        case 'balance_sheet':
            return 'Balance Sheet ' . $args['as_of_date'] . '.pdf';
        case 'cash_flow':
            return 'Cash Flow ' . $args['start_date'] . ' to ' . $args['end_date'] . '.pdf';
        case 'vat_report':
            if (!empty($args['vat_period_id'])) {
                return 'VAT Report (Period ' . (int)$args['vat_period_id'] . ').pdf';
            }
            return 'VAT Report ' . ($args['start_date'] ?? '') . ' to ' . ($args['end_date'] ?? '') . '.pdf';
        default:
            return 'Report.pdf';
    }
}

function ai_token_encode(array $payload): string {
    return rtrim(strtr(base64_encode((string)json_encode($payload)), '+/', '-_'), '=');
}

function ai_token_decode(string $tok): ?array {
    $s = strtr($tok, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) { $s .= str_repeat('=', 4 - $pad); }
    $raw = base64_decode($s, true);
    if ($raw === false) { return null; }
    $p = json_decode($raw, true);
    return is_array($p) ? $p : null;
}

function ai_action_generate_report_pdf(PDO $pdo, array $args, int $userId): array {
    $rt = (string)($args['report_type'] ?? '');
    if (ai_report_layout_file($rt) === '') {
        return ['ok' => false, 'message' => 'Unknown report type. Expected one of: trial_balance, trial_balance_range, income_statement, balance_sheet, cash_flow, vat_report.'];
    }
    $role = ai_report_role($rt);
    if ($role === '' || !hasRole($role)) {
        return ['ok' => false, 'message' => 'You need the ' . $role . ' role to generate a ' . $rt . ' PDF.'];
    }
    $sd = (string)($args['start_date'] ?? '');
    $ed = (string)($args['end_date'] ?? '');
    $asOf = (string)($args['as_of_date'] ?? '');
    switch ($rt) {
        case 'trial_balance':
            break;
        case 'trial_balance_range':
        case 'income_statement':
        case 'cash_flow':
            if (!ai_report_valid_date($sd) || !ai_report_valid_date($ed)) {
                return ['ok' => false, 'message' => 'start_date and end_date are required as YYYY-MM-DD for ' . $rt . '.'];
            }
            if (strtotime($sd) > strtotime($ed)) {
                return ['ok' => false, 'message' => 'start_date must be on or before end_date.'];
            }
            break;
        case 'balance_sheet':
            if (!ai_report_valid_date($asOf)) {
                return ['ok' => false, 'message' => 'as_of_date is required as YYYY-MM-DD for balance_sheet.'];
            }
            break;
        case 'vat_report':
            $vp = (int)($args['vat_period_id'] ?? 0);
            if ($vp <= 0 && !(ai_report_valid_date($sd) && ai_report_valid_date($ed))) {
                return ['ok' => false, 'message' => 'vat_report needs either a vat_period_id (>0) or both start_date and end_date (YYYY-MM-DD).'];
            }
            if (ai_report_valid_date($sd) && ai_report_valid_date($ed) && strtotime($sd) > strtotime($ed)) {
                return ['ok' => false, 'message' => 'start_date must be on or before end_date.'];
            }
            break;
    }
    require_once __DIR__ . '/core_actions.php';
    $readArgs = [];
    switch ($rt) {
        case 'trial_balance':       $readArgs = []; break;
        case 'trial_balance_range': $readArgs = ['start_date' => $sd, 'end_date' => $ed]; break;
        case 'income_statement':    $readArgs = ['start_date' => $sd, 'end_date' => $ed]; break;
        case 'balance_sheet':       $readArgs = ['as_of_date' => $asOf]; break;
        case 'cash_flow':           $readArgs = ['start_date' => $sd, 'end_date' => $ed]; break;
        case 'vat_report':          $readArgs = ['vat_period_id' => (int)($args['vat_period_id'] ?? 0), 'start_date' => $sd, 'end_date' => $ed]; break;
    }
    $fnName = 'ai_action_' . $rt;
    $read = $fnName($pdo, $readArgs, $userId);
    if (empty($read['ok'])) {
        return ['ok' => false, 'message' => 'Could not build the report: ' . ($read['message'] ?? 'unknown error')];
    }
    $dd = ai_report_dialog_data($rt, $args);
    $fileName = ai_report_file_name($rt, $args);
    $token = ai_token_encode([
        'rt'  => $rt,
        'dd'  => $dd,
        'fn'  => $fileName,
        'exp' => time() + 7200,
    ]);
    $url = 'ai_chat.php?ajax=download_report&t=' . $token;
    $preview = (string)($read['preview'] ?? '');
    $preview .= "\n\n[⬇ Download PDF](" . $url . ")";
    return [
        'ok'           => true,
        'result'       => $read['result'] ?? [],
        'preview'      => $preview,
        'download_url' => $url,
        'file_name'    => $fileName,
        'message'      => 'PDF ready: ' . $fileName . ' (link valid 2 hours).',
    ];
}