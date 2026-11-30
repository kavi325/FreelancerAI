
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminName = $_SESSION["full_name"] ?? "Administrator";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];
$message = "";
$messageType = "success";

function e($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrfToken, $postedToken)) {
        $message = "Invalid security token. Please refresh the page.";
        $messageType = "error";
    } else {
        $targetId = filter_input(INPUT_POST, "user_id", FILTER_VALIDATE_INT);
        $newStatus = $_POST["new_status"] ?? "";

        if (!$targetId || !in_array($newStatus, ["active", "inactive"], true)) {
            $message = "Invalid account action.";
            $messageType = "error";
        } elseif ($targetId == ($_SESSION["user_id"] ?? 0)) {
            $message = "You cannot change your own account status here.";
            $messageType = "error";
        } else {
            try {
                $pdo->beginTransaction();

                $targetStmt = $pdo->prepare("
                    SELECT
                        u.user_id,
                        u.account_status,
                        a.admin_level
                    FROM `USER` u
                    LEFT JOIN ADMINISTRATION a ON a.user_id = u.user_id
                    WHERE u.user_id = ?
                    FOR UPDATE
                ");
                $targetStmt->execute([$targetId]);
                $target = $targetStmt->fetch(PDO::FETCH_ASSOC);

                if (!$target) {
                    throw new Exception("The selected account could not be found.");
                }

                if (
                    $target["admin_level"] === "super_admin" &&
                    $target["account_status"] === "active" &&
                    $newStatus === "inactive"
                ) {
                    $countStmt = $pdo->query("
                        SELECT COUNT(*)
                        FROM `USER` u
                        INNER JOIN ADMINISTRATION a ON a.user_id = u.user_id
                        WHERE a.admin_level = 'super_admin'
                        AND u.account_status = 'active'
                    ");

                    if ((int) $countStmt->fetchColumn() <= 1) {
                        throw new Exception("The last active Super Admin cannot be deactivated.");
                    }
                }

                $updateStmt = $pdo->prepare("
                    UPDATE `USER`
                    SET account_status = ?
                    WHERE user_id = ?
                ");
                $updateStmt->execute([$newStatus, $targetId]);

                $pdo->commit();

                $message = "Account status updated successfully.";
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e instanceof PDOException
                    ? "The database could not update this account."
                    : $e->getMessage();

                $messageType = "error";
            }
        }
    }
}

$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "";
$roleFilter = $_GET["role"] ?? "";

$allowedStatuses = ["active", "inactive"];
$allowedRoles = ["client", "freelancer", "management", "admin", "both"];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

if (!in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = "";
}

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(u.full_name LIKE :search OR u.email LIKE :search OR CAST(u.user_id AS CHAR) LIKE :search)";
    $params[":search"] = "%" . $search . "%";
}

if ($statusFilter !== "") {
    $where[] = "u.account_status = :status";
    $params[":status"] = $statusFilter;
}

if ($roleFilter === "client") {
    $where[] = "EXISTS (SELECT 1 FROM CLIENT c WHERE c.user_id = u.user_id)";
} elseif ($roleFilter === "freelancer") {
    $where[] = "EXISTS (SELECT 1 FROM FREELANCER f WHERE f.user_id = u.user_id)";
} elseif ($roleFilter === "management") {
    $where[] = "EXISTS (SELECT 1 FROM MANAGEMENT m WHERE m.user_id = u.user_id)";
} elseif ($roleFilter === "admin") {
    $where[] = "EXISTS (SELECT 1 FROM ADMINISTRATION a WHERE a.user_id = u.user_id AND a.admin_level = 'super_admin')";
} elseif ($roleFilter === "both") {
    $where[] = "EXISTS (SELECT 1 FROM CLIENT c WHERE c.user_id = u.user_id)
                AND EXISTS (SELECT 1 FROM FREELANCER f WHERE f.user_id = u.user_id)";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$perPage = 10;
$page = max(1, (int) ($_GET["page"] ?? 1));

try {
    $totalUsers = (int) $pdo->query("SELECT COUNT(*) FROM `USER`")->fetchColumn();
    $activeUsers = (int) $pdo->query("SELECT COUNT(*) FROM `USER` WHERE account_status = 'active'")->fetchColumn();
    $inactiveUsers = (int) $pdo->query("SELECT COUNT(*) FROM `USER` WHERE account_status = 'inactive'")->fetchColumn();

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `USER` u
        $whereSql
    ");
    $countStmt->execute($params);

    $filteredUsers = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($filteredUsers / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $usersStmt = $pdo->prepare("
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.account_status,
            u.created_at,
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM ADMINISTRATION a
                    WHERE a.user_id = u.user_id
                    AND a.admin_level = 'super_admin'
                ) THEN 'Super Admin'
                WHEN EXISTS (
                    SELECT 1 FROM MANAGEMENT m
                    WHERE m.user_id = u.user_id
                ) THEN 'Management'
                WHEN EXISTS (
                    SELECT 1 FROM CLIENT c
                    WHERE c.user_id = u.user_id
                ) AND EXISTS (
                    SELECT 1 FROM FREELANCER f
                    WHERE f.user_id = u.user_id
                ) THEN 'Client & Freelancer'
                WHEN EXISTS (
                    SELECT 1 FROM FREELANCER f
                    WHERE f.user_id = u.user_id
                ) THEN 'Freelancer'
                WHEN EXISTS (
                    SELECT 1 FROM CLIENT c
                    WHERE c.user_id = u.user_id
                ) THEN 'Client'
                ELSE 'Unassigned'
            END AS user_role
        FROM `USER` u
        $whereSql
        ORDER BY u.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");

    $usersStmt->execute($params);
    $users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $databaseError = "Unable to load user records. Please check the database connection and table structure.";
    $users = [];
    $totalUsers = 0;
    $activeUsers = 0;
    $inactiveUsers = 0;
    $filteredUsers = 0;
    $totalPages = 1;
}

function pageUrl($pageNumber) {
    $query = $_GET;
    $query["page"] = $pageNumber;
    return "users.php?" . http_build_query($query);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<div class="admin-layout">

    <aside class="admin-sidebar">
        <div class="admin-brand">
            <a href="dashboard.php">Freelancer<span>AI</span></a>
            <small>ADMINISTRATION</small>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">MAIN MENU</span>
            <a href="dashboard.php" class="sidebar-link"><span>▦</span> Dashboard</a>
            <a href="users.php" class="sidebar-link active"><span>♙</span> All Users</a>
            <a href="freelancers.php" class="sidebar-link"><span>♧</span> Freelancers</a>
            <a href="clients.php" class="sidebar-link"><span>♧</span> Clients</a>
            <a href="projects.php" class="sidebar-link"><span>▣</span> Projects</a>
            <a href="proposals.php" class="sidebar-link"><span>▤</span> Proposals</a>
            <a href="assignments.php" class="sidebar-link"><span>▧</span> Assignments</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>
            <a href="management.php" class="sidebar-link"><span>♙</span> Management</a>
            <a href="administrators.php" class="sidebar-link"><span>♜</span> Super Admins</a>
            <a href="services.php" class="sidebar-link"><span>✧</span> AI Services</a>
            <a href="skills.php" class="sidebar-link"><span>◇</span> AI Skills</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">FINANCIAL CONTROL</span>
            <a href="payments.php" class="sidebar-link"><span>▤</span> Payments</a>
            <a href="reviews.php" class="sidebar-link"><span>☆</span> Reviews</a>
            <a href="system_settings.php" class="sidebar-link"><span>⚙</span> System Settings</a>
        </div>

        <div class="sidebar-bottom">
            <div class="admin-profile">
                <div class="profile-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
                <div>
                    <strong><?= e($adminName) ?></strong>
                    <small>Super Administrator</small>
                </div>
            </div>
            <a href="../auth/logout.php" class="logout-link">↪ Sign Out</a>
        </div>
    </aside>

    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <span class="breadcrumb">Administration / User Management</span>
                <h1>All Users</h1>
            </div>
            <div class="topbar-right">
                <span class="admin-status"><span></span> System Administrator</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            </div>
        </header>

        <section class="users-welcome">
            <div>
                <span class="welcome-tag">PLATFORM ACCOUNT CONTROL</span>
                <h2>User Management</h2>
                <p>View and manage all registered FreelancerAI accounts.</p>
            </div>
            <div class="users-welcome-icon">♙</div>
        </section>

        <?php if (!empty($message)): ?>
            <div class="users-alert <?= $messageType === "error" ? "users-alert-error" : "users-alert-success" ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($databaseError)): ?>
            <div class="database-warning"><?= e($databaseError) ?></div>
        <?php endif; ?>

        <section class="users-stats">
            <div class="users-stat-card">
                <span>Total Registered Users</span>
                <strong><?= number_format($totalUsers) ?></strong>
                <small>All platform accounts</small>
            </div>
            <div class="users-stat-card">
                <span>Active Accounts</span>
                <strong class="users-stat-green"><?= number_format($activeUsers) ?></strong>
                <small>Currently active</small>
            </div>
            <div class="users-stat-card">
                <span>Inactive Accounts</span>
                <strong class="users-stat-red"><?= number_format($inactiveUsers) ?></strong>
                <small>Not currently active</small>
            </div>
        </section>

        <section class="dashboard-section">

            <div class="section-heading">
                <div>
                    <h2>Registered Accounts</h2>
                    <p>Search, filter and manage platform users</p>
                </div>
                <span class="users-result-count"><?= number_format($filteredUsers) ?> results</span>
            </div>

            <form method="GET" action="users.php" class="users-filter-form">
                <div class="users-search">
                    <label for="search">Search users</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        placeholder="Search by name, email or user ID"
                        value="<?= e($search) ?>"
                    >
                </div>

                <div class="users-filter">
                    <label for="role">Account role</label>
                    <select name="role" id="role">
                        <option value="">All roles</option>
                        <option value="client" <?= $roleFilter === "client" ? "selected" : "" ?>>Client</option>
                        <option value="freelancer" <?= $roleFilter === "freelancer" ? "selected" : "" ?>>Freelancer</option>
                        <option value="both" <?= $roleFilter === "both" ? "selected" : "" ?>>Client & Freelancer</option>
                        <option value="management" <?= $roleFilter === "management" ? "selected" : "" ?>>Management</option>
                        <option value="admin" <?= $roleFilter === "admin" ? "selected" : "" ?>>Super Admin</option>
                    </select>
                </div>

                <div class="users-filter">
                    <label for="status">Account status</label>
                    <select name="status" id="status">
                        <option value="">All statuses</option>
                        <option value="active" <?= $statusFilter === "active" ? "selected" : "" ?>>Active</option>
                        <option value="inactive" <?= $statusFilter === "inactive" ? "selected" : "" ?>>Inactive</option>
                    </select>
                </div>

                <div class="users-filter-actions">
                    <button type="submit" class="users-button">Apply Filters</button>
                    <a href="users.php" class="users-reset-button">Reset</a>
                </div>
            </form>

            <div class="table-container users-table-container">
                <table class="users-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email Address</th>
                            <th>Role</th>
                            <th>Registered</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="6" class="empty-state">No user accounts match your search.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($user["full_name"]) ?></strong>
                                        <small class="table-id">ID: <?= e($user["user_id"]) ?></small>
                                    </td>
                                    <td><?= e($user["email"]) ?></td>
                                    <td>
                                        <span class="users-role-badge <?= $user["user_role"] === "Super Admin" ? "role-admin" : "" ?>">
                                            <?= e($user["user_role"]) ?>
                                        </span>
                                    </td>
                                    <td><?= e(date("d M Y", strtotime($user["created_at"]))) ?></td>
                                    <td>
                                        <span class="status-badge <?= $user["account_status"] === "active" ? "status-active" : "status-inactive" ?>">
                                            <?= e(ucfirst($user["account_status"])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($user["user_id"] == ($_SESSION["user_id"] ?? 0)): ?>
                                            <span class="users-current-account">Current account</span>
                                        <?php else: ?>
                                            <form method="POST" action="users.php?<?= e(http_build_query($_GET)) ?>" onsubmit="return confirm('Are you sure you want to <?= $user["account_status"] === "active" ? "deactivate" : "activate" ?> this account?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="user_id" value="<?= e($user["user_id"]) ?>">
                                                <input type="hidden" name="new_status" value="<?= $user["account_status"] === "active" ? "inactive" : "active" ?>">
                                                <button type="submit" class="users-action-button <?= $user["account_status"] === "active" ? "deactivate-button" : "activate-button" ?>">
                                                    <?= $user["account_status"] === "active" ? "Deactivate" : "Activate" ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="users-pagination">
                <span>Page <?= $page ?> of <?= $totalPages ?></span>
                <div>
                    <?php if ($page > 1): ?>
                        <a href="<?= e(pageUrl($page - 1)) ?>">← Previous</a>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e(pageUrl($page + 1)) ?>">Next →</a>
                    <?php endif; ?>
                </div>
            </div>

        </section>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>User Management</span>
        </footer>

    </main>
</div>

</body>
</html>
