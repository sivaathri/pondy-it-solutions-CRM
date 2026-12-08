<?php
/**
 * PONDY IT SOLUTIONS - Internship Certificate Generator
 */

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/certificates_helper.php';

requireLogin();

$pageTitle = 'Internship Certificate Generator';
$pageSubtitle = 'Live preview, issue, print & download official Pondy IT Solutions internship certificates';
$activeMenu = 'internships';
$activeSub = 'certificate';

$db = getDBConnection();
ensureTrainingTablesExist($db);

$selectedId = (int)($_GET['id'] ?? 0);

// Handle Signature Upload or Certificate Issuance Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $postAction = $_POST['post_action'] ?? 'issue_certificate';

    if ($postAction === 'upload_signature') {
        $res = saveCertificateSignature($db, $_FILES['signature_image'] ?? []);
        setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header("Location: certificate.php" . ($selectedId > 0 ? "?id=" . $selectedId : ""));
        exit;
    }

    $internId = (int)($_POST['intern_id'] ?? 0);
    $certId = trim($_POST['certificate_id'] ?? '');
    $studentName = ucwords(trim($_POST['student_name'] ?? ''));
    $roleTitle = trim($_POST['role_title'] ?? '');
    $durationText = trim($_POST['duration_text'] ?? '');
    $startDate = $_POST['start_date'] ?? date('Y-m-d');
    $endDate = $_POST['end_date'] ?? date('Y-m-d');

    if ($internId > 0 && !empty($certId)) {
        $stmt = $db->prepare("UPDATE internships SET student_name=?, role_title=?, duration_text=?, start_date=?, end_date=?, certificate_id=?, certificate_issued_at=NOW(), status='Completed' WHERE id=?");
        $stmt->execute([$studentName, $roleTitle, $durationText, $startDate, $endDate, $certId, $internId]);
        logActivity(getCurrentUserId(), 'internships', 'certificate', "Issued certificate {$certId} to {$studentName}", $internId);
        setFlash('success', "Certificate {$certId} issued and saved for {$studentName}.");
        header("Location: certificate.php?id=" . $internId);
        exit;
    } else {
        setFlash('danger', 'Please select an intern record to save and issue the certificate.');
    }
}

$allInterns = $db->query("SELECT * FROM internships ORDER BY id DESC")->fetchAll();
$selected = null;
if ($selectedId > 0) {
    foreach ($allInterns as $in) {
        if ((int)$in['id'] === $selectedId) {
            $selected = $in;
            break;
        }
    }
}

$defaultCertId = !empty($selected['certificate_id'])
    ? $selected['certificate_id']
    : generateNextCertificateId($db, 'internships', 'PITS-IN');

$certData = [
    'type'          => 'internship',
    'student_name'  => $selected['student_name'] ?? '  ',
    'title'         => $selected['role_title'] ?? 'Software Development Intern',
    'duration_text' => $selected['duration_text'] ?? '3 Months',
    'start_date'    => $selected['start_date'] ?? date('Y-m-d'),
    'end_date'      => $selected['end_date'] ?? date('Y-m-d', strtotime('+3 months')),
    'certificate_id'=> $defaultCertId,
    'plan_type'     => $selected['plan_type'] ?? 'Free',
];

include __DIR__ . '/../../includes/header.php';
?>

