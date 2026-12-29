<?php

require_once CORE_PATH . 'accounts.php';
require_once CORE_PATH . 'financial_periods.php';
require_once CORE_PATH . 'journal_entries.php';
require_once CORE_PATH . 'transactions.php';
require_once CORE_PATH . 'vat_rates.php';
require_once CORE_PATH . 'vat_periods.php';

function ai_account_is_module_owned(PDO $pdo, string $code): bool {
    $a = getAccount($pdo, $code);
    return !empty($a) && (int)($a['module_id'] ?? 0) !== 0;
}

function ai_module_owned_guard_message(PDO $pdo, string $debit, string $credit, bool $isOpening): ?string {
    $drOwned = ai_account_is_module_owned($pdo, $debit);
    $crOwned = ai_account_is_module_owned($pdo, $credit);
    if (!$drOwned && !$crOwned) return null;
    if ($isOpening) return null;
    $bad = $drOwned ? $debit : $credit;
    return "Account '$bad' is owned by a module (module_id != 0) and can't be posted to from core — use that module's own screen to move money in or out of it.";
}

function ai_action_create_transaction(PDO $pdo, array $args, int $userId): array {
    $debit       = trim((string)($args['debit_account'] ?? ''));
    $credit      = trim((string)($args['credit_account'] ?? ''));
    $amount      = (float)($args['amount'] ?? 0);
    $description = trim((string)($args['description'] ?? ''));
    $date        = trim((string)($args['date'] ?? ''));
    $vatRatesId  = (int)($args['vat_rate_id'] ?? 0);

    if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'message' => 'Invalid date — use YYYY-MM-DD.'];
    }
    if ($description === '') {
        return ['ok' => false, 'message' => 'A description is required.'];
    }
    if ($amount <= 0) {
        return ['ok' => false, 'message' => 'Amount must be greater than zero.'];
    }
    if ($debit === '' || $credit === '') {
        return ['ok' => false, 'message' => 'Both debit_account and credit_account are required.'];
    }
    if ($debit === $credit) {
        return ['ok' => false, 'message' => 'Debit and credit accounts cannot be the same.'];
    }
    if (!getAccount($pdo, $debit) || !getAccount($pdo, $credit)) {
        return ['ok' => false, 'message' => "Invalid account code: debit '$debit' or credit '$credit' does not exist."];
    }
    $guardMsg = ai_module_owned_guard_message($pdo, $debit, $credit, false);
    if ($guardMsg !== null) {
        return ['ok' => false, 'message' => $guardMsg];
    }

    $periodId = getFinancialPeriodIdByDate($pdo, $date);
    if ($periodId === null) {
        $open = getCurrentOpenPeriod($pdo);
        $periodId = $open ? (int)$open['id'] : 0;
    }
    if ($periodId <= 0) {
        return ['ok' => false, 'message' => 'No financial period covers the transaction date (' . $date . '). Open a period first.'];
    }

    $meta = json_encode(['source' => 'ai_chat']);

    $jeId = createJournalEntry($pdo, $description, $date, $periodId, $userId);
    if ($jeId <= 0) {
        return ['ok' => false, 'message' => 'Failed to create the journal entry — the date may fall in a closed financial period or a closed VAT period, or the description is invalid.'];
    }
    $txId = createTransaction($pdo, $jeId, $debit, $credit, $amount, $description, $date, $periodId, $userId, 0, $vatRatesId, $meta);
    if ($txId <= 0) {
        return ['ok' => false, 'result' => ['journal_entry_id' => $jeId], 'message' => 'The journal entry header #' . $jeId . ' was created, but the transaction line was rejected (a closed VAT period, an invalid VAT rate, or a period constraint). Resolve the line manually or re-ask.'];
    }

    return ['ok' => true, 'result' => ['journal_entry_id' => $jeId, 'transaction_id' => $txId], 'message' => 'Posted transaction #' . $txId . ' (journal entry #' . $jeId . ').'];
}

