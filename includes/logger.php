<?php
/**
 * Sistem Activity Log & Soft Delete / Restore
 */

function get_client_ip()
{
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

function log_activity($pdo, $actionType, $module, $recordId, $description, $user = null)
{
    if ($user === null) {
        $user = $_SESSION['user'] ?? [
            'id' => null,
            'full_name' => 'Sistem',
            'role' => 'system',
        ];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO activity_logs (user_id, user_name, user_role, action_type, module, record_id, description, ip_address, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        $user['id'] ?? null,
        $user['full_name'] ?? 'Sistem',
        $user['role'] ?? 'system',
        $actionType,
        $module,
        $recordId !== null ? (int)$recordId : null,
        $description,
        get_client_ip(),
    ]);
}

function soft_delete_record($pdo, $table, $id, $module, $label)
{
    $allowed = ['raw_materials', 'products', 'production_batches', 'users'];
    if (!in_array($table, $allowed, true)) {
        throw new InvalidArgumentException('Tabel soft delete tidak valid.');
    }

    $user = current_user();
    $userId = $user ? (int)$user['id'] : null;
    $userName = $user ? $user['full_name'] : 'Sistem';

    $stmt = $pdo->prepare("UPDATE `$table` SET deleted_at = NOW(), deleted_by = ?, deleted_by_name = ? WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$userId, $userName, (int)$id]);

    if ($stmt->rowCount() > 0) {
        log_activity($pdo, 'hapus', $module, (int)$id, "Menghapus sementara (Soft Delete) $label.", $user);
        return true;
    }
    return false;
}

function restore_record($pdo, $table, $id, $module, $label)
{
    $allowed = ['raw_materials', 'products', 'production_batches', 'users'];
    if (!in_array($table, $allowed, true)) {
        throw new InvalidArgumentException('Tabel restore tidak valid.');
    }

    $user = current_user();
    $stmt = $pdo->prepare("UPDATE `$table` SET deleted_at = NULL, deleted_by = NULL, deleted_by_name = NULL WHERE id = ? AND deleted_at IS NOT NULL");
    $stmt->execute([(int)$id]);

    if ($stmt->rowCount() > 0) {
        log_activity($pdo, 'restore', $module, (int)$id, "Memulihkan (Restore) $label dari Riwayat Penghapusan.", $user);
        return true;
    }
    return false;
}
