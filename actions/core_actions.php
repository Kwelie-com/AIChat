<?php
require_once CORE_PATH . 'accounts.php';
require_once CORE_PATH . 'financial_periods.php';
require_once CORE_PATH . 'financial_reports.php';
require_once CORE_PATH . 'vat_rates.php';
require_once CORE_PATH . 'vat_periods.php';
require_once CORE_PATH . 'journal_entries.php';
require_once CORE_PATH . 'transactions.php';
require_once __DIR__ . '/report_actions.php';

function ai_action_list_accounts(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    if (isset($args['account_type']) && $args['account_type'] !== '') {
        $filters['account_type'] = $args['account_type'];
    }
    $rows = listAccounts($pdo, $filters);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'code' => $r['code'],
            'name' => $r['name'],
            'account_type' => $r['account_type'],
            'parent' => $r['parent'],
        ];
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' accounts'];
}

function ai_action_get_open_period(PDO $pdo, array $args, int $userId): array {
    $period = getCurrentOpenPeriod($pdo);
    if (!$period) {
        return ['ok' => true, 'result' => null, 'message' => 'No open financial period covers today'];
    }
    return ['ok' => true, 'result' => [
        'id' => $period['id'],
        'name' => $period['name'],
        'start_date' => $period['start_date'],
        'end_date' => $period['end_date'],
    ], 'message' => 'Open period: ' . $period['name']];
}

function ai_action_get_date_time(PDO $pdo, array $args, int $userId): array {
    return ['ok' => true, 'result' => [
        'date'        => date('Y-m-d'),
        'time'        => date('H:i:s'),
        'datetime'    => date('Y-m-d H:i:s'),
        'day_of_week' => date('l'),
        'timezone'    => date_default_timezone_get(),
    ], 'message' => 'Today is ' . date('Y-m-d') . ' (' . date('l') . '), time ' . date('H:i:s') . ' ' . date_default_timezone_get()];
}

function ai_action_list_periods(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    if (array_key_exists('is_closed', $args)) {
        $filters['is_closed'] = $args['is_closed'] ? 1 : 0;
    }
    $rows = listFinancialPeriods($pdo, $filters);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => $r['id'],
            'name' => $r['name'],
            'start_date' => $r['start_date'],
            'end_date' => $r['end_date'],
            'is_closed' => !empty($r['is_closed']),
        ];
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' periods'];
}

function ai_action_trial_balance(PDO $pdo, array $args, int $userId): array {
    $tb = calculateTrialBalance($pdo);
    return ['ok' => true, 'result' => $tb, 'preview' => ai_report_markdown('trial_balance', $tb), 'message' => 'Trial balance (all movements to date)'];
}

function ai_action_trial_balance_range(PDO $pdo, array $args, int $userId): array {
    $tb = calculateTrialBalanceForDateRange($pdo, $args['start_date'], $args['end_date']);
    return ['ok' => true, 'result' => $tb, 'preview' => ai_report_markdown('trial_balance_range', $tb), 'message' => 'Trial balance ' . $args['start_date'] . ' to ' . $args['end_date']];
}

function ai_action_income_statement(PDO $pdo, array $args, int $userId): array {
    $is = generateIncomeStatement($pdo, $args['start_date'], $args['end_date']);
    return ['ok' => true, 'result' => $is, 'preview' => ai_report_markdown('income_statement', $is), 'message' => 'Income statement ' . $args['start_date'] . ' to ' . $args['end_date']];
}

function ai_action_balance_sheet(PDO $pdo, array $args, int $userId): array {
    $asOf = $args['as_of_date'];
    $bs = generateBalanceSheet($pdo, $asOf);
    $yearStart = date('Y-01-01', strtotime($asOf));
    $is = generateIncomeStatement($pdo, $yearStart, $asOf);
    $totRev = 0.0; $totExp = 0.0;
    foreach ($is as $acct) {
        $t = strtolower((string)($acct['account_type'] ?? ''));
        if (in_array($t, ['revenue', 'income'], true)) {
            $totRev += (float)$acct['total_amount'];
        } elseif ($t === 'expense') {
            $totExp += (float)$acct['total_amount'];
        }
    }
    $netIncome = $totRev - $totExp;
    $niIdx = null;
    foreach ($bs as $idx => $acc) {
        if (isset($acc['code']) && $acc['code'] === NET_INCOME_ACC_CODE) {
            $niIdx = $idx;
            break;
        }
    }
    if ($niIdx !== null) {
        $bs[$niIdx]['total_amount'] = $netIncome;
        $bs[$niIdx]['name'] = 'Net Income (Temporary)';
    } else {
        $bs[] = ['account_type' => 'Equity', 'code' => NET_INCOME_ACC_CODE, 'name' => 'Net Income (Temporary)', 'parent' => null, 'total_debit' => 0, 'total_credit' => 0, 'total_amount' => $netIncome];
    }
    return ['ok' => true, 'result' => $bs, 'preview' => ai_report_markdown('balance_sheet', $bs), 'message' => 'Balance sheet as of ' . $asOf];
}