function ai_action_create_journal(PDO $pdo, array $args, int $userId): array {
    $description = trim((string)($args['description'] ?? ''));
    $date        = trim((string)($args['date'] ?? ''));
    $lines       = $args['lines'] ?? [];
    $isOpening   = !empty($args['is_opening']);

    if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'message' => 'Invalid date — use YYYY-MM-DD.'];
    }
    if ($description === '') {
        return ['ok' => false, 'message' => 'A description is required.'];
    }
    if (!is_array($lines) || count($lines) === 0) {
        return ['ok' => false, 'message' => 'A journal entry needs at least one line.'];
    }

    foreach ($lines as $i => $line) {
        $dr  = trim((string)($line['debit_account'] ?? ''));
        $cr  = trim((string)($line['credit_account'] ?? ''));
        $amt = (float)($line['amount'] ?? 0);
        if ($dr === '' || $cr === '') {
            return ['ok' => false, 'message' => 'Line ' . ($i + 1) . ': debit_account and credit_account are required.'];
        }
        if ($dr === $cr) {
            return ['ok' => false, 'message' => 'Line ' . ($i + 1) . ': debit and credit accounts cannot be the same.'];
        }
        if ($amt <= 0) {
            return ['ok' => false, 'message' => 'Line ' . ($i + 1) . ': amount must be greater than zero.'];
        }
        if (!getAccount($pdo, $dr) || !getAccount($pdo, $cr)) {
            return ['ok' => false, 'message' => 'Line ' . ($i + 1) . ": invalid account code ('$dr' or '$cr') does not exist."];
        }
        $guardMsg = ai_module_owned_guard_message($pdo, $dr, $cr, $isOpening);
        if ($guardMsg !== null) {
            return ['ok' => false, 'message' => 'Line ' . ($i + 1) . ': ' . $guardMsg];
        }
    }

    $periodId = getFinancialPeriodIdByDate($pdo, $date);
    if ($periodId === null) {
        $open = getCurrentOpenPeriod($pdo);
        $periodId = $open ? (int)$open['id'] : 0;
    }
    if ($periodId <= 0) {
        return ['ok' => false, 'message' => 'No financial period covers the journal date (' . $date . '). Open a period first.'];
    }

    $meta = json_encode(['source' => 'ai_chat']);

    $jeId = createJournalEntry($pdo, $description, $date, $periodId, $userId);
    if ($jeId <= 0) {
        return ['ok' => false, 'message' => 'Failed to create the journal entry — the date may fall in a closed financial period or a closed VAT period, or the description is invalid.'];
    }


    $count = 0;
    foreach ($lines as $i => $line) {
        $dr       = trim((string)($line['debit_account'] ?? ''));
        $cr       = trim((string)($line['credit_account'] ?? ''));
        $amt      = (float)($line['amount'] ?? 0);
        $lineDesc = trim((string)($line['description'] ?? '')) ?: $description;
        $vatRatesId = (int)($line['vat_rate_id'] ?? 0);

        $txId = createTransaction($pdo, $jeId, $dr, $cr, $amt, $lineDesc, $date, $periodId, $userId, 0, $vatRatesId, $meta);
        if ($txId <= 0) {
            return ['ok' => false, 'result' => ['journal_entry_id' => $jeId, 'transaction_count' => $count], 'message' => 'Line ' . ($i + 1) . ' failed after ' . $count . ' line(s) were posted to journal entry #' . $jeId . ' (a closed VAT period, an invalid VAT rate, or a period constraint). Resolve the remaining lines manually or re-ask.'];
        }
        $count++;
    }

    return ['ok' => true, 'result' => ['journal_entry_id' => $jeId, 'transaction_count' => $count], 'message' => 'Posted journal entry #' . $jeId . ' with ' . $count . ' transaction line(s).'];
}

function ai_action_close_period(PDO $pdo, array $args, int $userId): array {
    $periodId = (int)($args['period_id'] ?? 0);
    if ($periodId <= 0) {
        $open = getCurrentOpenPeriod($pdo);
        $periodId = $open ? (int)$open['id'] : 0;
    }
    if ($periodId <= 0) {
        return ['ok' => false, 'message' => 'No open financial period to close.'];
    }

    $period = getFinancialPeriod($pdo, $periodId);
    if (empty($period)) {
        return ['ok' => false, 'message' => 'Period #' . $periodId . ' was not found.'];
    }
    $periodLabel = (string)($period['name'] ?? ('period #' . $periodId)) . ' (' . $period['start_date'] . ' to ' . $period['end_date'] . ')';

    $unallocCode = defined('UNALLOCATED_ACC_CODE') ? UNALLOCATED_ACC_CODE : '1300';
    $close = closeFinancialPeriod($pdo, $periodId, $userId);
    if (empty($close['success'])) {
        $reason = (string)($close['message'] ?? 'unknown reason');
        return ['ok' => false, 'message' => 'Close failed: ' . $reason . '. Common causes: an overlapping VAT period is still open, or the unallocated account (' . $unallocCode . ') has a non-zero balance.'];
    }

    $open = createOpeningBalancesJournal($pdo, $periodId, $userId);
    if (empty($open['success'])) {
        $reason = (string)($open['message'] ?? 'unknown reason');
        return ['ok' => false, 'result' => ['closed_period_id' => $periodId], 'message' => 'Period ' . $periodLabel . ' was closed, but opening the next period failed: ' . $reason . '. Open the next period manually via Year-End Close.'];
    }

    $newPeriodId = (int)($open['new_period_id'] ?? 0);
    return ['ok' => true, 'result' => ['closed_period_id' => $periodId, 'new_period_id' => $newPeriodId], 'message' => 'Closed period ' . $periodLabel . ' and opened the next period (#' . $newPeriodId . ').'];
}



