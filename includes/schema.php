<?php
/**
 * Database schema — MySQL + SQLite compatible.
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

function crm_schema_statements(string $driver = 'mysql'): array
{
    $mysql = $driver === 'mysql';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pk = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $mysql ? 'INT' : 'INTEGER';
    $dec = $mysql ? 'DECIMAL(12,2)' : 'REAL';

    $sql = [];

    $sql[] = "CREATE TABLE IF NOT EXISTS users (
        id {$pk},
        username VARCHAR(80) NOT NULL,
        mobile VARCHAR(15) NOT NULL,
        email VARCHAR(150) NOT NULL,
        userid VARCHAR(60) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'Team Member',
        department VARCHAR(60) NOT NULL DEFAULT '',
        team_id {$int} NOT NULL DEFAULT 0,
        team_leader_id {$int} NOT NULL DEFAULT 0,
        must_change_pass {$int} NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'Active',
        last_seen DATETIME NULL,
        att_in_cutoff VARCHAR(8) NULL,
        att_out_cutoff VARCHAR(8) NULL,
        att_perm_note VARCHAR(190) NOT NULL DEFAULT '',
        att_perm_until DATE NULL,
        att_self_mark VARCHAR(10) NOT NULL DEFAULT '',
        chat_last_id {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS statuses (
        id {$pk},
        name VARCHAR(60) NOT NULL UNIQUE,
        color VARCHAR(20) NOT NULL DEFAULT '#64748b',
        sort_order {$int} NOT NULL DEFAULT 0
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS clients (
        id {$pk},
        client_name VARCHAR(120) NOT NULL,
        company_name VARCHAR(160) NOT NULL,
        mobile VARCHAR(15) NOT NULL,
        email VARCHAR(150) NOT NULL,
        state VARCHAR(80) NOT NULL,
        city VARCHAR(80) NOT NULL,
        plan VARCHAR(190) NOT NULL,
        assigned_user_id {$int} NOT NULL,
        portal_userid VARCHAR(80) NOT NULL DEFAULT '',
        portal_password VARCHAR(120) NOT NULL DEFAULT '',
        status VARCHAR(60) NOT NULL DEFAULT 'New',
        status_unlocked {$int} NOT NULL DEFAULT 0,
        source VARCHAR(40) NOT NULL DEFAULT '',
        last_contact_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS client_remarks (
        id {$pk},
        client_id {$int} NOT NULL,
        status VARCHAR(60) NOT NULL,
        remark TEXT NOT NULL,
        remark_date DATE NOT NULL,
        remark_time VARCHAR(8) NOT NULL,
        next_follow_at DATETIME NULL,
        follow_note VARCHAR(255) NOT NULL DEFAULT '',
        created_by {$int} NOT NULL,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS collections (
        id {$pk},
        client_id {$int} NULL,
        company_name VARCHAR(160) NOT NULL,
        client_name VARCHAR(120) NOT NULL,
        mobile VARCHAR(15) NOT NULL,
        plan VARCHAR(190) NOT NULL,
        amount {$dec} NOT NULL DEFAULT 0,
        collection_date DATE NOT NULL,
        user_id {$int} NOT NULL,
        assigned_user_id {$int} NOT NULL DEFAULT 0,
        created_by {$int} NOT NULL,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS attendance (
        id {$pk},
        user_id {$int} NOT NULL,
        att_date DATE NOT NULL,
        day_name VARCHAR(10) NOT NULL,
        in_time VARCHAR(8) NULL,
        out_time VARCHAR(8) NULL,
        in_cutoff VARCHAR(8) NULL,
        out_cutoff VARCHAR(8) NULL,
        perm_note VARCHAR(190) NOT NULL DEFAULT '',
        in_by {$int} NOT NULL DEFAULT 0,
        out_by {$int} NOT NULL DEFAULT 0,
        in_ip VARCHAR(45) NOT NULL DEFAULT '',
        out_ip VARCHAR(45) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'Present',
        note VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        UNIQUE (user_id, att_date)
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS route_tokens (
        id {$pk},
        token VARCHAR(24) NOT NULL,
        query_sig CHAR(40) NOT NULL,
        query_str TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE (token),
        UNIQUE (query_sig)
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS attendance_permissions (
        id {$pk},
        user_id {$int} NOT NULL,
        from_date DATE NOT NULL,
        to_date DATE NOT NULL,
        in_cutoff VARCHAR(8) NOT NULL DEFAULT '',
        out_cutoff VARCHAR(8) NOT NULL DEFAULT '',
        reason VARCHAR(190) NOT NULL DEFAULT '',
        created_by {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS events (
        id {$pk},
        title VARCHAR(160) NOT NULL,
        event_date DATE NOT NULL,
        event_time VARCHAR(8) NULL,
        note TEXT NOT NULL,
        color VARCHAR(20) NOT NULL DEFAULT '#6366f1',
        created_by {$int} NOT NULL,
        created_at DATETIME NOT NULL,
        visibility VARCHAR(12) NOT NULL DEFAULT 'all',
        audience TEXT NULL,
        updated_at DATETIME NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS chats (
        id {$pk},
        sender_id {$int} NOT NULL,
        receiver_id {$int} NOT NULL,
        message TEXT NOT NULL,
        is_read {$int} NOT NULL DEFAULT 0,
        group_id {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS call_logs (
        id {$pk},
        user_id {$int} NOT NULL DEFAULT 0,
        client_id {$int} NOT NULL DEFAULT 0,
        phone VARCHAR(24) NOT NULL DEFAULT '',
        contact_name VARCHAR(120) NOT NULL DEFAULT '',
        direction VARCHAR(12) NOT NULL DEFAULT 'outgoing',
        call_at DATETIME NOT NULL,
        duration {$int} NOT NULL DEFAULT 0,
        source VARCHAR(12) NOT NULL DEFAULT 'manual',
        note VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS eod_reports (
        id {$pk},
        user_id {$int} NOT NULL DEFAULT 0,
        report_date VARCHAR(10) NOT NULL,
        clients_new {$int} NOT NULL DEFAULT 0,
        clients_updated {$int} NOT NULL DEFAULT 0,
        calls_total {$int} NOT NULL DEFAULT 0,
        requirement TEXT NOT NULL,
        notes TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        UNIQUE (user_id, report_date)
    ){$engine}";

    /* Daily status-wise count report (Reports page) */
    $sql[] = "CREATE TABLE IF NOT EXISTS status_reports (
        id {$pk},
        user_id {$int} NOT NULL DEFAULT 0,
        report_date DATE NOT NULL,
        status VARCHAR(60) NOT NULL,
        qty {$int} NOT NULL DEFAULT 0,
        note VARCHAR(250) NOT NULL DEFAULT '',
        created_by {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        UNIQUE (user_id, report_date, status)
    ){$engine}";

    /* Daily Report — calls + Prospect/Completed + note (v2.2 report form) */
    $sql[] = "CREATE TABLE IF NOT EXISTS daily_reports (
        id {$pk},
        user_id {$int} NOT NULL DEFAULT 0,
        report_date DATE NOT NULL,
        calls_total {$int} NOT NULL DEFAULT 0,
        calls_incoming {$int} NOT NULL DEFAULT 0,
        calls_outgoing {$int} NOT NULL DEFAULT 0,
        talk_seconds {$int} NOT NULL DEFAULT 0,
        prospect {$int} NOT NULL DEFAULT 0,
        completed {$int} NOT NULL DEFAULT 0,
        note TEXT NOT NULL,
        created_by {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        UNIQUE (user_id, report_date)
    ){$engine}";

    /* Recycle Bin — har delete yahan snapshot ke saath jata hai */
    $sql[] = "CREATE TABLE IF NOT EXISTS recycle_bin (
        id {$pk},
        entity_type VARCHAR(30) NOT NULL,
        entity_id {$int} NOT NULL DEFAULT 0,
        title VARCHAR(190) NOT NULL DEFAULT '',
        subtitle VARCHAR(190) NOT NULL DEFAULT '',
        payload MEDIUMTEXT NULL,
        deleted_by {$int} NOT NULL DEFAULT 0,
        deleted_at DATETIME NOT NULL,
        restored_by {$int} NOT NULL DEFAULT 0,
        restored_at DATETIME NULL
    ){$engine}";

    /* ================= v2.3 : teams, tasks, announcements, mobile lock ================= */
    $sql[] = "CREATE TABLE IF NOT EXISTS teams (
        id {$pk},
        team_name VARCHAR(100) NOT NULL,
        leader_id {$int} NOT NULL DEFAULT 0,
        description VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'Active',
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS mobile_registry (
        id {$pk},
        mobile VARCHAR(15) NOT NULL,
        client_id {$int} NOT NULL DEFAULT 0,
        user_id {$int} NOT NULL DEFAULT 0,
        note VARCHAR(190) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        UNIQUE (mobile)
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS tasks (
        id {$pk},
        title VARCHAR(190) NOT NULL,
        details TEXT NOT NULL,
        assigned_to {$int} NOT NULL DEFAULT 0,
        assigned_by {$int} NOT NULL DEFAULT 0,
        team_id {$int} NOT NULL DEFAULT 0,
        client_id {$int} NOT NULL DEFAULT 0,
        priority VARCHAR(10) NOT NULL DEFAULT 'Normal',
        status VARCHAR(20) NOT NULL DEFAULT 'Open',
        due_date DATE NULL,
        due_time VARCHAR(8) NOT NULL DEFAULT '',
        completed_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS announcements (
        id {$pk},
        title VARCHAR(190) NOT NULL,
        body TEXT NOT NULL,
        audience VARCHAR(20) NOT NULL DEFAULT 'all',
        team_id {$int} NOT NULL DEFAULT 0,
        created_by {$int} NOT NULL DEFAULT 0,
        pinned {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS activity_feed (
        id {$pk},
        user_id {$int} NOT NULL DEFAULT 0,
        action VARCHAR(60) NOT NULL,
        entity VARCHAR(30) NOT NULL DEFAULT '',
        entity_id {$int} NOT NULL DEFAULT 0,
        detail VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL
    ){$engine}";

    /* Attendance leave reason (v2.2) */
    /* (attendance.note already reason ke liye use hota hai) */

    $sql[] = "CREATE TABLE IF NOT EXISTS chat_groups (
        id {$pk},
        name VARCHAR(80) NOT NULL,
        description VARCHAR(190) NOT NULL DEFAULT '',
        created_by {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS chat_group_members (
        id {$pk},
        group_id {$int} NOT NULL DEFAULT 0,
        user_id {$int} NOT NULL DEFAULT 0,
        added_at DATETIME NOT NULL,
        UNIQUE (group_id, user_id)
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS chat_group_reads (
        id {$pk},
        group_id {$int} NOT NULL DEFAULT 0,
        user_id {$int} NOT NULL DEFAULT 0,
        last_read_id {$int} NOT NULL DEFAULT 0,
        UNIQUE (group_id, user_id)
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS otps (
        id {$pk},
        user_id {$int} NOT NULL,
        otp_hash VARCHAR(255) NOT NULL,
        email VARCHAR(150) NOT NULL,
        expires_at DATETIME NOT NULL,
        attempts {$int} NOT NULL DEFAULT 0,
        consumed {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS login_attempts (
        id {$pk},
        identifier VARCHAR(80) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        success {$int} NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS edit_logs (
        id {$pk},
        batch_id VARCHAR(40) NOT NULL,
        entity_type VARCHAR(30) NOT NULL,
        entity_id {$int} NOT NULL DEFAULT 0,
        entity_label VARCHAR(190) NOT NULL DEFAULT '',
        client_id {$int} NULL,
        field_name VARCHAR(60) NOT NULL,
        old_value TEXT NULL,
        new_value TEXT NULL,
        changed_by {$int} NOT NULL DEFAULT 0,
        changed_at DATETIME NOT NULL,
        ip VARCHAR(45) NOT NULL DEFAULT ''
    ){$engine}";

    $sql[] = "CREATE TABLE IF NOT EXISTS settings (
        key_name VARCHAR(80) " . ($mysql ? 'NOT NULL PRIMARY KEY' : 'PRIMARY KEY') . ",
        value TEXT NOT NULL
    ){$engine}";

    // Indexes (MySQL me inline nahi daal sakte CREATE INDEX IF NOT EXISTS ke sath)
    if ($mysql) {
        $indexes = [
            'idx_clients_status'        => 'clients (status)',
            'idx_clients_assigned'      => 'clients (assigned_user_id)',
            'idx_remarks_client'        => 'client_remarks (client_id, remark_date, remark_time)',
            'idx_collections_date'      => 'collections (collection_date)',
            'idx_collections_user'      => 'collections (user_id)',
            'idx_attendance_user_date'  => 'attendance (user_id, att_date)',
            'idx_att_perm_user'         => 'attendance_permissions (user_id, from_date, to_date)',
            'idx_events_date'           => 'events (event_date)',
            'idx_chats_pair'            => 'chats (sender_id, receiver_id, id)',
            'idx_chats_unread'          => 'chats (receiver_id, is_read)',
            'idx_editlog_batch'         => 'edit_logs (batch_id)',
            'idx_editlog_client'        => 'edit_logs (client_id, changed_at)',
            'idx_editlog_when'          => 'edit_logs (changed_at)',
        ];
        foreach ($indexes as $name => $cols) {
            $sql[] = "CREATE INDEX {$name} ON {$cols}";
        }
    } else {
        $indexes = [
            'idx_clients_status'        => 'clients (status)',
            'idx_clients_assigned'      => 'clients (assigned_user_id)',
            'idx_remarks_client'        => 'client_remarks (client_id, remark_date, remark_time)',
            'idx_collections_date'      => 'collections (collection_date)',
            'idx_collections_user'      => 'collections (user_id)',
            'idx_attendance_user_date'  => 'attendance (user_id, att_date)',
            'idx_events_date'           => 'events (event_date)',
            'idx_chats_pair'            => 'chats (sender_id, receiver_id, id)',
            'idx_chats_unread'          => 'chats (receiver_id, is_read)',
            'idx_editlog_batch'         => 'edit_logs (batch_id)',
            'idx_editlog_client'        => 'edit_logs (client_id, changed_at)',
            'idx_editlog_when'          => 'edit_logs (changed_at)',
        ];
        foreach ($indexes as $name => $cols) {
            $sql[] = "CREATE INDEX IF NOT EXISTS {$name} ON {$cols}";
        }
    }

    return $sql;
}

function crm_mysql_schema(): array
{
    return crm_schema_statements('mysql');
}