function ai_action_cash_flow(PDO $pdo, array $args, int $userId): array {
    $cf = generateCashFlowStatement($pdo, $args['start_date'], $args['end_date']);
    $cat = empty($cf) ? null : ai_cash_flow_categorize($pdo, $cf);
    return ['ok' => true, 'result' => $cf, 'preview' => $cat ? ai_report_markdown('cash_flow', $cat) : null, 'message' => 'Cash flow ' . $args['start_date'] . ' to ' . $args['end_date']];
}

function ai_action_vat_report(PDO $pdo, array $args, int $userId): array {
    $vatPeriodId = null;
    $startDate = null;
    $endDate = null;
    if (!empty($args['vat_period_id'])) {
        $vatPeriodId = (int)$args['vat_period_id'];
    } elseif (!empty($args['start_date']) && !empty($args['end_date'])) {
        $startDate = $args['start_date'];
        $endDate = $args['end_date'];
    }
    $vr = generateVATReport($pdo, $vatPeriodId, $startDate, $endDate);
    return ['ok' => true, 'result' => $vr, 'preview' => ai_report_markdown('vat_report', $vr), 'message' => 'VAT report'];
}


function ai_action_list_vat_rates(PDO $pdo, array $args, int $userId): array {
    $rows = listVATRates($pdo, []);
    if ($rows === false) { return ['ok' => false, 'message' => 'Could not read the VAT rates.']; }
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => (int)$r['id'],
            'rate_name' => $r['rate_name'],
            'rate_value' => (float)$r['rate_value'],
            'is_default' => !empty($r['is_default']),
        ];
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' VAT rate(s)'];
}

function ai_action_list_vat_periods(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    if (array_key_exists('is_closed', $args)) {
        $filters['status'] = $args['is_closed'] ? 'closed' : 'open';
    }
    $rows = listVATPeriods($pdo, $filters);
    $out = [];
    foreach ($rows as $r) {
        $status = (string)($r['status'] ?? '');
        $out[] = [
            'id' => (int)$r['id'],
            'name' => $r['name'],
            'start_date' => $r['start_date'],
            'end_date' => $r['end_date'],
            'status' => $status,
            'is_closed' => ($status === 'closed'),
        ];
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' VAT period(s)'];
}

function ai_action_list_journal_entries(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    if (!empty($args['financial_period_id'])) $filters['financial_period_id'] = (int)$args['financial_period_id'];
    if (!empty($args['date_from']))           $filters['date_from'] = $args['date_from'];
    if (!empty($args['date_to']))             $filters['date_to'] = $args['date_to'];
    $rows = listJournalEntries($pdo, $filters);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => (int)$r['id'],
            'description' => $r['description'],
            'date' => $r['date'],
            'financial_period_id' => (int)$r['financial_period_id'],
            'created_by' => (int)$r['created_by'],
            'is_closing' => !empty($r['is_closing']),
            'is_opening' => !empty($r['is_opening']),
        ];
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' journal entr' . (count($out) == 1 ? 'y' : 'ies')];
}

