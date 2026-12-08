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

    $db->exec("CREATE TABLE IF NOT EXISTS certificate_signatures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        signatory_name VARCHAR(120) NOT NULL DEFAULT 'Authorized Signatory',
        mime_type VARCHAR(60) NOT NULL,
        image_data LONGBLOB NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function saveCertificateSignature(?PDO $db, array $file): array {
    if (!$db) {
        return ['success' => false, 'message' => 'Database connection unavailable.'];
    }
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Please select a valid signature image file.'];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['success' => false, 'message' => 'Signature image must be smaller than 2 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';
    $allowed = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowed, true)) {
        return ['success' => false, 'message' => 'Only PNG, JPG, WEBP, or GIF images are allowed.'];
    }

    $binary = file_get_contents($file['tmp_name']);
    if ($binary === false || $binary === '') {
        return ['success' => false, 'message' => 'Failed to read uploaded signature file.'];
    }

    $existingId = $db->query("SELECT id FROM certificate_signatures ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($existingId) {
        $stmt = $db->prepare("UPDATE certificate_signatures SET mime_type = ?, image_data = ? WHERE id = ?");
        $stmt->execute([$mime, $binary, (int)$existingId]);
    } else {
        $stmt = $db->prepare("INSERT INTO certificate_signatures (signatory_name, mime_type, image_data) VALUES ('Authorized Signatory', ?, ?)");
        $stmt->execute([$mime, $binary]);
    }

    return ['success' => true, 'message' => 'Authorized Signatory signature saved to database.'];
}

function getCertificateSignatureDataUri(?PDO $db): ?string {
    if (!$db) return null;
    try {
        $stmt = $db->query("SELECT mime_type, image_data FROM certificate_signatures ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['image_data'])) {
            $mime = $row['mime_type'] ?: 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode($row['image_data']);
        }
    } catch (Exception $e) {}
    return null;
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