function ai_action_create_account(PDO $pdo, array $args, int $userId): array {
    $code = trim((string)($args['code'] ?? ''));
    $name = trim((string)($args['name'] ?? ''));
    $type = trim((string)($args['account_type'] ?? ''));
    $description = trim((string)($args['description'] ?? ''));
    $parent = trim((string)($args['parent'] ?? ''));
    if ($code === '' || $name === '' || $type === '') {
        return ['ok' => false, 'message' => 'code, name, and account_type are required.'];
    }
    $valid = ['asset', 'liability', 'equity', 'revenue', 'expense'];
    if (!in_array(strtolower($type), $valid, true)) {
        return ['ok' => false, 'message' => 'account_type must be one of Asset, Liability, Equity, Revenue, Expense (case-insensitive).'];
    }
    if (getAccount($pdo, $code)) {
        return ['ok' => false, 'message' => "Account code '$code' already exists."];
    }
    if ($parent !== '' && !getAccount($pdo, $parent)) {
        return ['ok' => false, 'message' => "Parent account '$parent' does not exist."];
    }
    $parentArg = $parent !== '' ? $parent : null;
    $ok = createAccount($pdo, $code, $name, $type, $userId, $description, $parentArg, false);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to create account '$code' (the account_type may not match a defined account_types row, or the parent is incompatible)."];
    }
    return ['ok' => true, 'result' => ['code' => $code], 'message' => "Created account $code '$name' ($type)" . ($parentArg ? ' under ' . $parentArg : '') . '.'];
}

function ai_action_edit_account(PDO $pdo, array $args, int $userId): array {
    $code = trim((string)($args['code'] ?? ''));
    $name = trim((string)($args['name'] ?? ''));
    $description = trim((string)($args['description'] ?? ''));
    if ($code === '' || $name === '') {
        return ['ok' => false, 'message' => 'code and name are required.'];
    }
    if (!getAccount($pdo, $code)) {
        return ['ok' => false, 'message' => "Account '$code' does not exist."];
    }
    $ok = updateAccount($pdo, $code, $name, $description, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to update account '$code'."];
    }
    return ['ok' => true, 'result' => ['code' => $code], 'message' => "Updated account $code to '$name'."];
}

function ai_action_delete_account(PDO $pdo, array $args, int $userId): array {
    $code = trim((string)($args['code'] ?? ''));
    if ($code === '') {
        return ['ok' => false, 'message' => 'code is required.'];
    }
    $account = getAccount($pdo, $code);
    if (!$account) {
        return ['ok' => false, 'message' => "Account '$code' does not exist."];
    }
    if (!empty($account['is_system'])) {
        return ['ok' => false, 'message' => 'System accounts cannot be deleted.'];
    }
    $children = $pdo->prepare("SELECT COUNT(*) FROM accounts WHERE parent = ?");
    $children->execute([$code]);
    if ((int)$children->fetchColumn() > 0) {
        return ['ok' => false, 'message' => "Cannot delete account [$code] {$account['name']} because it has child accounts. Delete or re-parent the children first."];
    }
    $txns = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE debit_account = ? OR credit_account = ?");
    $txns->execute([$code, $code]);
    if ((int)$txns->fetchColumn() > 0) {
        return ['ok' => false, 'message' => "Cannot delete account [$code] {$account['name']} because it has associated transactions."];
    }
    $ok = deleteAccount($pdo, $code, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to delete account '$code' (it may have a non-zero balance, or a module blocked the deletion via the ACCOUNT_BEFORE_DELETE hook)."];
    }
    return ['ok' => true, 'result' => ['code' => $code], 'message' => "Deleted account $code '{$account['name']}'."];
}


