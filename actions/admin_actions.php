<?php

require_once CORE_PATH . 'users.php';
require_once CORE_PATH . 'audit_logs.php';
require_once CORE_PATH . 'error_handling.php';
require_once CORE_PATH . 'theming.php';


function _ai_admin_count_admins(PDO $pdo): int {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.name = 'admin' AND u.is_deleted = 0 AND u.is_auth = 1"
    );
    $stmt->execute();
    return (int)$stmt->fetchColumn();
}

function _ai_admin_user_has_role(PDO $pdo, int $userId, string $roleName): bool {
    $roles = getUserRoles($pdo, $userId);
    return in_array($roleName, $roles, true);
}

function _ai_admin_role_name_to_id_map(PDO $pdo): array {
    $map = [];
    foreach (getAllRoles($pdo) as $r) {
        $map[(string)$r['name']] = (int)$r['id'];
    }
    return $map;
}

function _ai_admin_menu_tree(array $items, $parentId = null): array {
    $branch = [];
    foreach ($items as $item) {
        if ($item['parent_id'] == $parentId) {
            $children = _ai_admin_menu_tree($items, $item['id']);
            if ($children) {
                $item['children'] = $children;
            }
            $branch[] = $item;
        }
    }
    return $branch;
}

function _ai_admin_user_public(PDO $pdo, array $user, bool $withRoleIds = false): array {
    unset($user['password_hash']);
    $user['roles'] = getUserRoles($pdo, (int)$user['id']);
    if ($withRoleIds) {
        $user['role_ids'] = getUserRolesID($pdo, (int)$user['id']);
    }
    return $user;
}


function ai_action_list_users(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    if (isset($args['username']) && $args['username'] !== '') $filters['username'] = trim((string)$args['username']);
    if (isset($args['email']) && $args['email'] !== '') $filters['email'] = trim((string)$args['email']);
    $users = listUsers($pdo, $filters);
    if (!is_array($users)) $users = [];
    $out = [];
    foreach ($users as $u) {
        $out[] = _ai_admin_user_public($pdo, $u);
    }
    return ['ok' => true, 'result' => ['users' => $out, 'count' => count($out)], 'message' => count($out) . ' user(s)'];
}

function ai_action_get_user(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['user_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'user_id is required'];
    $u = getUser($pdo, $id);
    if (!$u) return ['ok' => false, 'message' => 'User #' . $id . ' was not found.'];
    return ['ok' => true, 'result' => _ai_admin_user_public($pdo, $u, true), 'message' => 'User ' . (string)$u['username']];
}

function ai_action_list_roles(PDO $pdo, array $args, int $userId): array {
    $roles = getAllRoles($pdo);
    if (!is_array($roles)) $roles = [];
    $out = [];
    foreach ($roles as $r) {
        $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'is_system' => (int)($r['is_system'] ?? 0)];
    }
    return ['ok' => true, 'result' => ['roles' => $out, 'count' => count($out)], 'message' => count($out) . ' role(s)'];
}


function ai_action_create_user(PDO $pdo, array $args, int $userId): array {
    if (function_exists('saasFeature') && !saasFeature('user_add')) {
        return ['ok' => false, 'message' => 'User accounts are added from your KWELIE client area (it consumes a seat).'];
    }
    $username = trim((string)($args['username'] ?? ''));
    $email    = trim((string)($args['email'] ?? ''));
    $generated = false;
    $password  = (string)($args['password'] ?? '');
    if ($password === '') {
        $password = bin2hex(random_bytes(5));
        $generated = true;
    }
    if ($username === '' || $email === '') {
        return ['ok' => false, 'message' => 'username and email are required'];
    }
    $res = createUser($pdo, $username, $password, $email, $userId);
    if (empty($res['success'])) {
        return ['ok' => false, 'message' => (string)($res['message'] ?? 'Failed to create user')];
    }
    $newId = (int)($res['user_id'] ?? 0);
    $reactivated = stripos((string)$res['message'], 'reactivat') !== false;

    $assigned = [];
    $roleNames = $args['role_names'] ?? [];
    if (is_array($roleNames) && count($roleNames) > 0) {
        $map = _ai_admin_role_name_to_id_map($pdo);
        foreach ($roleNames as $rn) {
            $rn = trim((string)$rn);
            if ($rn === '') continue;
            if (!isset($map[$rn])) {
                return ['ok' => false, 'result' => ['user_id' => $newId, 'generated_password' => $generated ? $password : null],
                    'message' => 'User ' . $username . ' was created but the role "' . $rn . '" does not exist. Assign roles by name from list_roles.'];
            }
            assignUserRole($pdo, $newId, $map[$rn], $userId);
            $assigned[] = $rn;
        }
    }

    $msg = ($reactivated ? 'Reactivated' : 'Created') . ' user ' . $username . ' (#' . $newId . ')';
    if ($assigned) $msg .= ' with role(s): ' . implode(', ', $assigned);
    $result = ['user_id' => $newId, 'username' => $username, 'email' => $email, 'roles' => $assigned];
    if ($generated) {
        $result['generated_password'] = $password;
        $msg .= '. A temporary password was generated — give it to the user and require a reset on first login.';
    }
    return ['ok' => true, 'result' => $result, 'message' => $msg . '.'];
}

