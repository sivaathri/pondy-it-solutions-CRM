<?php
/**
 * PONDY IT SOLUTIONS - Internship & Course Certificate Helpers & Auto-Migration
 */

function ensureTrainingTablesExist(?PDO $db): void {
    if (!$db) return;

    $db->exec("CREATE TABLE IF NOT EXISTS internships (
        id INT AUTO_INCREMENT PRIMARY KEY,
        intern_code VARCHAR(30) NOT NULL UNIQUE,
        student_name VARCHAR(150) NOT NULL,
        email VARCHAR(150) DEFAULT NULL,
        phone VARCHAR(40) DEFAULT NULL,
        college_name VARCHAR(200) DEFAULT NULL,
        role_title VARCHAR(150) NOT NULL DEFAULT 'Software Development Intern',
        plan_type ENUM('Free','Paid') NOT NULL DEFAULT 'Free',
        fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        payment_status ENUM('Free','Paid','Pending','Partial') NOT NULL DEFAULT 'Free',
        duration_text VARCHAR(80) NOT NULL DEFAULT '3 Months',
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        status ENUM('Active','Completed','Dropped') NOT NULL DEFAULT 'Active',
        certificate_id VARCHAR(50) DEFAULT NULL,
        certificate_issued_at DATETIME DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        enrollment_code VARCHAR(30) NOT NULL UNIQUE,
        student_name VARCHAR(150) NOT NULL,
        email VARCHAR(150) DEFAULT NULL,
        phone VARCHAR(40) DEFAULT NULL,
        college_name VARCHAR(200) DEFAULT NULL,
        course_name VARCHAR(180) NOT NULL DEFAULT 'Full Stack Web Development',
        plan_type ENUM('Free','Paid') NOT NULL DEFAULT 'Free',
        fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        payment_status ENUM('Free','Paid','Pending','Partial') NOT NULL DEFAULT 'Free',
        duration_text VARCHAR(80) NOT NULL DEFAULT '3 Months',
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        status ENUM('Active','Completed','Dropped') NOT NULL DEFAULT 'Active',
        certificate_id VARCHAR(50) DEFAULT NULL,
        certificate_issued_at DATETIME DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function generateNextTrainingCode(PDO $db, string $table, string $column, string $prefix): string {
    $year = date('Y');
    $base = $prefix . '-' . $year . '-';
    $next = $base . '001';
    try {
        $stmt = $db->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$base . '%']);
        $last = $stmt->fetchColumn();
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $next = $base . str_pad((int)$m[1] + 1, 3, '0', STR_PAD_LEFT);
        }
    } catch (Exception $e) {}
    return $next;
}

function generateNextCertificateId(PDO $db, string $table, string $prefix): string {
    $year = date('Y');
    $base = $prefix . '-' . $year . '-';
    $next = $base . '001';
    try {
        $stmt = $db->prepare("SELECT certificate_id FROM {$table} WHERE certificate_id LIKE ? ORDER BY certificate_id DESC LIMIT 1");
        $stmt->execute([$base . '%']);
        $last = $stmt->fetchColumn();
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $next = $base . str_pad((int)$m[1] + 1, 3, '0', STR_PAD_LEFT);
        }
    } catch (Exception $e) {}
    return $next;
}

function formatTrainingPlanBadge(string $planType, float $feeAmount = 0, string $paymentStatus = 'Free'): string {
    if ($planType === 'Free') {
        return '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-2 py-1">Free Plan</span>';
    }
    $payBadge = match ($paymentStatus) {
        'Paid'    => '<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle rounded-pill px-2 py-1">Paid (' . formatCurrency($feeAmount) . ')</span>',
        'Partial' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2 py-1">Partial (' . formatCurrency($feeAmount) . ')</span>',
        default   => '<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-pill px-2 py-1">Paid Plan &bull; Pending (' . formatCurrency($feeAmount) . ')</span>',
    };
    return $payBadge;
}

if (!function_exists('displayFlash')) {
    function displayFlash(): string {
        $flash = getFlash();
        if (!$flash) return '';
        $type = e($flash['type'] ?? 'info');
        $msg = e($flash['message'] ?? '');
        return '<div class="alert alert-' . $type . ' alert-dismissible fade show small mb-3" role="alert">' . $msg . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
}