function ai_action_create_vat_rate(PDO $pdo, array $args, int $userId): array {
    $rateName = trim((string)($args['rate_name'] ?? ''));
    $rateValue = $args['rate_value'] ?? null;
    $isDefault = !empty($args['is_default']);
    if ($rateName === '') {
        return ['ok' => false, 'message' => 'rate_name is required.'];
    }
    if (!is_numeric($rateValue) || (float)$rateValue < 0) {
        return ['ok' => false, 'message' => 'rate_value must be a non-negative number (a percentage, e.g. 15 for 15%).'];
    }
    $id = createVATRate($pdo, $rateName, (float)$rateValue, $userId, $isDefault ? 1 : 0);
    if (!$id) {
        return ['ok' => false, 'message' => "Failed to create VAT rate '$rateName' — a non-deleted rate with that name may already exist."];
    }
    return ['ok' => true, 'result' => ['vat_rate_id' => (int)$id], 'message' => "Created VAT rate '$rateName' at " . number_format((float)$rateValue, 2) . '%' . ($isDefault ? ' (set as default)' : '') . '.'];
}

function ai_action_edit_vat_rate(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_rate_id'] ?? 0);
    $rateName = trim((string)($args['rate_name'] ?? ''));
    $rateValue = $args['rate_value'] ?? null;
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_rate_id is required.'];
    if ($rateName === '') return ['ok' => false, 'message' => 'rate_name is required.'];
    if (!is_numeric($rateValue) || (float)$rateValue < 0) {
        return ['ok' => false, 'message' => 'rate_value must be a non-negative number.'];
    }
    if (!getVATRate($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT rate #$id was not found."];
    }
    $ok = updateVATRate($pdo, $id, $rateName, (float)$rateValue, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to update VAT rate #$id (the name may already be in use)."];
    }
    return ['ok' => true, 'result' => ['vat_rate_id' => $id], 'message' => "Updated VAT rate #$id to '$rateName' at " . number_format((float)$rateValue, 2) . '%.'];
}

function ai_action_delete_vat_rate(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_rate_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_rate_id is required.'];
    if (!getVATRate($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT rate #$id was not found."];
    }
    $ref = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE vat_rates_id = ?");
    $ref->execute([$id]);
    if ((int)$ref->fetchColumn() > 0) {
        return ['ok' => false, 'message' => "Cannot delete VAT rate #$id — it is referenced by one or more transactions. Remove the rate from those transactions first."];
    }
    $ok = deleteVATRate($pdo, $id, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to delete VAT rate #$id."];
    }
    return ['ok' => true, 'result' => ['vat_rate_id' => $id], 'message' => "Deleted VAT rate #$id."];
}

function ai_action_set_default_vat_rate(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_rate_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_rate_id is required.'];
    if (!getVATRate($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT rate #$id was not found."];
    }
    $ok = setDefaultVATRate($pdo, $id, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to set VAT rate #$id as the default."];
    }
    return ['ok' => true, 'result' => ['vat_rate_id' => $id], 'message' => "Set VAT rate #$id as the default."];
}


function ai_action_create_vat_period(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['name'] ?? ''));
    $startDate = trim((string)($args['start_date'] ?? ''));
    $endDate = trim((string)($args['end_date'] ?? ''));
    if ($name === '') return ['ok' => false, 'message' => 'name is required.'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        return ['ok' => false, 'message' => 'start_date and end_date must be YYYY-MM-DD.'];
    }
    if ($endDate <= $startDate) {
        return ['ok' => false, 'message' => 'end_date must be after start_date.'];
    }
    $id = createVATPeriod($pdo, $name, $startDate, $endDate, $userId);
    if ($id <= 0) {
        return ['ok' => false, 'message' => "Failed to create VAT period '$name' (the range may overlap an existing VAT period)."];
    }
    return ['ok' => true, 'result' => ['vat_period_id' => (int)$id], 'message' => "Created VAT period '$name' ($startDate to $endDate)."];
}

function ai_action_edit_vat_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_period_id'] ?? 0);
    $name = trim((string)($args['name'] ?? ''));
    $startDate = trim((string)($args['start_date'] ?? ''));
    $endDate = trim((string)($args['end_date'] ?? ''));
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_period_id is required.'];
    if ($name === '') return ['ok' => false, 'message' => 'name is required.'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        return ['ok' => false, 'message' => 'start_date and end_date must be YYYY-MM-DD.'];
    }
    if (!getVATPeriod($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT period #$id was not found."];
    }
    $ok = updateVATPeriod($pdo, $id, $name, $startDate, $endDate, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to update VAT period #$id — VAT transactions may fall outside the new date range."];
    }
    return ['ok' => true, 'result' => ['vat_period_id' => $id], 'message' => "Updated VAT period #$id to '$name' ($startDate to $endDate)."];
}

function ai_action_close_vat_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_period_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_period_id is required.'];
    if (!getVATPeriod($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT period #$id was not found."];
    }
    $r = closeVATPeriod($pdo, $id, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to close VAT period #$id: " . (string)($r['message'] ?? 'unknown reason') . '.'];
    }
    return ['ok' => true, 'result' => ['vat_period_id' => $id], 'message' => "Closed VAT period #$id (settlement journal entry posted)."];
}

function ai_action_reopen_vat_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_period_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_period_id is required.'];
    if (!getVATPeriod($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT period #$id was not found."];
    }
    $r = reopenVATPeriod($pdo, $id, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to reopen VAT period #$id: " . (string)($r['message'] ?? 'unknown reason') . '.'];
    }
    return ['ok' => true, 'result' => ['vat_period_id' => $id], 'message' => "Reopened VAT period #$id (settlement transactions deleted)."];
}

function ai_action_delete_vat_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['vat_period_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'vat_period_id is required.'];
    if (!getVATPeriod($pdo, $id)) {
        return ['ok' => false, 'message' => "VAT period #$id was not found."];
    }
    $r = deleteVATPeriod($pdo, $id, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to delete VAT period #$id: " . (string)($r['message'] ?? 'VAT transactions may exist in this period') . '.'];
    }
    return ['ok' => true, 'result' => ['vat_period_id' => $id], 'message' => "Deleted VAT period #$id."];
}


function ai_action_create_financial_period(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['name'] ?? ''));
    $startDate = trim((string)($args['start_date'] ?? ''));
    $endDate = trim((string)($args['end_date'] ?? ''));
    if ($name === '') return ['ok' => false, 'message' => 'name is required.'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        return ['ok' => false, 'message' => 'start_date and end_date must be YYYY-MM-DD.'];
    }
    $r = createFinancialPeriod($pdo, $name, $startDate, $endDate, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to create financial period '$name': " . (string)($r['message'] ?? 'unknown reason') . '.'];
    }
    return ['ok' => true, 'result' => ['name' => $name, 'start_date' => $startDate, 'end_date' => $endDate], 'message' => "Created financial period '$name' ($startDate to $endDate)."];
}