function ai_action_edit_user(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['user_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'user_id is required'];
    $target = getUser($pdo, $id);
    if (!$target) return ['ok' => false, 'message' => 'User #' . $id . ' was not found.'];

    $data = [];
    if (isset($args['username'])) $data['username'] = trim((string)$args['username']);
    if (isset($args['email']))    $data['email']    = trim((string)$args['email']);
    if (isset($args['password']) && (string)$args['password'] !== '') $data['password'] = (string)$args['password'];
    if (isset($args['is_auth']))  $data['is_auth']  = (int)$args['is_auth'];

    if (empty($data)) return ['ok' => false, 'message' => 'Nothing to update — pass at least one of username, email, password, is_auth.'];

    if (array_key_exists('is_auth', $data) && $data['is_auth'] === 0 && _ai_admin_user_has_role($pdo, $id, 'admin')) {
        if (_ai_admin_count_admins($pdo) <= 1) {
            return ['ok' => false, 'message' => 'Cannot de-authorize user #' . $id . ' — they are the last administrator. Grant another user the admin role first.'];
        }
    }

    $ok = updateUser($pdo, $id, $data, $userId);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to update user #' . $id . ' (a duplicate username/email, an invalid field, or a DB error).'];
    $changed = array_keys($data);
    return ['ok' => true, 'result' => ['user_id' => $id, 'changed' => $changed], 'message' => 'Updated user #' . $id . ' (' . (string)$target['username'] . '): ' . implode(', ', $changed) . '.'];
}

function ai_action_delete_user(PDO $pdo, array $args, int $userId): array {
    if (function_exists('saasFeature') && !saasFeature('user_delete')) {
        return ['ok' => false, 'message' => 'User accounts are deleted from your KWELIE client area.'];
    }
    $id = (int)($args['user_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'user_id is required'];
    $target = getUser($pdo, $id);
    if (!$target) return ['ok' => false, 'message' => 'User #' . $id . ' was not found.'];

    if ($id === $userId) {
        return ['ok' => false, 'message' => 'You cannot delete your own account.'];
    }
    if (_ai_admin_user_has_role($pdo, $id, 'admin') && _ai_admin_count_admins($pdo) <= 1) {
        return ['ok' => false, 'message' => 'Cannot delete user #' . $id . ' — they are the last administrator. Grant another user the admin role first.'];
    }

    $ok = deleteUser($pdo, $id, $userId);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to delete user #' . $id . '.'];
    return ['ok' => true, 'result' => ['user_id' => $id, 'deleted' => true], 'message' => 'Deleted user #' . $id . ' (' . (string)$target['username'] . '). The account is deactivated (soft-deleted) and will no longer appear in user lists.'];
}

function ai_action_reset_user_password(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['user_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'user_id is required'];
    $target = getUser($pdo, $id);
    if (!$target) return ['ok' => false, 'message' => 'User #' . $id . ' was not found.'];

    $generated = false;
    $password = (string)($args['password'] ?? '');
    if ($password === '') {
        $password = bin2hex(random_bytes(5));
        $generated = true;
    }
    $ok = updateUser($pdo, $id, ['password' => $password], $userId);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to reset the password for user #' . $id . ' (the password must be at least 8 characters).'];
    $pdo->prepare("UPDATE users SET is_reset = 1, updated_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $id]);

    $result = ['user_id' => $id, 'reset' => true];
    $msg = 'Reset the password for user #' . $id . ' (' . (string)$target['username'] . '); a change is required on next login.';
    if ($generated) {
        $result['generated_password'] = $password;
        $msg .= ' A temporary password was generated — give it to the user.';
    }
    return ['ok' => true, 'result' => $result, 'message' => $msg];
}

function ai_action_assign_user_roles(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['user_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'user_id is required'];
    $target = getUser($pdo, $id);
    if (!$target) return ['ok' => false, 'message' => 'User #' . $id . ' was not found.'];
    $roleNames = $args['role_names'] ?? [];
    if (!is_array($roleNames)) return ['ok' => false, 'message' => 'role_names must be an array of role names.'];

    $map = _ai_admin_role_name_to_id_map($pdo);
    $resolved = [];
    foreach ($roleNames as $rn) {
        $rn = trim((string)$rn);
        if ($rn === '') continue;
        if (!isset($map[$rn])) {
            return ['ok' => false, 'message' => 'The role "' . $rn . '" does not exist. Assign roles by name from list_roles.'];
        }
        $resolved[] = ['name' => $rn, 'id' => $map[$rn]];
    }
    $newHasAdmin = false;
    foreach ($resolved as $r) { if ($r['name'] === 'admin') { $newHasAdmin = true; break; } }

    if (_ai_admin_user_has_role($pdo, $id, 'admin') && !$newHasAdmin && _ai_admin_count_admins($pdo) <= 1) {
        return ['ok' => false, 'message' => 'Cannot remove the admin role from user #' . $id . ' — they are the last administrator. Grant another user the admin role first.'];
    }

    $shouldCommit = !$pdo->inTransaction();
    if ($shouldCommit) $pdo->beginTransaction();
    try {
        removeAllUserRoles($pdo, $id, $userId);
        foreach ($resolved as $r) {
            assignUserRole($pdo, $id, $r['id'], $userId);
        }
        if ($shouldCommit) $pdo->commit();
    } catch (Throwable $e) {
        if ($shouldCommit && $pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => 'Failed to reassign roles for user #' . $id . ': ' . $e->getMessage()];
    }

    $names = array_column($resolved, 'name');
    return ['ok' => true, 'result' => ['user_id' => $id, 'roles' => $names], 'message' => 'Set user #' . $id . ' (' . (string)$target['username'] . ') role(s) to: ' . (count($names) ? implode(', ', $names) : '(none)') . '.'];
}

function ai_action_create_role(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['role_name'] ?? ''));
    if ($name === '') return ['ok' => false, 'message' => 'role_name is required'];
    $res = createRole($pdo, $name, $userId);
    if (empty($res['success'])) {
        return ['ok' => false, 'message' => (string)($res['message'] ?? 'Failed to create role')];
    }
    return ['ok' => true, 'result' => ['role_id' => (int)($res['role_id'] ?? 0), 'role_name' => $name], 'message' => 'Created role "' . $name . '" (#' . (int)($res['role_id'] ?? 0) . ').'];
}

function ai_action_delete_role(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['role_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'role_id is required'];
    $stmt = $pdo->prepare("SELECT name, is_system, module_id FROM roles WHERE id = ?");
    $stmt->execute([$id]);
    $role = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$role) return ['ok' => false, 'message' => 'Role #' . $id . ' was not found.'];
    if ((int)$role['is_system'] === 1) {
        return ['ok' => false, 'message' => 'Cannot delete system role "' . (string)$role['name'] . '".'];
    }
    if ((int)($role['module_id'] ?? 0) !== 0) {
        return ['ok' => false, 'message' => 'Cannot delete module role "' . (string)$role['name'] . '" — it belongs to a module (uninstall the module to remove it).'];
    }
    $ok = deleteRole($pdo, $id, $userId);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to delete role #' . $id . '.'];
    return ['ok' => true, 'result' => ['role_id' => $id, 'deleted' => true], 'message' => 'Deleted role "' . (string)$role['name'] . '". Any users who had it no longer do.'];
}


function ai_action_list_menu_items(PDO $pdo, array $args, int $userId): array {
    $stmt = $pdo->prepare("SELECT * FROM menu_items ORDER BY parent_id ASC, order_num ASC");
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($rows)) $rows = [];
    $tree = _ai_admin_menu_tree($rows);
    return ['ok' => true, 'result' => ['menu_items' => $tree, 'count' => count($rows)], 'message' => count($rows) . ' menu item(s)'];
}

function ai_action_get_menu_item(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['menu_item_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'menu_item_id is required'];
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) return ['ok' => false, 'message' => 'Menu item #' . $id . ' was not found.'];
    return ['ok' => true, 'result' => $item, 'message' => 'Menu item "' . (string)$item['name'] . '"'];
}


function ai_action_add_menu_item(PDO $pdo, array $args, int $userId): array {
    $name       = trim((string)($args['name'] ?? ''));
    $url        = trim((string)($args['url'] ?? ''));
    $parentId   = isset($args['parent_id']) && $args['parent_id'] !== '' ? (int)$args['parent_id'] : null;
    $orderNum   = isset($args['order_num']) ? (int)$args['order_num'] : 0;
    $isDropdown = !empty($args['is_dropdown']) ? 1 : 0;
    $isVisible  = isset($args['is_visible']) ? (!empty($args['is_visible']) ? 1 : 0) : 1;
    $requiredRole = trim((string)($args['required_role'] ?? '')) ?: null;

    if ($name === '') return ['ok' => false, 'message' => 'Name is required.'];
    if ($isDropdown && $url !== '') return ['ok' => false, 'message' => 'Dropdown menus should not have a URL.'];
    if (!$isDropdown && $url === '') return ['ok' => false, 'message' => 'URL is required for menu items.'];
    if ($parentId !== null) {
        $ps = $pdo->prepare("SELECT is_dropdown FROM menu_items WHERE id = ?");
        $ps->execute([$parentId]);
        $parent = $ps->fetch(PDO::FETCH_ASSOC);
        if (!$parent || !$parent['is_dropdown']) return ['ok' => false, 'message' => 'Selected parent menu is invalid (it must exist and be a dropdown).'];
    }

    $stmt = $pdo->prepare("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, required_role) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $urlVal = $url !== '' ? $url : null;
    $ok = $stmt->execute([$name, $urlVal, $parentId, $orderNum, $isDropdown, $isVisible, $requiredRole]);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to add menu item.'];
    $newId = (int)$pdo->lastInsertId();
    return ['ok' => true, 'result' => ['id' => $newId, 'name' => $name], 'message' => 'Added menu item "' . $name . '" (#' . $newId . ').'];
}

function ai_action_edit_menu_item(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['menu_item_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'menu_item_id is required'];
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) return ['ok' => false, 'message' => 'Menu item #' . $id . ' was not found.'];

    $name = trim((string)($args['name'] ?? ''));
    if ($name === '') return ['ok' => false, 'message' => 'Name is required.'];

    if ((int)$item['is_system'] === 1) {
        $stmt = $pdo->prepare("UPDATE menu_items SET name = ? WHERE id = ?");
        $stmt->execute([$name, $id]);
        return ['ok' => true, 'result' => ['id' => $id, 'name' => $name, 'system' => true], 'message' => 'Renamed system menu item #' . $id . ' to "' . $name . '" (system items only allow a name change).'];
    }

    $url        = isset($args['url']) ? trim((string)$args['url']) : (string)$item['url'];
    $parentId   = isset($args['parent_id']) && $args['parent_id'] !== '' ? (int)$args['parent_id'] : (isset($item['parent_id']) ? (int)$item['parent_id'] : null);
    $orderNum   = isset($args['order_num']) ? (int)$args['order_num'] : (int)$item['order_num'];
    $isDropdown = isset($args['is_dropdown']) ? (!empty($args['is_dropdown']) ? 1 : 0) : (int)$item['is_dropdown'];
    $isVisible  = isset($args['is_visible']) ? (!empty($args['is_visible']) ? 1 : 0) : (int)$item['is_visible'];
    $requiredRole = isset($args['required_role']) ? (trim((string)$args['required_role']) ?: null) : (isset($item['required_role']) ? (string)$item['required_role'] : null);

    if ($isDropdown && $url !== '') return ['ok' => false, 'message' => 'Dropdown menus should not have a URL.'];
    if (!$isDropdown && $url === '') return ['ok' => false, 'message' => 'URL is required for menu items.'];
    if ($parentId !== null && $parentId === $id) return ['ok' => false, 'message' => 'A menu item cannot be its own parent.'];
    if ($parentId !== null) {
        $ps = $pdo->prepare("SELECT is_dropdown FROM menu_items WHERE id = ?");
        $ps->execute([$parentId]);
        $parent = $ps->fetch(PDO::FETCH_ASSOC);
        if (!$parent || !$parent['is_dropdown']) return ['ok' => false, 'message' => 'Selected parent menu is invalid (it must exist and be a dropdown).'];
    }

    $urlVal = $url !== '' ? $url : null;
    $stmt = $pdo->prepare("UPDATE menu_items SET name = ?, url = ?, parent_id = ?, order_num = ?, is_dropdown = ?, is_visible = ?, required_role = ? WHERE id = ?");
    $ok = $stmt->execute([$name, $urlVal, $parentId, $orderNum, $isDropdown, $isVisible, $requiredRole, $id]);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to update menu item #' . $id . '.'];
    return ['ok' => true, 'result' => ['id' => $id, 'name' => $name], 'message' => 'Updated menu item #' . $id . ' ("' . $name . '").'];
}

function ai_action_delete_menu_item(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['menu_item_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'menu_item_id is required'];
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) return ['ok' => false, 'message' => 'Menu item #' . $id . ' was not found.'];
    if ((int)$item['is_system'] === 1) {
        return ['ok' => false, 'message' => 'Cannot delete system menu item "' . (string)$item['name'] . '".'];
    }
    $rp = $pdo->prepare("UPDATE menu_items SET parent_id = NULL WHERE parent_id = ?");
    $rp->execute([$id]);
    $reparented = (int)$rp->rowCount();
    $del = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
    $ok = $del->execute([$id]);
    if (!$ok) return ['ok' => false, 'message' => 'Failed to delete menu item #' . $id . '.'];
    $msg = 'Deleted menu item "' . (string)$item['name'] . '".';
    if ($reparented > 0) $msg .= ' ' . $reparented . ' child item(s) moved to top-level.';
    return ['ok' => true, 'result' => ['id' => $id, 'deleted' => true, 'reparented_children' => $reparented], 'message' => $msg];
}


function ai_action_list_audit_logs(PDO $pdo, array $args, int $userId): array {
    $filters = [];
    foreach (['user_id', 'action', 'entity', 'entity_id', 'additional_info', 'start_date', 'end_date', 'sort_by', 'sort_order'] as $k) {
        if (isset($args[$k]) && $args[$k] !== '') $filters[$k] = $args[$k];
    }
    $page = max(1, (int)($args['page'] ?? 1));
    $pageSize = (int)($args['page_size'] ?? 20);
    if ($pageSize < 1) $pageSize = 20;
    if ($pageSize > 100) $pageSize = 100;
    $res = listAuditLogs($pdo, $filters, $page, $pageSize);
    if (!is_array($res) || !isset($res['audit_logs'])) {
        return ['ok' => false, 'message' => 'Failed to list audit logs.'];
    }
    return ['ok' => true, 'result' => $res, 'message' => (int)$res['total_records'] . ' audit log record(s) total (page ' . (int)$res['current_page'] . '/' . max(1, (int)$res['total_pages']) . ').'];
}

function ai_action_get_audit_log(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['audit_log_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'audit_log_id is required'];
    $row = getAuditLog($pdo, $id);
    if (!$row) return ['ok' => false, 'message' => 'Audit log #' . $id . ' was not found.'];
    return ['ok' => true, 'result' => $row, 'message' => 'Audit log #' . $id];
}


function ai_action_list_errors(PDO $pdo, array $args, int $userId): array {
    $query = "SELECT * FROM errors WHERE 1";
    $params = [];
    if (!empty($args['error_level'])) { $query .= " AND error_level = ?"; $params[] = $args['error_level']; }
    if (!empty($args['start_date']))  { $query .= " AND created_at >= ?"; $params[] = $args['start_date']; }
    if (!empty($args['end_date']))    { $query .= " AND created_at <= ?"; $params[] = $args['end_date']; }
    $limit = (int)($args['limit'] ?? 50);
    if ($limit < 1) $limit = 50;
    if ($limit > 100) $limit = 100;
    $query .= " ORDER BY created_at DESC LIMIT " . $limit;
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($rows)) $rows = [];
    return ['ok' => true, 'result' => ['errors' => $rows, 'count' => count($rows), 'limit' => $limit], 'message' => count($rows) . ' error record(s) (newest first, capped at ' . $limit . ').'];
}

function ai_action_get_error(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['error_id'] ?? 0);
    if ($id <= 0) return ['ok' => false, 'message' => 'error_id is required'];
    $row = getError($pdo, $id);
    if (!$row) return ['ok' => false, 'message' => 'Error #' . $id . ' was not found.'];
    return ['ok' => true, 'result' => $row, 'message' => 'Error #' . $id];
}


function ai_action_get_theme(PDO $pdo, array $args, int $userId): array {
    $effective = getEffectiveTheme($pdo, $userId);
    $globalDefault = getActiveTheme($pdo);
    $myTheme = $userId > 0 ? getUserTheme($pdo, $userId) : null;
    $toggle = getUsersCanChangeTheme($pdo);
    return [
        'ok' => true,
        'result' => [
            'theme' => $effective,
            'label' => themeLabel($pdo, $effective),
            'global_default' => $globalDefault,
            'global_default_label' => themeLabel($pdo, $globalDefault),
            'users_can_change_theme' => $toggle,
            'my_theme' => $myTheme,
        ],
        'message' => 'You are seeing the "' . themeLabel($pdo, $effective) . '" theme. '
            . 'System default: "' . themeLabel($pdo, $globalDefault) . '". '
            . 'Per-user theme choice is ' . ($toggle ? 'ON' : 'OFF') . '.',
    ];
}

function ai_action_list_themes(PDO $pdo, array $args, int $userId): array {
    $activeDefault = getActiveTheme($pdo);
    $themes = [];
    foreach (listThemes($pdo) as $t) {
        $themes[] = [
            'key' => $t['key'],
            'name' => $t['name'],
            'is_protected' => (int)$t['is_protected'] === 1,
            'is_global_default' => $t['key'] === $activeDefault,
        ];
    }
    return ['ok' => true, 'result' => ['themes' => $themes, 'count' => count($themes)],
        'message' => count($themes) . ' theme(s) available: ' . implode(', ', array_map(function ($t) { return $t['name']; }, $themes)) . '.'];
}

function ai_action_get_theme_schema(PDO $pdo, array $args, int $userId): array {
    return ['ok' => true, 'result' => ['tokens' => THEME_TOKEN_SCHEMA],
        'message' => 'Themeable tokens: ' . count(THEME_TOKEN_SCHEMA) . '. Color values must be #hex or rgb(); font/shadow are free strings. Unset tokens inherit the default.'];
}

function ai_action_set_theme(PDO $pdo, array $args, int $userId): array {
    $theme = trim((string)($args['theme'] ?? ''));
    if ($theme === '') return ['ok' => false, 'message' => 'theme is required (a theme key from list_themes).'];
    if (!setDefaultTheme($pdo, $theme)) {
        return ['ok' => false, 'message' => 'Theme "' . $theme . '" was not found. Call list_themes for the valid keys.'];
    }
    return ['ok' => true, 'result' => ['theme' => $theme, 'label' => themeLabel($pdo, $theme)],
        'message' => 'Set the global default theme to "' . themeLabel($pdo, $theme) . '". It applies system-wide on the next page load.'];
}

function ai_action_create_theme(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['name'] ?? ''));
    if ($name === '') return ['ok' => false, 'message' => 'A theme name is required.'];
    $tokens = is_array($args['tokens'] ?? null) ? $args['tokens'] : [];
    $r = createTheme($pdo, $name, $tokens, 0, $userId);
    if (!$r['ok']) return ['ok' => false, 'message' => $r['message']];
    return ['ok' => true, 'result' => ['key' => $r['key'], 'name' => $name, 'label' => $name],
        'message' => $r['message'] . ' Key: ' . $r['key'] . '. Call set_theme to make it the default, or update_theme to tweak it.'];
}

function ai_action_update_theme(PDO $pdo, array $args, int $userId): array {
    $key = trim((string)($args['theme'] ?? ''));
    if ($key === '') return ['ok' => false, 'message' => 'theme (a theme key) is required.'];
    $tokens = is_array($args['tokens'] ?? null) ? $args['tokens'] : [];
    $name = isset($args['name']) ? trim((string)$args['name']) : null;
    $r = updateTheme($pdo, $key, $tokens, $name);
    if (!$r['ok']) return ['ok' => false, 'message' => $r['message']];
    return ['ok' => true, 'result' => ['key' => $key, 'label' => themeLabel($pdo, $key)],
        'message' => $r['message']];
}