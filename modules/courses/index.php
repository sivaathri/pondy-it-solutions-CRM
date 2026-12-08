<?php
/**
 * PONDY IT SOLUTIONS - Course Management (Free & Paid Plans)
 */

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/certificates_helper.php';

requireLogin();

$pageTitle = 'Course Management';
$pageSubtitle = 'Manage Free & Paid course enrollments, fees, and course certificate issuance';
$activeMenu = 'courses';
$activeSub = 'list';

$db = getDBConnection();
ensureTrainingTablesExist($db);

// Handle Add / Edit / Delete POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_course') {
        $editId = (int)($_POST['course_id'] ?? 0);
        $studentName = ucwords(trim($_POST['student_name'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $college = ucwords(trim($_POST['college_name'] ?? ''));
        $courseName = trim($_POST['course_name'] ?? 'Full Stack Web Development');
        $planType = ($_POST['plan_type'] ?? 'Free') === 'Paid' ? 'Paid' : 'Free';
        $feeAmount = $planType === 'Paid' ? max(0, (float)($_POST['fee_amount'] ?? 0)) : 0.00;
        $paymentStatus = $planType === 'Free' ? 'Free' : (in_array($_POST['payment_status'] ?? '', ['Paid', 'Pending', 'Partial']) ? $_POST['payment_status'] : 'Pending');
        $durationText = trim($_POST['duration_text'] ?? '3 Months');
        $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d');
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d', strtotime('+3 months'));
        $status = in_array($_POST['status'] ?? '', ['Active', 'Completed', 'Dropped']) ? $_POST['status'] : 'Active';
        $notes = trim($_POST['notes'] ?? '');

        if (empty($studentName) || empty($courseName)) {
            setFlash('danger', 'Student name and course name are required.');
        } else {
            try {
                if ($editId > 0) {
                    $stmt = $db->prepare("UPDATE courses SET student_name=?, email=?, phone=?, college_name=?, course_name=?, plan_type=?, fee_amount=?, payment_status=?, duration_text=?, start_date=?, end_date=?, status=?, notes=? WHERE id=?");
                    $stmt->execute([$studentName, $email, $phone, $college, $courseName, $planType, $feeAmount, $paymentStatus, $durationText, $startDate, $endDate, $status, $notes, $editId]);
                    logActivity(getCurrentUserId(), 'courses', 'edit', "Updated course enrollment for {$studentName}", $editId);
                    setFlash('success', "Course enrollment for {$studentName} updated successfully.");
                } else {
                    $enrollCode = generateNextTrainingCode($db, 'courses', 'enrollment_code', 'CRS');
                    $stmt = $db->prepare("INSERT INTO courses (enrollment_code, student_name, email, phone, college_name, course_name, plan_type, fee_amount, payment_status, duration_text, start_date, end_date, status, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$enrollCode, $studentName, $email, $phone, $college, $courseName, $planType, $feeAmount, $paymentStatus, $durationText, $startDate, $endDate, $status, $notes, getCurrentUserId()]);
                    $newId = (int)$db->lastInsertId();
                    logActivity(getCurrentUserId(), 'courses', 'create', "Enrolled {$studentName} in {$courseName} ({$planType} Plan)", $newId);
                    setFlash('success', "Student {$studentName} ({$enrollCode}) enrolled successfully.");
                }
            } catch (Exception $e) {
                setFlash('danger', 'Database error: ' . $e->getMessage());
            }
        }
        header("Location: index.php");
        exit;
    }

    if ($action === 'delete_course') {
        $delId = (int)($_POST['course_id'] ?? 0);
        if ($delId > 0) {
            $db->prepare("DELETE FROM courses WHERE id = ?")->execute([$delId]);
            setFlash('success', 'Course enrollment deleted.');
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
    $where[] = "(enrollment_code LIKE ? OR student_name LIKE ? OR course_name LIKE ? OR college_name LIKE ? OR certificate_id LIKE ?)";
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

$sql = "SELECT * FROM courses";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY id DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$coursesAll = $stmt->fetchAll();
$coursesPage = paginateList($coursesAll, 'page', 20);
$courses = $coursesPage['items'];

// Stats
$stats = $db->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN plan_type = 'Free' THEN 1 ELSE 0 END) as free_count,
    SUM(CASE WHEN plan_type = 'Paid' THEN 1 ELSE 0 END) as paid_count,
    SUM(CASE WHEN plan_type = 'Paid' AND payment_status = 'Paid' THEN fee_amount ELSE 0 END) as paid_revenue,
    SUM(CASE WHEN certificate_id IS NOT NULL AND certificate_id != '' THEN 1 ELSE 0 END) as certs_issued
    FROM courses")->fetch();

$nextEnrollCode = generateNextTrainingCode($db, 'courses', 'enrollment_code', 'CRS');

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
                        <span class="metric-label">Total Enrollments</span>
                        <div class="metric-icon-box icon-blue"><i data-lucide="book-open" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['total'] ?? 0) ?></div>
                    <div class="metric-subtext">All course students</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Free Plan</span>
                        <div class="metric-icon-box icon-teal"><i data-lucide="gift" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['free_count'] ?? 0) ?></div>
                    <div class="metric-subtext">Free training enrollments</div>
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
                        <input type="text" name="search" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Search student, course, code..." value="<?= e($search) ?>">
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
                        <button type="button" class="btn btn-sm btn-primary-navy" onclick="openCourseModal()">
                            <i data-lucide="plus" style="width: 15px; height: 15px;"></i> Add Enrollment
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Courses Table -->
        <div class="content-card">
            <div class="content-card-header">
                <h2 class="content-card-title">Course Enrollments (<?= $coursesPage['total_items'] ?>)</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-custom align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 60px;">Sl. No.</th>
                            <th>Code</th>
                            <th>Student Name</th>
                            <th>Course Name</th>
                            <th>Plan & Fee</th>
                            <th>Duration & Dates</th>
                            <th>Status</th>
                            <th>Certificate</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($courses)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    No course enrollments found. Click <strong>Add Enrollment</strong> to create a Free or Paid course record.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $slNo = $coursesPage['start_sl']; foreach ($courses as $row): ?>
                                <tr>
                                    <td class="fw-semibold text-muted small"><?= $slNo++ ?></td>
                                    <td class="fw-bold text-primary small"><?= e($row['enrollment_code']) ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= e($row['student_name']) ?></div>
                                        <?php if (!empty($row['college_name'])): ?>
                                            <div class="small text-muted"><?= e($row['college_name']) ?></div>
                                        <?php endif; ?>
                                        <div class="small text-muted" style="font-size: 0.75rem;">
                                            <?= e($row['phone']) ?><?= (!empty($row['phone']) && !empty($row['email'])) ? ' • ' : '' ?><?= e($row['email']) ?>
                                        </div>
                                    </td>
                                    <td class="fw-semibold text-dark small"><?= e($row['course_name']) ?></td>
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
                                            <button type="button" class="btn btn-sm btn-light border" onclick='openCourseModal(<?= json_encode($row) ?>)' title="Edit">
                                                <i data-lucide="edit-2" style="width: 14px; height: 14px;"></i>
                                            </button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this course enrollment?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_course">
                                                <input type="hidden" name="course_id" value="<?= $row['id'] ?>">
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
            <?= renderPagination($coursesPage) ?>
        </div>
    </div>
</main>

<!-- Add / Edit Course Enrollment Modal -->
<div class="modal fade" id="courseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST" id="courseForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_course">
                <input type="hidden" name="course_id" id="courseIdInput" value="0">

                <div class="modal-header border-bottom py-3 px-4 bg-light">
                    <h5 class="modal-title fw-bold fs-6" id="courseModalTitle">Add Course Enrollment (<?= e($nextEnrollCode) ?>)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Student Full Name *</label>
                            <input type="text" name="student_name" id="courseStudentName" class="form-control" required placeholder="e.g. Priya Dharshini">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Course Name *</label>
                            <input type="text" name="course_name" id="courseTitle" class="form-control" required value="Full Stack Web Development">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">College / Organization</label>
                            <input type="text" name="college_name" id="courseCollege" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Phone</label>
                            <input type="text" name="phone" id="coursePhone" class="form-control" placeholder="+91 ...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="courseEmail" class="form-control" placeholder="name@email.com">
                        </div>

                        <!-- Free & Paid Plan Section -->
                        <div class="col-12">
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold">Course Plan *</label>
                                        <select name="plan_type" id="coursePlanType" class="form-select" onchange="toggleCoursePlanFields()">
                                            <option value="Free">Free Plan (₹0)</option>
                                            <option value="Paid">Paid Plan</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 paid-course-field" style="display: none;">
                                        <label class="form-label small fw-semibold">Course Fee (<?= CURRENCY_SYMBOL ?>)</label>
                                        <input type="number" step="0.01" name="fee_amount" id="courseFeeAmount" class="form-control" value="0.00">
                                    </div>
                                    <div class="col-md-4 paid-course-field" style="display: none;">
                                        <label class="form-label small fw-semibold">Payment Status</label>
                                        <select name="payment_status" id="coursePaymentStatus" class="form-select">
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
                            <input type="text" name="duration_text" id="courseDuration" class="form-control" value="3 Months" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Start Date *</label>
                            <input type="date" name="start_date" id="courseStartDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">End Date *</label>
                            <input type="date" name="end_date" id="courseEndDate" class="form-control" value="<?= date('Y-m-d', strtotime('+3 months')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="courseStatus" class="form-select">
                                <option value="Active">Active</option>
                                <option value="Completed">Completed</option>
                                <option value="Dropped">Dropped</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Notes</label>
                            <textarea name="notes" id="courseNotes" class="form-control" rows="2" placeholder="Batch, syllabus, mentor remarks..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top py-3 px-4 bg-light">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary-navy px-4">Save Enrollment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let courseModalInstance = null;
document.addEventListener('DOMContentLoaded', function() {
    const el = document.getElementById('courseModal');
    if (el && typeof bootstrap !== 'undefined') {
        courseModalInstance = new bootstrap.Modal(el);
    }
});

function toggleCoursePlanFields() {
    const plan = document.getElementById('coursePlanType').value;
    document.querySelectorAll('.paid-course-field').forEach(el => {
        el.style.display = (plan === 'Paid') ? 'block' : 'none';
    });
}

function openCourseModal(data = null) {
    if (data) {
        document.getElementById('courseModalTitle').textContent = 'Edit Enrollment: ' + data.enrollment_code;
        document.getElementById('courseIdInput').value = data.id;
        document.getElementById('courseStudentName').value = data.student_name || '';
        document.getElementById('courseTitle').value = data.course_name || '';
        document.getElementById('courseCollege').value = data.college_name || '';
        document.getElementById('coursePhone').value = data.phone || '';
        document.getElementById('courseEmail').value = data.email || '';
        document.getElementById('coursePlanType').value = data.plan_type || 'Free';
        document.getElementById('courseFeeAmount').value = data.fee_amount || '0.00';
        document.getElementById('coursePaymentStatus').value = data.payment_status || 'Pending';
        document.getElementById('courseDuration').value = data.duration_text || '3 Months';
        document.getElementById('courseStartDate').value = data.start_date || '';
        document.getElementById('courseEndDate').value = data.end_date || '';
        document.getElementById('courseStatus').value = data.status || 'Active';
        document.getElementById('courseNotes').value = data.notes || '';
    } else {
        document.getElementById('courseModalTitle').textContent = 'Add Course Enrollment (<?= e($nextEnrollCode) ?>)';
        document.getElementById('courseForm').reset();
        document.getElementById('courseIdInput').value = '0';
        document.getElementById('courseTitle').value = 'Full Stack Web Development';
        document.getElementById('courseDuration').value = '3 Months';
        document.getElementById('courseStartDate').value = '<?= date('Y-m-d') ?>';
        document.getElementById('courseEndDate').value = '<?= date('Y-m-d', strtotime('+3 months')) ?>';
    }
    toggleCoursePlanFields();
    if (courseModalInstance) courseModalInstance.show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
