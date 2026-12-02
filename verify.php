<?php
/**
 * PONDY IT SOLUTIONS - Public Certificate Verification Portal
 */

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/certificates_helper.php';

$db = getDBConnection();
ensureTrainingTablesExist($db);

$certId = trim($_GET['id'] ?? '');
$record = null;
$recordType = '';

if ($db && $certId !== '') {
    $stmt = $db->prepare("SELECT *, role_title as program_title FROM internships WHERE certificate_id = ? LIMIT 1");
    $stmt->execute([$certId]);
    $record = $stmt->fetch();
    if ($record) {
        $recordType = 'Internship Certificate';
    } else {
        $stmt2 = $db->prepare("SELECT *, course_name as program_title FROM courses WHERE certificate_id = ? LIMIT 1");
        $stmt2->execute([$certId]);
        $record = $stmt2->fetch();
        if ($record) {
            $recordType = 'Course Completion Certificate';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Certificate | <?= APP_NAME ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= getBaseUrl() ?>assets/images/favicon-32x32.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background: #f5f7fb; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;">
    <div class="container py-5" style="max-width: 640px;">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="p-4 text-center text-white" style="background: #092B50;">
                <img src="<?= getBaseUrl() ?>assets/images/logo.png" alt="Pondy IT Solutions" style="height: 48px; background: #fff; padding: 4px 10px; border-radius: 8px; margin-bottom: 10px;">
                <h4 class="fw-bold mb-1">Certificate Verification</h4>
                <div class="small opacity-75">Pondy IT Solutions &bull; Official Credential Check</div>
            </div>
            <div class="card-body p-4">
                <form method="GET" class="input-group mb-4">
                    <input type="text" name="id" class="form-control" placeholder="Enter Certificate ID (e.g. PITS-IN-2026-001)" value="<?= e($certId) ?>" required>
                    <button type="submit" class="btn text-white fw-semibold px-4" style="background: #092B50;">Verify</button>
                </form>

                <?php if ($certId !== ''): ?>
                    <?php if ($record): ?>
                        <div class="alert alert-success border-0 rounded-3 mb-3">
                            <strong>Verified Authentic!</strong> This certificate was officially issued by Pondy IT Solutions.
                        </div>
                        <table class="table table-bordered small mb-0">
                            <tr><th class="bg-light" style="width: 38%;">Certificate ID</th><td class="fw-bold text-primary"><?= e($record['certificate_id']) ?></td></tr>
                            <tr><th class="bg-light">Certificate Type</th><td><?= e($recordType) ?></td></tr>
                            <tr><th class="bg-light">Recipient Name</th><td class="fw-bold"><?= e($record['student_name']) ?></td></tr>
                            <tr><th class="bg-light">Program / Role</th><td><?= e($record['program_title']) ?></td></tr>
                            <tr><th class="bg-light">Plan</th><td><?= e($record['plan_type']) ?> Plan</td></tr>
                            <tr><th class="bg-light">Duration</th><td><?= e($record['duration_text']) ?></td></tr>
                            <tr><th class="bg-light">Period</th><td><?= formatDate($record['start_date']) ?> &ndash; <?= formatDate($record['end_date']) ?></td></tr>
                        </table>
                    <?php else: ?>
                        <div class="alert alert-danger border-0 rounded-3 mb-0">
                            <strong>Not Found:</strong> No issued certificate matched ID <code><?= e($certId) ?></code>. Please verify the ID and try again.
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
