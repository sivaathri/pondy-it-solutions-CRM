<?php
/**
 * PONDY IT SOLUTIONS - Follow-ups & Reminders Management
 */

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();

$pageTitle = 'Follow-ups & Reminders';
$pageSubtitle = 'Track client calls, meetings, payment reminders, and scheduled follow-ups';
$activeMenu = 'followups';

$db = getDBConnection();
if (!$db) {
    header("Location: " . getBaseUrl() . "database/install.php");
    exit;
}

// Auto-create followups table if not present
$db->exec("CREATE TABLE IF NOT EXISTS followups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    followup_code VARCHAR(30) NOT NULL UNIQUE,
    title VARCHAR(180) NOT NULL,
    client_id INT DEFAULT NULL,
    enquiry_id INT DEFAULT NULL,
    contact_name VARCHAR(150) DEFAULT NULL,
    contact_phone VARCHAR(40) DEFAULT NULL,
    followup_type ENUM('Call','Meeting','Email','WhatsApp','Payment Reminder','Demo','Other') NOT NULL DEFAULT 'Call',
    priority ENUM('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
    reminder_date DATE NOT NULL,
    reminder_time TIME DEFAULT NULL,
    status ENUM('Pending','Completed','Snoozed','Cancelled') NOT NULL DEFAULT 'Pending',
    notes TEXT DEFAULT NULL,
    assigned_to INT DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_followup') {
        $editId = (int)($_POST['followup_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $clientId = !empty($_POST['client_id']) ? (int)$_POST['client_id'] : null;
        $enquiryId = !empty($_POST['enquiry_id']) ? (int)$_POST['enquiry_id'] : null;
        $contactName = ucwords(trim($_POST['contact_name'] ?? ''));
        $contactPhone = trim($_POST['contact_phone'] ?? '');
        $type = $_POST['followup_type'] ?? 'Call';
        $priority = $_POST['priority'] ?? 'Medium';
        $reminderDate = !empty($_POST['reminder_date']) ? $_POST['reminder_date'] : date('Y-m-d');
        $reminderTime = !empty($_POST['reminder_time']) ? $_POST['reminder_time'] : null;
        $status = $_POST['status'] ?? 'Pending';
        $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : getCurrentUserId();
        $notes = trim($_POST['notes'] ?? '');

        if (empty($title)) {
            setFlash('danger', 'Follow-up title is required.');
        } else {
            try {
                $completedAt = ($status === 'Completed') ? date('Y-m-d H:i:s') : null;
                if ($editId > 0) {
                    $stmt = $db->prepare("UPDATE followups SET title=?, client_id=?, enquiry_id=?, contact_name=?, contact_phone=?, followup_type=?, priority=?, reminder_date=?, reminder_time=?, status=?, notes=?, assigned_to=?, completed_at=COALESCE(completed_at, ?) WHERE id=?");
                    $stmt->execute([$title, $clientId, $enquiryId, $contactName, $contactPhone, $type, $priority, $reminderDate, $reminderTime, $status, $notes, $assignedTo, $completedAt, $editId]);
                    logActivity(getCurrentUserId(), 'followups', 'edit', "Updated follow-up: {$title}", $editId);
                    setFlash('success', "Follow-up '{$title}' updated.");
                } else {
                    $year = date('Y');
                    $nextCode = "FLW-{$year}-001";
                    $last = $db->query("SELECT followup_code FROM followups ORDER BY id DESC LIMIT 1")->fetchColumn();
                    if ($last && preg_match('/-(\d+)$/', $last, $m)) {
                        $nextCode = "FLW-{$year}-" . str_pad((int)$m[1] + 1, 3, '0', STR_PAD_LEFT);
                    }
                    $stmt = $db->prepare("INSERT INTO followups (followup_code, title, client_id, enquiry_id, contact_name, contact_phone, followup_type, priority, reminder_date, reminder_time, status, notes, assigned_to, completed_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$nextCode, $title, $clientId, $enquiryId, $contactName, $contactPhone, $type, $priority, $reminderDate, $reminderTime, $status, $notes, $assignedTo, $completedAt, getCurrentUserId()]);
                    $newId = (int)$db->lastInsertId();
                    logActivity(getCurrentUserId(), 'followups', 'create', "Created follow-up {$nextCode}: {$title}", $newId);
                    setFlash('success', "Follow-up {$nextCode} added.");
                }
            } catch (Exception $e) {
                setFlash('danger', 'Error saving follow-up: ' . $e->getMessage());
            }
        }
        header("Location: index.php");
        exit;
    }

    if ($action === 'mark_done') {
        $fid = (int)($_POST['followup_id'] ?? 0);
        if ($fid > 0) {
            $db->prepare("UPDATE followups SET status='Completed', completed_at=NOW() WHERE id=?")->execute([$fid]);
            setFlash('success', 'Follow-up marked as Completed.');
        }
        header("Location: index.php");
        exit;
    }

    if ($action === 'delete_followup') {
        $fid = (int)($_POST['followup_id'] ?? 0);
        if ($fid > 0) {
            $db->prepare("DELETE FROM followups WHERE id=?")->execute([$fid]);
            setFlash('success', 'Follow-up deleted.');
        }
        header("Location: index.php");
        exit;
    }
}

// Filters
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$scheduleFilter = $_GET['when'] ?? '';
$priorityFilter = $_GET['priority'] ?? '';

$where = ["1=1"];
$params = [];

if ($search !== '') {
    $where[] = "(f.followup_code LIKE ? OR f.title LIKE ? OR f.contact_name LIKE ? OR f.contact_phone LIKE ? OR c.company_name LIKE ?)";
    $like = "%{$search}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}
if (in_array($statusFilter, ['Pending', 'Completed', 'Snoozed', 'Cancelled'], true)) {
    $where[] = "f.status = ?";
    $params[] = $statusFilter;
}
if (in_array($priorityFilter, ['Low', 'Medium', 'High', 'Urgent'], true)) {
    $where[] = "f.priority = ?";
    $params[] = $priorityFilter;
}
if ($scheduleFilter === 'today') {
    $where[] = "f.reminder_date = CURRENT_DATE() AND f.status = 'Pending'";
} elseif ($scheduleFilter === 'overdue') {
    $where[] = "f.reminder_date < CURRENT_DATE() AND f.status = 'Pending'";
} elseif ($scheduleFilter === 'upcoming') {
    $where[] = "f.reminder_date > CURRENT_DATE() AND f.status = 'Pending'";
}

$whereClause = implode(" AND ", $where);

$sql = "SELECT f.*, c.company_name, c.client_name, e.enquiry_code, e.project_title, u.full_name as assigned_name
        FROM followups f
        LEFT JOIN clients c ON f.client_id = c.id
        LEFT JOIN enquiries e ON f.enquiry_id = e.id
        LEFT JOIN users u ON f.assigned_to = u.id
        WHERE {$whereClause}
        ORDER BY f.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$followupsAll = $stmt->fetchAll();
$followupsPage = paginateList($followupsAll, 'page', 20);
$followups = $followupsPage['items'];

// Stats
$stats = $db->query("SELECT
    COUNT(*) as total,
    SUM(CASE WHEN reminder_date = CURRENT_DATE() AND status = 'Pending' THEN 1 ELSE 0 END) as due_today,
    SUM(CASE WHEN reminder_date < CURRENT_DATE() AND status = 'Pending' THEN 1 ELSE 0 END) as overdue,
    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed
    FROM followups")->fetch();

$clients = $db->query("SELECT id, company_name, client_name, phone FROM clients ORDER BY company_name ASC")->fetchAll();
$enquiries = $db->query("SELECT id, enquiry_code, project_title FROM enquiries ORDER BY id DESC LIMIT 50")->fetchAll();
$users = $db->query("SELECT id, full_name FROM users WHERE employment_status = 'Active' ORDER BY full_name ASC")->fetchAll();

$flash = getFlash();

include __DIR__ . '/../../includes/header.php';
?>

<main class="app-main">
    <div class="container-fluid px-0">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show small mb-3" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Total Follow-ups</span>
                        <div class="metric-icon-box icon-blue"><i data-lucide="bell-ring" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['total'] ?? 0) ?></div>
                    <div class="metric-subtext">All scheduled reminders</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Due Today</span>
                        <div class="metric-icon-box icon-yellow"><i data-lucide="calendar-clock" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['due_today'] ?? 0) ?></div>
                    <div class="metric-subtext"><a href="index.php?when=today" class="text-decoration-none fw-semibold">View Today &rarr;</a></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Overdue</span>
                        <div class="metric-icon-box icon-red"><i data-lucide="alert-circle" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value text-danger"><?= (int)($stats['overdue'] ?? 0) ?></div>
                    <div class="metric-subtext"><a href="index.php?when=overdue" class="text-decoration-none text-danger fw-semibold">Needs Action &rarr;</a></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="metric-card">
                    <div class="metric-card-top">
                        <span class="metric-label">Completed</span>
                        <div class="metric-icon-box icon-green"><i data-lucide="check-circle-2" style="width: 20px;"></i></div>
                    </div>
                    <div class="metric-value"><?= (int)($stats['completed'] ?? 0) ?></div>
                    <div class="metric-subtext">Closed follow-ups</div>
                </div>
            </div>
        </div>

        <!-- Filter & Action Toolbar -->
        <div class="content-card mb-4">
            <div class="content-card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <form method="GET" class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                        <input type="text" name="search" class="form-control form-control-sm" style="max-width: 220px;" placeholder="Search follow-up, client..." value="<?= e($search) ?>">
                        <select name="when" class="form-select form-select-sm" style="max-width: 140px;">
                            <option value="">All Dates</option>
                            <option value="today" <?= $scheduleFilter === 'today' ? 'selected' : '' ?>>Due Today</option>
                            <option value="overdue" <?= $scheduleFilter === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                            <option value="upcoming" <?= $scheduleFilter === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
                        </select>
                        <select name="status" class="form-select form-select-sm" style="max-width: 135px;">
                            <option value="">All Status</option>
                            <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="Snoozed" <?= $statusFilter === 'Snoozed' ? 'selected' : '' ?>>Snoozed</option>
                            <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                        <select name="priority" class="form-select form-select-sm" style="max-width: 135px;">
                            <option value="">All Priority</option>
                            <option value="Urgent" <?= $priorityFilter === 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                            <option value="High" <?= $priorityFilter === 'High' ? 'selected' : '' ?>>High</option>
                            <option value="Medium" <?= $priorityFilter === 'Medium' ? 'selected' : '' ?>>Medium</option>
                            <option value="Low" <?= $priorityFilter === 'Low' ? 'selected' : '' ?>>Low</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-light border">Filter</button>
                        <?php if ($search !== '' || $statusFilter !== '' || $scheduleFilter !== '' || $priorityFilter !== ''): ?>
                            <a href="index.php" class="btn btn-sm btn-link text-secondary">Reset</a>
                        <?php endif; ?>
                    </form>

                    <button type="button" class="btn btn-sm btn-primary-navy" onclick="openFollowupModal()">
                        <i data-lucide="plus" style="width: 15px; height: 15px;"></i> Add Follow-up
                    </button>
                </div>
            </div>
        </div>

        <!-- Follow-ups Table -->
        <div class="content-card">
            <div class="content-card-header">
                <h2 class="content-card-title">Follow-ups & Reminders (<?= $followupsPage['total_items'] ?>)</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-custom align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 60px;">Sl. No.</th>
                            <th>Code</th>
                            <th>Follow-up / Reminder</th>
                            <th>Client / Contact</th>
                            <th>Type & Priority</th>
                            <th>Reminder Date</th>
                            <th>Assigned To</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($followups)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    No follow-ups or reminders found. Click <strong>Add Follow-up</strong> to schedule one.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $slNo = $followupsPage['start_sl']; foreach ($followups as $row):
                                $isPending = $row['status'] === 'Pending';
                                $isOverdue = $isPending && strtotime($row['reminder_date']) < strtotime(date('Y-m-d'));
                                $isToday = $isPending && $row['reminder_date'] === date('Y-m-d');
                                $prioClass = match ($row['priority']) {
                                    'Urgent' => 'bg-danger-subtle text-danger border-danger-subtle',
                                    'High'   => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                                    'Low'    => 'bg-light text-secondary border',
                                    default  => 'bg-info-subtle text-info-emphasis border-info-subtle',
                                };
                            ?>
                                <tr>
                                    <td class="fw-semibold text-muted small"><?= $slNo++ ?></td>
                                    <td class="fw-bold text-primary small"><?= e($row['followup_code']) ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= e($row['title']) ?></div>
                                        <?php if (!empty($row['notes'])): ?>
                                            <div class="small text-muted text-truncate" style="max-width: 240px;"><?= e($row['notes']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold small text-dark">
                                            <?= e($row['company_name'] ?: ($row['contact_name'] ?: '-')) ?>
                                        </div>
                                        <?php if (!empty($row['contact_phone'])): ?>
                                            <div class="small text-muted"><?= e($row['contact_phone']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($row['enquiry_code'])): ?>
                                            <div class="small text-primary" style="font-size: 0.72rem;"><?= e($row['enquiry_code']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border mb-1"><?= e($row['followup_type']) ?></span><br>
                                        <span class="badge border rounded-pill <?= $prioClass ?>" style="font-size: 0.7rem;"><?= e($row['priority']) ?></span>
                                    </td>
                                    <td class="small">
                                        <div class="fw-bold <?= $isOverdue ? 'text-danger' : ($isToday ? 'text-warning-emphasis' : 'text-dark') ?>">
                                            <?= formatDate($row['reminder_date']) ?>
                                            <?php if ($isOverdue): ?>
                                                <span class="badge bg-danger text-white ms-1" style="font-size: 0.65rem;">Overdue</span>
                                            <?php elseif ($isToday): ?>
                                                <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;">Today</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($row['reminder_time'])): ?>
                                            <div class="text-muted" style="font-size: 0.75rem;"><?= date('h:i A', strtotime($row['reminder_time'])) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-secondary"><?= e($row['assigned_name'] ?: '-') ?></td>
                                    <td><?= renderStatusBadge($row['status']) ?></td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <?php if ($row['status'] !== 'Completed'): ?>
                                                <form method="POST" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="mark_done">
                                                    <input type="hidden" name="followup_id" value="<?= $row['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-light border text-success" title="Mark Completed">
                                                        <i data-lucide="check" style="width: 14px; height: 14px;"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-light border" onclick='openFollowupModal(<?= json_encode($row) ?>)' title="Edit">
                                                <i data-lucide="edit-2" style="width: 14px; height: 14px;"></i>
                                            </button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this follow-up?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_followup">
                                                <input type="hidden" name="followup_id" value="<?= $row['id'] ?>">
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
            <?= renderPagination($followupsPage) ?>
        </div>
    </div>
</main>

<!-- Add / Edit Follow-up Modal -->
<div class="modal fade" id="followupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST" id="followupForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_followup">
                <input type="hidden" name="followup_id" id="flwIdInput" value="0">

                <div class="modal-header border-bottom py-3 px-4 bg-light">
                    <h5 class="modal-title fw-bold fs-6" id="flwModalTitle">Add Follow-up / Reminder</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Follow-up Title / Subject *</label>
                            <input type="text" name="title" id="flwTitle" class="form-control" required placeholder="e.g. Call regarding CRM quotation approval">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Type</label>
                            <select name="followup_type" id="flwType" class="form-select">
                                <option value="Call">Call</option>
                                <option value="WhatsApp">WhatsApp</option>
                                <option value="Meeting">Meeting</option>
                                <option value="Email">Email</option>
                                <option value="Payment Reminder">Payment Reminder</option>
                                <option value="Demo">Demo</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Link Client (Optional)</label>
                            <select name="client_id" id="flwClient" class="form-select">
                                <option value="">-- None / General --</option>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?= $c['id'] ?>">
                                        <?= e(ucwords($c['company_name'] ?: $c['client_name'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Link Enquiry (Optional)</label>
                            <select name="enquiry_id" id="flwEnquiry" class="form-select">
                                <option value="">-- None --</option>
                                <?php foreach ($enquiries as $eq): ?>
                                    <option value="<?= $eq['id'] ?>"><?= e($eq['enquiry_code'] . ' - ' . $eq['project_title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Person Name</label>
                            <input type="text" name="contact_name" id="flwContactName" class="form-control" placeholder="If not linked to a client">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Phone</label>
                            <input type="text" name="contact_phone" id="flwContactPhone" class="form-control" placeholder="+91 ...">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Reminder Date *</label>
                            <input type="date" name="reminder_date" id="flwDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Reminder Time</label>
                            <input type="time" name="reminder_time" id="flwTime" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Priority</label>
                            <select name="priority" id="flwPriority" class="form-select">
                                <option value="Low">Low</option>
                                <option value="Medium" selected>Medium</option>
                                <option value="High">High</option>
                                <option value="Urgent">Urgent</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="flwStatus" class="form-select">
                                <option value="Pending">Pending</option>
                                <option value="Completed">Completed</option>
                                <option value="Snoozed">Snoozed</option>
                                <option value="Cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Assign To</label>
                            <select name="assigned_to" id="flwAssigned" class="form-select">
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= (int)$u['id'] === (int)getCurrentUserId() ? 'selected' : '' ?>>
                                        <?= e($u['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Notes</label>
                            <textarea name="notes" id="flwNotes" class="form-control" rows="2" placeholder="Discussion points or reminder details..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top py-3 px-4 bg-light">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary-navy px-4">Save Follow-up</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let flwModal = null;
document.addEventListener('DOMContentLoaded', function() {
    const el = document.getElementById('followupModal');
    if (el && typeof bootstrap !== 'undefined') {
        flwModal = new bootstrap.Modal(el);
    }
});

function openFollowupModal(data = null) {
    if (data) {
        document.getElementById('flwModalTitle').textContent = 'Edit Follow-up: ' + data.followup_code;
        document.getElementById('flwIdInput').value = data.id;
        document.getElementById('flwTitle').value = data.title || '';
        document.getElementById('flwType').value = data.followup_type || 'Call';
        document.getElementById('flwClient').value = data.client_id || '';
        document.getElementById('flwEnquiry').value = data.enquiry_id || '';
        document.getElementById('flwContactName').value = data.contact_name || '';
        document.getElementById('flwContactPhone').value = data.contact_phone || '';
        document.getElementById('flwDate').value = data.reminder_date || '';
        document.getElementById('flwTime').value = data.reminder_time || '';
        document.getElementById('flwPriority').value = data.priority || 'Medium';
        document.getElementById('flwStatus').value = data.status || 'Pending';
        document.getElementById('flwAssigned').value = data.assigned_to || '<?= (int)getCurrentUserId() ?>';
        document.getElementById('flwNotes').value = data.notes || '';
    } else {
        document.getElementById('flwModalTitle').textContent = 'Add Follow-up / Reminder';
        document.getElementById('followupForm').reset();
        document.getElementById('flwIdInput').value = '0';
        document.getElementById('flwDate').value = '<?= date('Y-m-d') ?>';
        document.getElementById('flwPriority').value = 'Medium';
        document.getElementById('flwAssigned').value = '<?= (int)getCurrentUserId() ?>';
    }
    if (flwModal) flwModal.show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
