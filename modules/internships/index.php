<?php
/**
 * PONDY IT SOLUTIONS - Internship Management (Free & Paid Plans)
 */

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/certificates_helper.php';

requireLogin();

$pageTitle = 'Internship Management';
$pageSubtitle = 'Manage Free & Paid internship enrollments, fees, and certificate issuance';
$activeMenu = 'internships';
$activeSub = 'list';

$db = getDBConnection();
ensureTrainingTablesExist($db);

// Handle Add / Edit / Delete POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_intern') {
        $editId = (int)($_POST['intern_id'] ?? 0);
        $studentName = ucwords(trim($_POST['student_name'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $college = ucwords(trim($_POST['college_name'] ?? ''));
        $roleTitle = trim($_POST['role_title'] ?? 'Software Development Intern');
        $planType = ($_POST['plan_type'] ?? 'Free') === 'Paid' ? 'Paid' : 'Free';
        $feeAmount = $planType === 'Paid' ? max(0, (float)($_POST['fee_amount'] ?? 0)) : 0.00;
        $paymentStatus = $planType === 'Free' ? 'Free' : (in_array($_POST['payment_status'] ?? '', ['Paid', 'Pending', 'Partial']) ? $_POST['payment_status'] : 'Pending');
        $durationText = trim($_POST['duration_text'] ?? '3 Months');
        $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d');
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d', strtotime('+3 months'));
        $status = in_array($_POST['status'] ?? '', ['Active', 'Completed', 'Dropped']) ? $_POST['status'] : 'Active';
        $notes = trim($_POST['notes'] ?? '');

        if (empty($studentName) || empty($roleTitle)) {
            setFlash('danger', 'Intern name and role title are required.');
        } else {
            try {
                if ($editId > 0) {
                    $stmt = $db->prepare("UPDATE internships SET student_name=?, email=?, phone=?, college_name=?, role_title=?, plan_type=?, fee_amount=?, payment_status=?, duration_text=?, start_date=?, end_date=?, status=?, notes=? WHERE id=?");
                    $stmt->execute([$studentName, $email, $phone, $college, $roleTitle, $planType, $feeAmount, $paymentStatus, $durationText, $startDate, $endDate, $status, $notes, $editId]);
                    logActivity(getCurrentUserId(), 'internships', 'edit', "Updated intern {$studentName}", $editId);
                    setFlash('success', "Intern {$studentName} updated successfully.");
                } else {
                    $internCode = generateNextTrainingCode($db, 'internships', 'intern_code', 'INT');
                    $stmt = $db->prepare("INSERT INTO internships (intern_code, student_name, email, phone, college_name, role_title, plan_type, fee_amount, payment_status, duration_text, start_date, end_date, status, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$internCode, $studentName, $email, $phone, $college, $roleTitle, $planType, $feeAmount, $paymentStatus, $durationText, $startDate, $endDate, $status, $notes, getCurrentUserId()]);
                    $newId = (int)$db->lastInsertId();
                    logActivity(getCurrentUserId(), 'internships', 'create', "Added intern {$studentName} ({$planType} Plan)", $newId);
                    setFlash('success', "Intern {$studentName} ({$internCode}) added successfully.");
                }
            } catch (Exception $e) {
                setFlash('danger', 'Database error: ' . $e->getMessage());
            }
        }
        header("Location: index.php");
        exit;
    }

    if ($action === 'delete_intern') {
        $delId = (int)($_POST['intern_id'] ?? 0);
        if ($delId > 0) {
            $db->prepare("DELETE FROM internships WHERE id = ?")->execute([$delId]);
            setFlash('success', 'Internship record deleted.');
        }
        header("Location: index.php");
        exit;
    }
}

// Filters
$search = trim($_GET['search'] ?? '');
$planFilter = $_GET['plan'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(intern_code LIKE ? OR student_name LIKE ? OR role_title LIKE ? OR college_name LIKE ? OR certificate_id LIKE ?)";
    $like = "%{$search}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}
if ($planFilter === 'Free' || $planFilter === 'Paid') {
    $where[] = "plan_type = ?";
    $params[] = $planFilter;
}
if (in_array($statusFilter, ['Active', 'Completed', 'Dropped'])) {
    $where[] = "status = ?";
    $params[] = $statusFilter;
}

$sql = "SELECT * FROM internships";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY id DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$internsAll = $stmt->fetchAll();
$internsPage = paginateList($internsAll, 'page', 20);
$interns = $internsPage['items'];

// Stats
$stats = $db->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN plan_type = 'Free' THEN 1 ELSE 0 END) as free_count,
    SUM(CASE WHEN plan_type = 'Paid' THEN 1 ELSE 0 END) as paid_count,
    SUM(CASE WHEN plan_type = 'Paid' AND payment_status = 'Paid' THEN fee_amount ELSE 0 END) as paid_revenue,
    SUM(CASE WHEN certificate_id IS NOT NULL AND certificate_id != '' THEN 1 ELSE 0 END) as certs_issued
    FROM internships")->fetch();

$nextInternCode = generateNextTrainingCode($db, 'internships', 'intern_code', 'INT');

include __DIR__ . '/../../includes/header.php';
?>

<main class="app-main">
    <div class="container-fluid px-0">
        <?= displayFlash() ?>

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Total Interns</span>
                        <div class="metric-icon-box icon-blue"><i data-lucide="graduation-cap" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['total'] ?? 0) ?></div>
                    <div class="metric-subtext">All registered interns</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Free Plan</span>
                        <div class="metric-icon-box icon-teal"><i data-lucide="gift" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['free_count'] ?? 0) ?></div>
                    <div class="metric-subtext">Zero-fee / stipend-free</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Paid Plan</span>
                        <div class="metric-icon-box icon-yellow"><i data-lucide="indian-rupee" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['paid_count'] ?? 0) ?></div>
                    <div class="metric-subtext">Collected: <?= formatCurrency($stats['paid_revenue'] ?? 0) ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Certificates Issued</span>
                        <div class="metric-icon-box icon-green"><i data-lucide="award" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['certs_issued'] ?? 0) ?></div>
                    <div class="metric-subtext"><a href="certificate.php" class="text-decoration-none fw-semibold">Open Generator &rarr;</a></div>
                </div>
            </div>
        </div>

        <!-- Toolbar & Filter Bar -->
        <div class="content-card mb-4">
            <div class="content-card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <form method="GET" class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                        <input type="text" name="search" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Search intern, college, role..." value="<?= e($search) ?>">
                        <select name="plan" class="form-select form-select-sm" style="max-width: 145px;">
                            <option value="">All Plans</option>
                            <option value="Free" <?= $planFilter === 'Free' ? 'selected' : '' ?>>Free Plan</option>
                            <option value="Paid" <?= $planFilter === 'Paid' ? 'selected' : '' ?>>Paid Plan</option>
                        </select>
                        <select name="status" class="form-select form-select-sm" style="max-width: 145px;">
                            <option value="">All Status</option>
                            <option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="Dropped" <?= $statusFilter === 'Dropped' ? 'selected' : '' ?>>Dropped</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-light border">Filter</button>
                        <?php if ($search !== '' || $planFilter !== '' || $statusFilter !== ''): ?>
                            <a href="index.php" class="btn btn-sm btn-link text-secondary">Reset</a>
                        <?php endif; ?>
                    </form>

                    <div class="d-flex gap-2">
                        <a href="certificate.php" class="btn btn-sm btn-light border fw-semibold">
                            <i data-lucide="award" style="width: 15px; height: 15px;"></i> Generate Certificate
                        </a>
                        <button type="button" class="btn btn-sm btn-primary-navy" onclick="openInternModal()">
                            <i data-lucide="plus" style="width: 15px; height: 15px;"></i> Add Intern
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Interns Table -->
        <div class="content-card">
            <div class="content-card-header">
                <h2 class="content-card-title">Internship Enrollments (<?= $internsPage['total_items'] ?>)</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-custom align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 60px;">Sl. No.</th>
                            <th>Code</th>
                            <th>Intern Name & College</th>
                            <th>Role / Domain</th>
                            <th>Plan & Fee</th>
                            <th>Duration & Dates</th>
                            <th>Status</th>
                            <th>Certificate</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($interns)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    No internship enrollments found. Click <strong>Add Intern</strong> to create a Free or Paid internship record.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $slNo = $internsPage['start_sl']; foreach ($interns as $row): ?>
                                <tr>
                                    <td class="fw-semibold text-muted small"><?= $slNo++ ?></td>
                                    <td class="fw-bold text-primary small"><?= e($row['intern_code']) ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= e($row['student_name']) ?></div>
                                        <?php if (!empty($row['college_name'])): ?>
                                            <div class="small text-muted"><?= e($row['college_name']) ?></div>
                                        <?php endif; ?>
                                        <div class="small text-muted" style="font-size: 0.75rem;">
                                            <?= e($row['phone']) ?><?= (!empty($row['phone']) && !empty($row['email'])) ? ' • ' : '' ?><?= e($row['email']) ?>
                                        </div>
                                    </td>
                                    <td class="fw-semibold text-dark small"><?= e($row['role_title']) ?></td>
                                    <td><?= formatTrainingPlanBadge($row['plan_type'], (float)$row['fee_amount'], $row['payment_status']) ?></td>
                                    <td class="small">
                                        <div class="fw-semibold text-dark"><?= e($row['duration_text']) ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= formatDate($row['start_date']) ?> &ndash; <?= formatDate($row['end_date']) ?></div>
                                    </td>
                                    <td><?= renderStatusBadge($row['status']) ?></td>
                                    <td>
                                        <?php if (!empty($row['certificate_id'])): ?>
                                            <a href="certificate.php?id=<?= $row['id'] ?>" class="badge bg-success-subtle text-success-emphasis border border-success-subtle text-decoration-none px-2 py-1">
                                                <i data-lucide="check-circle" style="width: 12px; height: 12px;"></i> <?= e($row['certificate_id']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">Not Issued</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a href="certificate.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-light border text-primary" title="Generate Certificate">
                                                <i data-lucide="award" style="width: 14px; height: 14px;"></i> Certificate
                                            </a>
                                            <button type="button" class="btn btn-sm btn-light border" onclick='openInternModal(<?= json_encode($row) ?>)' title="Edit">
                                                <i data-lucide="edit-2" style="width: 14px; height: 14px;"></i>
                                            </button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this intern record?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_intern">
                                                <input type="hidden" name="intern_id" value="<?= $row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-light border text-danger" title="Delete">
                                                    <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= renderPagination($internsPage) ?>
        </div>
    </div>
</main>

<!-- Add / Edit Intern Modal -->
<div class="modal fade" id="internModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST" id="internForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_intern">
                <input type="hidden" name="intern_id" id="internIdInput" value="0">

                <div class="modal-header border-bottom py-3 px-4 bg-light">
                    <h5 class="modal-title fw-bold fs-6" id="internModalTitle">Add New Intern (<?= e($nextInternCode) ?>)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Intern Full Name *</label>
                            <input type="text" name="student_name" id="internName" class="form-control" required placeholder="e.g. Arun Kumar">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Internship Role / Domain *</label>
                            <input type="text" name="role_title" id="internRole" class="form-control" required value="Software Development Intern">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">College / University</label>
                            <input type="text" name="college_name" id="internCollege" class="form-control" placeholder="e.g. Pondicherry University">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Phone</label>
                            <input type="text" name="phone" id="internPhone" class="form-control" placeholder="+91 ...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="internEmail" class="form-control" placeholder="name@email.com">
                        </div>

                        <!-- Free & Paid Plan Section -->
                        <div class="col-12">
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold">Internship Plan *</label>
                                        <select name="plan_type" id="internPlanType" class="form-select" onchange="toggleInternPlanFields()">
                                            <option value="Free">Free Plan (₹0)</option>
                                            <option value="Paid">Paid Plan</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 paid-plan-field" style="display: none;">
                                        <label class="form-label small fw-semibold">Fee Amount (<?= CURRENCY_SYMBOL ?>)</label>
                                        <input type="number" step="0.01" name="fee_amount" id="internFeeAmount" class="form-control" value="0.00">
                                    </div>
                                    <div class="col-md-4 paid-plan-field" style="display: none;">
                                        <label class="form-label small fw-semibold">Payment Status</label>
                                        <select name="payment_status" id="internPaymentStatus" class="form-select">
                                            <option value="Paid">Paid</option>
                                            <option value="Pending">Pending</option>
                                            <option value="Partial">Partial</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Duration *</label>
                            <input type="text" name="duration_text" id="internDuration" class="form-control" value="3 Months" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Start Date *</label>
                            <input type="date" name="start_date" id="internStartDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">End Date *</label>
                            <input type="date" name="end_date" id="internEndDate" class="form-control" value="<?= date('Y-m-d', strtotime('+3 months')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="internStatus" class="form-select">
                                <option value="Active">Active</option>
                                <option value="Completed">Completed</option>
                                <option value="Dropped">Dropped</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Notes</label>
                            <textarea name="notes" id="internNotes" class="form-control" rows="2" placeholder="Project assigned, mentor remarks..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top py-3 px-4 bg-light">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary-navy px-4">Save Intern</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let internModalInstance = null;
document.addEventListener('DOMContentLoaded', function() {
    const el = document.getElementById('internModal');
    if (el && typeof bootstrap !== 'undefined') {
        internModalInstance = new bootstrap.Modal(el);
    }
});

function toggleInternPlanFields() {
    const plan = document.getElementById('internPlanType').value;
    document.querySelectorAll('.paid-plan-field').forEach(el => {
        el.style.display = (plan === 'Paid') ? 'block' : 'none';
    });
}

function openInternModal(data = null) {
    if (data) {
        document.getElementById('internModalTitle').textContent = 'Edit Intern: ' + data.intern_code;
        document.getElementById('internIdInput').value = data.id;
        document.getElementById('internName').value = data.student_name || '';
        document.getElementById('internRole').value = data.role_title || '';
        document.getElementById('internCollege').value = data.college_name || '';
        document.getElementById('internPhone').value = data.phone || '';
        document.getElementById('internEmail').value = data.email || '';
        document.getElementById('internPlanType').value = data.plan_type || 'Free';
        document.getElementById('internFeeAmount').value = data.fee_amount || '0.00';
        document.getElementById('internPaymentStatus').value = data.payment_status || 'Pending';
        document.getElementById('internDuration').value = data.duration_text || '3 Months';
        document.getElementById('internStartDate').value = data.start_date || '';
        document.getElementById('internEndDate').value = data.end_date || '';
        document.getElementById('internStatus').value = data.status || 'Active';
        document.getElementById('internNotes').value = data.notes || '';
    } else {
        document.getElementById('internModalTitle').textContent = 'Add New Intern (<?= e($nextInternCode) ?>)';
        document.getElementById('internForm').reset();
        document.getElementById('internIdInput').value = '0';
        document.getElementById('internRole').value = 'Software Development Intern';
        document.getElementById('internDuration').value = '3 Months';
        document.getElementById('internStartDate').value = '<?= date('Y-m-d') ?>';
        document.getElementById('internEndDate').value = '<?= date('Y-m-d', strtotime('+3 months')) ?>';
    }
    toggleInternPlanFields();
    if (internModalInstance) internModalInstance.show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
