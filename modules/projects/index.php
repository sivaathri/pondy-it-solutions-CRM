<?php
/**
 * PONDY IT SOLUTIONS - Projects Module
 * List, Filter by status, search, and metrics
 */

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();

$pageTitle = 'Projects';
$pageSubtitle = 'Monitor active software development lifecycles, milestones and team allocations';
$activeMenu = 'projects';

$db = getDBConnection();
if (!$db) {
    header("Location: " . getBaseUrl() . "database/install.php");
    exit;
}

$statusFilter = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');
$clientFilter = (int)($_GET['client_id'] ?? 0);

// Set active submenu pill
$activeSub = '';
if ($statusFilter === 'In Progress') $activeSub = 'active';
elseif ($statusFilter === 'Planning') $activeSub = 'planning';
elseif ($statusFilter === 'On Hold') $activeSub = 'onhold';
elseif ($statusFilter === 'Completed') $activeSub = 'completed';

$where = ["1=1"];
$params = [];

if (!empty($statusFilter)) {
    $where[] = "p.status = ?";
    $params[] = $statusFilter;
}

if ($clientFilter > 0) {
    $where[] = "p.client_id = ?";
    $params[] = $clientFilter;
}

if (!empty($search)) {
    $where[] = "(p.project_code LIKE ? OR p.project_name LIKE ? OR c.company_name LIKE ? OR c.client_name LIKE ?)";
    $like = "%{$search}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

$whereClause = implode(" AND ", $where);

// Summary counts
$totalProjects = 0;
$inProgressCount = 0;
$testingCount = 0;
$activeCount = 0;
$planningCount = 0;
$completedCount = 0;
$totalBudget = 0;

try {
    $totalProjects = (int)$db->query("SELECT COUNT(*) FROM projects WHERE status != 'Cancelled'")->fetchColumn();
    $inProgressCount = (int)$db->query("SELECT COUNT(*) FROM projects WHERE status = 'In Progress'")->fetchColumn();
    $testingCount = (int)$db->query("SELECT COUNT(*) FROM projects WHERE status = 'Testing'")->fetchColumn();
    $activeCount = $inProgressCount + $testingCount;
    $planningCount = (int)$db->query("SELECT COUNT(*) FROM projects WHERE status = 'Planning'")->fetchColumn();
    $completedCount = (int)$db->query("SELECT COUNT(*) FROM projects WHERE status = 'Completed'")->fetchColumn();
    $totalBudget = (float)$db->query("SELECT COALESCE(SUM(budget), 0) FROM projects WHERE status != 'Cancelled'")->fetchColumn();
} catch (Exception $e) {}

// Query Projects with members
$sql = "SELECT p.*, c.company_name, c.client_name, pm.full_name as manager_name,
        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id) as total_tasks,
        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status = 'Completed') as completed_tasks
        FROM projects p 
        LEFT JOIN clients c ON p.client_id = c.id 
        LEFT JOIN users pm ON p.project_manager_id = pm.id 
        WHERE {$whereClause}
        ORDER BY p.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$projectsAll = $stmt->fetchAll();
$projectsPage = paginateList($projectsAll, 'page', 20);
$projects = $projectsPage['items'];

include __DIR__ . '/../../includes/header.php';
?>