function ai_action_edit_financial_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['period_id'] ?? 0);
    $name = trim((string)($args['name'] ?? ''));
    $startDate = trim((string)($args['start_date'] ?? ''));
    $endDate = trim((string)($args['end_date'] ?? ''));
    if ($id <= 0) return ['ok' => false, 'message' => 'period_id is required.'];
    if ($name === '') return ['ok' => false, 'message' => 'name is required.'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        return ['ok' => false, 'message' => 'start_date and end_date must be YYYY-MM-DD.'];
    }
    $period = getFinancialPeriod($pdo, $id);
    if (!$period) return ['ok' => false, 'message' => "Financial period #$id was not found."];
    if (!empty($period['is_closed'])) {
        return ['ok' => false, 'message' => "Cannot edit financial period #$id — it is already closed. Reopen it first."];
    }
    $r = updateFinancialPeriod($pdo, $id, $name, $startDate, $endDate, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to update financial period #$id: " . (string)($r['message'] ?? 'unknown reason') . '.'];
    }
    return ['ok' => true, 'result' => ['period_id' => $id], 'message' => "Updated financial period #$id to '$name' ($startDate to $endDate)."];
}

function ai_action_reopen_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['period_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'period_id is required.'];
    if (!getFinancialPeriod($pdo, $id)) {
        return ['ok' => false, 'message' => "Financial period #$id was not found."];
    }
    $r = reopenFinancialPeriod($pdo, $id, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to reopen financial period #$id: " . (string)($r['message'] ?? 'unknown reason') . '.'];
    }
    return ['ok' => true, 'result' => ['period_id' => $id], 'message' => "Reopened financial period #$id."];
}