<main class="app-main">
    <div class="container-fluid px-0">
        <?= displayFlash() ?>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <a href="index.php" class="btn btn-sm btn-light border">
                <i data-lucide="arrow-left" style="width: 14px; height: 14px;"></i> Back to Internships
            </a>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-light border fw-semibold" onclick="printCertificateA4()">
                    <i data-lucide="printer" style="width: 14px; height: 14px;"></i> Print A4 Certificate
                </button>
                <button type="button" class="btn btn-sm btn-light border text-danger fw-semibold" id="btnDownloadCertPdf" onclick="downloadCertificatePDF()">
                    <i data-lucide="download" style="width: 14px; height: 14px;"></i> Download PDF
                </button>
            </div>
        </div>

        <!-- Certificate Control Panel -->
        <div class="content-card mb-4">
            <div class="content-card-header d-flex align-items-center justify-content-between">
                <h2 class="content-card-title mb-0">Certificate Details & Live Editor</h2>
                <?php if ($selected): ?>
                    <?= formatTrainingPlanBadge($selected['plan_type'], (float)$selected['fee_amount'], $selected['payment_status']) ?>
                <?php endif; ?>
            </div>
            <div class="content-card-body p-4">
                <form method="POST" id="certGeneratorForm">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Select Registered Intern</label>
                            <select name="intern_id" id="internSelector" class="form-select" onchange="if(this.value) window.location.href='certificate.php?id='+this.value;">
                                <option value="">-- Custom / Manual Preview --</option>
                                <?php foreach ($allInterns as $in): ?>
                                    <option value="<?= $in['id'] ?>" <?= ($selected && (int)$selected['id'] === (int)$in['id']) ? 'selected' : '' ?>>
                                        <?= e($in['intern_code'] . ' - ' . ucwords($in['student_name']) . ' (' . $in['plan_type'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Recipient Name *</label>
                            <input type="text" name="student_name" id="inputCertName" class="form-control live-cert-input" value="<?= e($certData['student_name']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Certificate ID *</label>
                            <input type="text" name="certificate_id" id="inputCertId" class="form-control live-cert-input" value="<?= e($certData['certificate_id']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Internship Role / Domain *</label>
                            <input type="text" name="role_title" id="inputCertTitle" class="form-control live-cert-input" value="<?= e($certData['title']) ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Duration *</label>
                            <input type="text" name="duration_text" id="inputCertDuration" class="form-control live-cert-input" value="<?= e($certData['duration_text']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">From Date *</label>
                            <input type="date" name="start_date" id="inputCertStart" class="form-control live-cert-input" value="<?= e($certData['start_date']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">To Date *</label>
                            <input type="date" name="end_date" id="inputCertEnd" class="form-control live-cert-input" value="<?= e($certData['end_date']) ?>" required>
                        </div>
                    </div>

                    <?php if ($selected): ?>
                        <div class="mt-3 d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary-navy px-4">
                                <i data-lucide="award" style="width: 15px; height: 15px;"></i> Save & Issue Certificate
                            </button>
                        </div>
                    <?php endif; ?>
                </form>

                <hr class="my-3">
                <form method="POST" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="post_action" value="upload_signature">
                    <div class="small fw-semibold text-secondary">
                        <i data-lucide="pen-tool" style="width: 14px; height: 14px;"></i> Authorized Signatory Image (Saved in DB):
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <input type="file" name="signature_image" accept="image/png,image/jpeg,image/webp,image/gif" class="form-control form-control-sm" style="max-width: 260px;" required>
                        <button type="submit" class="btn btn-sm btn-light border fw-semibold">
                            <i data-lucide="upload" style="width: 14px; height: 14px;"></i> Upload Signature
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Exact Certificate Preview -->
        <?php include __DIR__ . '/../../includes/certificate_template.php'; ?>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function formatCertDate(val) {
        if (!val) return '-';
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const p = val.split('-');
        if (p.length === 3) return p[2] + ' ' + months[parseInt(p[1], 10) - 1] + ' ' + p[0];
        return val;
    }

    function syncCertificatePreview() {
        const name = document.getElementById('inputCertName').value.trim() || '  ';
        const title = document.getElementById('inputCertTitle').value.trim() || 'Software Development Intern';
        const duration = document.getElementById('inputCertDuration').value.trim() || '3 Months';
        const start = formatCertDate(document.getElementById('inputCertStart').value);
        const end = formatCertDate(document.getElementById('inputCertEnd').value);
        const certId = document.getElementById('inputCertId').value.trim() || 'PITS-IN-2026-001';

        document.getElementById('certRecipientDisplay').textContent = name.replace(/\b\w/g, l => l.toUpperCase());
        document.getElementById('certProgramDisplay').textContent = title;
        document.getElementById('certDurationDisplay').textContent = duration;
        document.getElementById('certDatesDisplay').textContent = start + ' – To: ' + end;
        document.getElementById('certIdDisplay').textContent = certId;
        renderCertificateQR(certId);
    }

    document.querySelectorAll('.live-cert-input').forEach(inp => {
        inp.addEventListener('input', syncCertificatePreview);
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