<main class="app-main">
    <div class="container-fluid px-0">
        <!-- Status Metric Cards (All, Planning, In Progress, Testing, Completed) -->
        <div class="row row-cols-2 row-cols-sm-3 row-cols-lg-5 g-3 mb-4">
            <!-- 1. All Projects -->
            <div class="col">
                <a href="index.php" class="text-decoration-none">
                    <div class="metric-card <?= empty($statusFilter) ? 'border-primary' : '' ?> h-100">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="metric-icon-box icon-blue">
                                <i data-lucide="folder-kanban" style="width: 20px; height: 20px;"></i>
                            </div>
                            <span class="badge bg-light text-secondary border rounded-pill" style="font-size: 0.68rem;"><?= formatCurrency($totalBudget) ?></span>
                        </div>
                        <div class="metric-label">All Projects</div>
                        <div class="metric-value"><?= $totalProjects ?></div>
                    </div>
                </a>
            </div>

            <!-- 2. Planning -->
            <div class="col">
                <a href="index.php?status=Planning" class="text-decoration-none">
                    <div class="metric-card <?= $statusFilter === 'Planning' ? 'border-primary' : '' ?> h-100">
                        <div class="metric-icon-box icon-purple mb-2">
                            <i data-lucide="layers" style="width: 20px; height: 20px;"></i>
                        </div>
                        <div class="metric-label">Planning</div>
                        <div class="metric-value" style="color: #7E22CE !important;"><?= $planningCount ?></div>
                    </div>
                </a>
            </div>

            <!-- 3. In Progress -->
            <div class="col">
                <a href="index.php?status=In+Progress" class="text-decoration-none">
                    <div class="metric-card <?= $statusFilter === 'In Progress' ? 'border-primary' : '' ?> h-100">
                        <div class="metric-icon-box icon-blue mb-2">
                            <i data-lucide="play" style="width: 20px; height: 20px;"></i>
                        </div>
                        <div class="metric-label">In Progress</div>
                        <div class="metric-value text-primary" style="color: #1D4ED8 !important;"><?= $inProgressCount ?></div>
                    </div>
                </a>
            </div>

            <!-- 4. Testing -->
            <div class="col">
                <a href="index.php?status=Testing" class="text-decoration-none">
                    <div class="metric-card <?= $statusFilter === 'Testing' ? 'border-primary' : '' ?> h-100">
                        <div class="metric-icon-box icon-yellow mb-2">
                            <i data-lucide="flask-conical" style="width: 20px; height: 20px;"></i>
                        </div>
                        <div class="metric-label">Testing</div>
                        <div class="metric-value" style="color: #92400E !important;"><?= $testingCount ?></div>
                    </div>
                </a>
            </div>

            <!-- 5. Completed -->
            <div class="col">
                <a href="index.php?status=Completed" class="text-decoration-none">
                    <div class="metric-card <?= $statusFilter === 'Completed' ? 'border-primary' : '' ?> h-100">
                        <div class="metric-icon-box icon-green mb-2">
                            <i data-lucide="check-circle" style="width: 20px; height: 20px;"></i>
                        </div>
                        <div class="metric-label">Completed</div>
                        <div class="metric-value text-success" style="color: #15803D !important;"><?= $completedCount ?></div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Filter Toolbar -->
        <div class="content-card mb-4">
            <div class="content-card-body p-3">
                <div class="row g-2 align-items-center">
                    <div class="col-lg-4 col-md-12">
                        <form method="GET" action="index.php" class="d-flex gap-2">
                            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by project name, code, client..." value="<?= e($search) ?>" style="border-radius: 12px;">
                            <?php if (!empty($statusFilter)): ?>
                                <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                            <?php endif; ?>
                            <button type="submit" class="btn btn-sm btn-primary-navy px-3" style="border-radius: 12px;"><i data-lucide="search" style="width: 14px; height: 14px;"></i></button>
                            <?php if (!empty($search) || !empty($statusFilter)): ?>
                                <a href="index.php" class="btn btn-sm btn-light border" style="border-radius: 12px;" title="Reset Filters"><i data-lucide="x" style="width: 14px; height: 14px;"></i></a>
                            <?php endif; ?>
                        </form>
                    </div>
                    <div class="col-lg-6 col-md-8">
                        <div class="status-filter-group">
                            <a href="index.php" class="status-filter-btn <?= empty($statusFilter) ? 'active' : '' ?>">
                                All <span class="count-pill"><?= $totalProjects ?></span>
                            </a>
                            <a href="index.php?status=In+Progress" class="status-filter-btn filter-in-progress <?= $statusFilter === 'In Progress' ? 'active' : '' ?>">
                                <span class="status-dot"></span> In Progress <span class="count-pill"><?= $inProgressCount ?></span>
                            </a>
                            <a href="index.php?status=Testing" class="status-filter-btn filter-testing <?= $statusFilter === 'Testing' ? 'active' : '' ?>">
                                <span class="status-dot"></span> Testing <span class="count-pill"><?= $testingCount ?></span>
                            </a>
                            <a href="index.php?status=Planning" class="status-filter-btn filter-planning <?= $statusFilter === 'Planning' ? 'active' : '' ?>">
                                <span class="status-dot"></span> Planning <span class="count-pill"><?= $planningCount ?></span>
                            </a>
                            <a href="index.php?status=Completed" class="status-filter-btn filter-completed <?= $statusFilter === 'Completed' ? 'active' : '' ?>">
                                <span class="status-dot"></span> Completed <span class="count-pill"><?= $completedCount ?></span>
                            </a>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 text-md-end">
                        <a href="add.php" class="btn btn-sm btn-primary-navy px-3" style="border-radius: 14px; background: #2563EB;">
                            <i data-lucide="plus" style="width: 15px; height: 15px;"></i> New Project
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Projects Table -->
        <div class="content-card">
            <div class="content-card-header">
                <h2 class="content-card-title">Projects List (<?= $projectsPage['total_items'] ?>)</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-custom">
                    <thead>
                        <tr>
                            <th style="width: 60px;">Sl. No.</th>
                            <th>#</th>
                            <th>Project Name</th>
                            <th>Client</th>
                            <th>Category</th>
                            <th>Budget</th>
                            <th>Progress</th>
                            <th>Timeline</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($projects)): ?>
                            <tr>
                                <td colspan="10" class="text-center py-5 text-muted">
                                    <i data-lucide="folder" style="width: 32px; height: 32px; opacity: 0.4;"></i>
                                    <div class="mt-2">No projects matching your filter.</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $slNo = $projectsPage['start_sl']; foreach ($projects as $proj): 
                                $prog = (int)$proj['progress'];
                            ?>
                                <tr>
                                    <td class="fw-semibold text-muted small"><?= $slNo++ ?></td>
                                    <td class="fw-semibold text-secondary small"><?= e($proj['project_code']) ?></td>
                                    <td>
                                        <div class="fw-bold">
                                            <a href="view.php?id=<?= $proj['id'] ?>" class="text-decoration-none text-dark hover-primary">
                                                <?= e($proj['project_name']) ?>
                                            </a>
                                        </div>
                                        <div class="small text-muted">
                                            Manager: <?= e($proj['manager_name'] ?: 'Not Assigned') ?> &bull; <?= (int)$proj['completed_tasks'] ?>/<?= (int)$proj['total_tasks'] ?> Tasks
                                        </div>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold text-dark"><?= e($proj['company_name'] ?: $proj['client_name']) ?></div>
                                    </td>
                                    <td class="small text-secondary"><?= e($proj['category']) ?></td>
                                    <td class="fw-semibold small text-dark"><?= formatCurrency($proj['budget']) ?></td>
                                    <td style="min-width: 120px;">
                                        <div class="progress-wrap">
                                            <div class="progress-custom">
                                                <div class="h-100 <?= $prog == 100 ? 'progress-bar-success' : 'progress-bar-navy' ?>" style="width: <?= $prog ?>%;"></div>
                                            </div>
                                            <span class="progress-pct-text"><?= $prog ?>%</span>
                                        </div>
                                    </td>
                                    <td class="small text-secondary">
                                        <?= formatDate($proj['start_date']) ?> &rarr; <?= formatDate($proj['expected_end_date']) ?>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= (int)$proj['estimated_days'] ?> Days Est.</div>
                                    </td>
                                    <td><?= renderStatusBadge($proj['status']) ?></td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <a href="view.php?id=<?= $proj['id'] ?>" class="btn btn-light border" title="Project 360 Workspace">
                                                <i data-lucide="eye" style="width: 14px; height: 14px;"></i>
                                            </a>
                                            <a href="edit.php?id=<?= $proj['id'] ?>" class="btn btn-light border" title="Edit Project">
                                                <i data-lucide="edit-3" style="width: 14px; height: 14px;"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= renderPagination($projectsPage) ?>
        </div>
    </div>
</main>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