function ai_action_delete_financial_period(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['period_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'period_id is required.'];
    if (!getFinancialPeriod($pdo, $id)) {
        return ['ok' => false, 'message' => "Financial period #$id was not found."];
    }
    $r = deleteFinancialPeriod($pdo, $id, $userId);
    if (empty($r['success'])) {
        return ['ok' => false, 'message' => "Failed to delete financial period #$id: " . (string)($r['message'] ?? 'transactions may exist in this period') . '.'];
    }
    return ['ok' => true, 'result' => ['period_id' => $id], 'message' => "Deleted financial period #$id."];
}


function ai_action_edit_journal_entry(PDO $pdo, array $args, int $userId): array {
    $jeId = (int)($args['journal_entry_id'] ?? 0);
    $description = trim((string)($args['description'] ?? ''));
    $date = trim((string)($args['date'] ?? ''));
    if ($jeId <= 0) return ['ok' => false, 'message' => 'journal_entry_id is required.'];
    if ($description === '') return ['ok' => false, 'message' => 'A description is required.'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return ['ok' => false, 'message' => 'Invalid date — use YYYY-MM-DD.'];
    $je = getJournalEntry($pdo, $jeId);
    if (!$je) return ['ok' => false, 'message' => "Journal entry #$jeId was not found."];
    if (!empty($je['is_closing'])) return ['ok' => false, 'message' => "Journal entry #$jeId is a system closing entry and cannot be edited."];
    if (!empty($je['is_opening'])) return ['ok' => false, 'message' => "Journal entry #$jeId is a system opening entry and cannot be edited."];
    if (isFinancialPeriodClosed($pdo, (int)$je['financial_period_id'])) {
        return ['ok' => false, 'message' => "Cannot edit journal entry #$jeId — its financial period is closed."];
    }
    if (isDateInClosedVATPeriod($pdo, $date)) {
        return ['ok' => false, 'message' => "Cannot edit journal entry #$jeId — the new date falls in a closed VAT period."];
    }
    $ok = updateJournalEntry($pdo, $jeId, $description, $date, $userId);
    if (!$ok) return ['ok' => false, 'message' => "Failed to update journal entry #$jeId."];
    return ['ok' => true, 'result' => ['journal_entry_id' => $jeId], 'message' => "Updated journal entry #$jeId to '$description' dated $date."];
}

function ai_action_delete_journal_entry(PDO $pdo, array $args, int $userId): array {
    $jeId = (int)($args['journal_entry_id'] ?? 0);
    if ($jeId <= 0) return ['ok' => false, 'message' => 'journal_entry_id is required.'];
    $je = getJournalEntry($pdo, $jeId);
    if (!$je) return ['ok' => false, 'message' => "Journal entry #$jeId was not found."];
    $cs = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE journal_entry_id = ? AND is_deleted = 0");
    $cs->execute([$jeId]);
    $active = (int)$cs->fetchColumn();
    if ($active > 0) {
        return ['ok' => false, 'message' => "Cannot delete journal entry #$jeId — it still has $active active transaction line(s). Delete those lines first (via delete_transaction)."];
    }
    if (!empty($je['is_closing'])) return ['ok' => false, 'message' => "Journal entry #$jeId is a system closing entry and cannot be deleted."];
    if (!empty($je['is_opening'])) return ['ok' => false, 'message' => "Journal entry #$jeId is a system opening entry and cannot be deleted."];
    if (isFinancialPeriodClosed($pdo, (int)$je['financial_period_id'])) {
        return ['ok' => false, 'message' => "Cannot delete journal entry #$jeId — its financial period is closed."];
    }
    if (isDateInClosedVATPeriod($pdo, (string)$je['date'])) {
        return ['ok' => false, 'message' => "Cannot delete journal entry #$jeId — its date falls in a closed VAT period."];
    }
    $ok = deleteJournalEntry($pdo, $jeId, $userId);
    if (!$ok) return ['ok' => false, 'message' => "Failed to delete journal entry #$jeId."];
    return ['ok' => true, 'result' => ['journal_entry_id' => $jeId], 'message' => "Deleted journal entry #$jeId."];
}

function ai_action_delete_transaction(PDO $pdo, array $args, int $userId): array {
    $txId = (int)($args['transaction_id'] ?? 0);
    if ($txId <= 0) return ['ok' => false, 'message' => 'transaction_id is required.'];
    if (!getTransaction($pdo, $txId)) {
        return ['ok' => false, 'message' => "Transaction #$txId was not found."];
    }
    $ok = deleteTransaction($pdo, $txId, $userId);
    if (!$ok) {
        return ['ok' => false, 'message' => "Failed to delete transaction #$txId — it may belong to a system (closing/opening) journal entry, or its financial period / VAT period is closed."];
    }
    return ['ok' => true, 'result' => ['transaction_id' => $txId], 'message' => "Deleted transaction #$txId."];
}