function ai_action_get_journal_entry(PDO $pdo, array $args, int $userId): array {
    $jeId = (int)($args['journal_entry_id'] ?? 0);
    if ($jeId <= 0) return ['ok' => false, 'message' => 'journal_entry_id is required.'];
    $je = getJournalEntry($pdo, $jeId);
    if (!$je) return ['ok' => false, 'message' => 'Journal entry #' . $jeId . ' was not found.'];
    $lines = listTransactions($pdo, ['journal_entry_id' => $jeId], 1, 200);
    $rows = isset($lines['transactions']) ? $lines['transactions'] : [];
    $lineOut = [];
    foreach ($rows as $t) {
        $lineOut[] = [
            'id' => (int)$t['id'],
            'debit_account' => $t['debit_account'],
            'credit_account' => $t['credit_account'],
            'amount' => (float)$t['amount'],
            'description' => $t['description'],
            'transaction_date' => $t['transaction_date'],
            'vat_rate_id' => isset($t['vat_rates_id']) ? (int)$t['vat_rates_id'] : 0,
        ];
    }
    return ['ok' => true, 'result' => [
        'id' => (int)$je['id'],
        'description' => $je['description'],
        'date' => $je['date'],
        'financial_period_id' => (int)$je['financial_period_id'],
        'created_by' => (int)$je['created_by'],
        'is_closing' => !empty($je['is_closing']),
        'is_opening' => !empty($je['is_opening']),
        'lines' => $lineOut,
    ], 'message' => 'Journal entry #' . $jeId . ' with ' . count($lineOut) . ' line(s)'];
}

function ai_action_list_transactions(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    foreach (['journal_entry_id', 'debit_account', 'credit_account', 'description'] as $k) {
        if (isset($args[$k]) && $args[$k] !== '' && $args[$k] !== null) $filters[$k] = $args[$k];
    }
    if (!empty($args['start_date']) && !empty($args['end_date'])) {
        $filters['start_date'] = $args['start_date'];
        $filters['end_date'] = $args['end_date'];
    }
    if (isset($args['amount_min']) && isset($args['amount_max'])) {
        $filters['amount_min'] = $args['amount_min'];
        $filters['amount_max'] = $args['amount_max'];
    }
    $page = isset($args['page']) && (int)$args['page'] > 0 ? (int)$args['page'] : 1;
    $pageSize = isset($args['page_size']) && (int)$args['page_size'] > 0 ? (int)$args['page_size'] : 20;
    $res = listTransactions($pdo, $filters, $page, $pageSize);
    if (!isset($res['transactions'])) {
        return ['ok' => false, 'message' => 'Could not read the transactions.'];
    }
    $out = [];
    foreach ($res['transactions'] as $t) {
        $out[] = [
            'id' => (int)$t['id'],
            'journal_entry_id' => (int)$t['journal_entry_id'],
            'debit_account' => $t['debit_account'],
            'credit_account' => $t['credit_account'],
            'amount' => (float)$t['amount'],
            'description' => $t['description'],
            'transaction_date' => $t['transaction_date'],
            'vat_rate_id' => isset($t['vat_rates_id']) ? (int)$t['vat_rates_id'] : 0,
        ];
    }
    return ['ok' => true, 'result' => [
        'transactions' => $out,
        'total_count' => (int)($res['total_count'] ?? 0),
        'current_page' => (int)($res['current_page'] ?? $page),
        'page_size' => (int)($res['page_size'] ?? $pageSize),
        'total_pages' => (int)($res['total_pages'] ?? 0),
    ], 'message' => (int)($res['total_count'] ?? 0) . ' transaction(s) (page ' . (int)($res['current_page'] ?? $page) . '/' . (int)($res['total_pages'] ?? 0) . ')'];
}

function ai_action_get_transaction(PDO $pdo, array $args, int $userId): array {
    $txId = (int)($args['transaction_id'] ?? 0);
    if ($txId <= 0) return ['ok' => false, 'message' => 'transaction_id is required.'];
    $t = getTransaction($pdo, $txId);
    if (!$t) return ['ok' => false, 'message' => 'Transaction #' . $txId . ' was not found.'];
    return ['ok' => true, 'result' => [
        'id' => (int)$t['id'],
        'journal_entry_id' => (int)$t['journal_entry_id'],
        'debit_account' => $t['debit_account'],
        'credit_account' => $t['credit_account'],
        'amount' => (float)$t['amount'],
        'description' => $t['description'],
        'transaction_date' => $t['transaction_date'],
        'period_id' => (int)$t['period_id'],
        'vat_rate_id' => isset($t['vat_rates_id']) ? (int)$t['vat_rates_id'] : 0,
    ], 'message' => 'Transaction #' . $txId];
}