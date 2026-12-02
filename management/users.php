
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "management") {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$accessStmt = $pdo->prepare("
    SELECT u.full_name
    FROM `USER` u
    INNER JOIN MANAGEMENT m ON u.user_id = m.user_id
    WHERE u.user_id = ?
");

$accessStmt->execute([$userId]);
$manager = $accessStmt->fetch(PDO::FETCH_ASSOC);

if (!$manager) {
    session_unset();
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

$search = trim($_GET["search"] ?? "");
$roleFilter = trim($_GET["role"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");

$allowedRoles = ["Freelancer", "Client", "Management", "Super Admin"];
$allowedStatuses = ["active", "inactive"];

if (!in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = "";
}

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(
        u.full_name LIKE ?
        OR u.email LIKE ?
        OR CAST(u.user_id AS CHAR) LIKE ?
    )";

    $term = "%" . $search . "%";
    array_push($params, $term, $term, $term);
}

$roleExpression = "
    CASE
        WHEN a.user_id IS NOT NULL THEN 'Super Admin'
        WHEN m.user_id IS NOT NULL THEN 'Management'
        WHEN f.user_id IS NOT NULL THEN 'Freelancer'
        WHEN c.user_id IS NOT NULL THEN 'Client'
        ELSE 'User'
    END
";

if ($roleFilter !== "") {
    $where[] = "$roleExpression = ?";
    $params[] = $roleFilter;
}

if ($statusFilter !== "") {
    $where[] = "u.account_status = ?";
    $params[] = $statusFilter;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

$sql = "
    SELECT
        u.user_id,
        u.full_name,
        u.email,
        u.account_status,
        u.created_at,
        $roleExpression AS user_role
    FROM `USER` u
    LEFT JOIN ADMINISTRATION a ON u.user_id = a.user_id
    LEFT JOIN MANAGEMENT m ON u.user_id = m.user_id
    LEFT JOIN FREELANCER f ON u.user_id = f.user_id
    LEFT JOIN CLIENT c ON u.user_id = c.user_id
    $whereSql
    ORDER BY u.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalUsers = (int) $pdo->query("
    SELECT COUNT(*) FROM `USER`
")->fetchColumn();

$activeUsers = (int) $pdo->query("
    SELECT COUNT(*) FROM `USER`
    WHERE account_status = 'active'
")->fetchColumn();

$inactiveUsers = (int) $pdo->query("
    SELECT COUNT(*) FROM `USER`
    WHERE account_status = 'inactive'
")->fetchColumn();

$managerName = $manager["full_name"];
$managerInitial = strtoupper(substr($managerName, 0, 1));

function roleClass($role)
{
    return match ($role) {
        "Super Admin" => "admin",
        "Management" => "management",
        "Freelancer" => "freelancer",
        "Client" => "client",
        default => "default"
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Directory | FreelancerAI Management</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #F5F8FA;
            color: #263445;
            font-family: Arial, sans-serif;
        }

        .management-layout {
            display: flex;
            min-height: 100vh;
        }

        .management-sidebar {
            width: 250px;
            background: #03045E;
            color: #FFFFFF;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }

        .management-brand {
            padding: 28px 24px;
            border-bottom: 1px solid rgba(255,255,255,0.12);
        }

        .management-brand a {
            color: #FFFFFF;
            text-decoration: none;
            font-size: 25px;
            font-weight: 800;
        }

        .management-brand a span {
            color: #48CAE4;
        }

        .management-brand small {
            display: block;
            color: #90E0EF;
            font-size: 10px;
            letter-spacing: 2px;
            margin-top: 7px;
        }

        .sidebar-section {
            padding: 23px 15px 5px;
        }

        .sidebar-label {
            display: block;
            color: #90A4C4;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.3px;
            padding: 0 12px;
            margin-bottom: 12px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            margin-bottom: 5px;
            border-radius: 7px;
            color: #DCE8F7;
            text-decoration: none;
            font-size: 13px;
            transition: 0.2s;
        }

        .sidebar-link:hover,
        .sidebar-link.active {
            background: #023E8A;
            color: #FFFFFF;
        }

        .sidebar-link span {
            width: 19px;
            text-align: center;
            font-size: 17px;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding: 18px;
            border-top: 1px solid rgba(255,255,255,0.12);
        }

        .manager-profile {
            display: flex;
            align-items: center;
            gap: 11px;
            margin-bottom: 17px;
        }

        .profile-avatar {
            width: 38px;
            height: 38px;
            background: #0077B6;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: 700;
        }

        .manager-profile strong {
            display: block;
            font-size: 12px;
        }

        .manager-profile small {
            display: block;
            color: #90E0EF;
            font-size: 10px;
            margin-top: 4px;
        }

        .logout-link {
            display: block;
            color: #FCA5A5;
            text-decoration: none;
            font-size: 12px;
            padding: 8px 2px;
        }

        .management-main {
            flex: 1;
            min-width: 0;
        }

        .management-topbar {
            background: #FFFFFF;
            padding: 20px 32px;
            border-bottom: 1px solid #E2E8F0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .breadcrumb {
            color: #718096;
            font-size: 11px;
        }

        .management-topbar h1 {
            color: #03045E;
            font-size: 23px;
            margin: 7px 0 0;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .manager-status {
            color: #0077B6;
            background: #EAF8FC;
            padding: 9px 13px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .topbar-avatar {
            width: 37px;
            height: 37px;
            border-radius: 50%;
            background: #CAF0F8;
            color: #023E8A;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }

        .content {
            padding: 30px 32px;
            max-width: 1500px;
            margin: auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading span {
            color: #0077B6;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .page-heading h2 {
            color: #03045E;
            font-size: 27px;
            margin: 10px 0 7px;
        }

        .page-heading p {
            color: #718096;
            font-size: 13px;
            margin: 0;
            line-height: 1.6;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 21px;
        }

        .stat-card span {
            color: #718096;
            font-size: 12px;
        }

        .stat-card h3 {
            color: #03045E;
            font-size: 27px;
            margin: 11px 0 0;
        }

        .user-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 24px;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .panel-heading h3 {
            color: #03045E;
            font-size: 18px;
            margin: 0 0 6px;
        }

        .panel-heading p {
            color: #718096;
            font-size: 12px;
            margin: 0;
        }

        .result-count {
            color: #0077B6;
            background: #EAF8FC;
            border-radius: 20px;
            padding: 7px 12px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .filter-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px 13px;
            border: 1px solid #CBD5E0;
            border-radius: 7px;
            background: #FFFFFF;
            color: #263445;
            font-size: 12px;
        }

        .filter-form input {
            flex: 1;
            min-width: 190px;
        }

        .filter-form select {
            min-width: 145px;
        }

        .filter-button {
            background: #0077B6;
            color: #FFFFFF;
            border: none;
            padding: 11px 20px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .filter-button:hover {
            background: #023E8A;
        }

        .reset-button {
            display: inline-flex;
            align-items: center;
            padding: 11px 15px;
            background: #F1F5F9;
            color: #475569;
            border-radius: 7px;
            text-decoration: none;
            font-size: 12px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .users-table {
            width: 100%;
            min-width: 780px;
            border-collapse: collapse;
        }

        .users-table th {
            text-align: left;
            padding: 14px 12px;
            background: #F5F8FA;
            color: #718096;
            font-size: 11px;
            white-space: nowrap;
        }

        .users-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #EDF1F5;
            color: #263445;
            font-size: 12px;
        }

        .users-table tr:last-child td {
            border-bottom: none;
        }

        .user-name {
            color: #023E8A;
            font-weight: 700;
        }

        .role-label {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .role-label.freelancer {
            background: #DBEAFE;
            color: #1D4ED8;
        }

        .role-label.client {
            background: #DCFCE7;
            color: #166534;
        }

        .role-label.management {
            background: #FEF3C7;
            color: #92400E;
        }

        .role-label.admin {
            background: #EDE9FE;
            color: #6D28D9;
        }

        .role-label.default {
            background: #F1F5F9;
            color: #475569;
        }

        .account-status {
            font-weight: 700;
            text-transform: capitalize;
        }

        .account-status.active {
            color: #15803D;
        }

        .account-status.inactive {
            color: #B42318;
        }

        .empty-state {
            text-align: center;
            padding: 45px 20px;
            color: #718096;
            font-size: 13px;
        }

        .management-footer {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 20px 32px;
            border-top: 1px solid #E2E8F0;
            color: #718096;
            font-size: 11px;
        }

        @media (max-width: 1000px) {
            .management-sidebar {
                width: 215px;
            }
        }

        @media (max-width: 700px) {
            .management-layout {
                flex-direction: column;
            }

            .management-sidebar {
                width: 100%;
            }

            .sidebar-bottom {
                margin-top: 0;
            }

            .management-topbar {
                padding: 18px;
            }

            .content {
                padding: 20px 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card h3 {
                font-size: 23px;
            }

            .user-panel {
                padding: 16px;
            }

            .filter-form {
                flex-direction: column;
            }

            .filter-form input,
            .filter-form select {
                width: 100%;
                box-sizing: border-box;
            }

            .manager-status {
                display: none;
            }

            .management-footer {
                padding: 18px;
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body>

<div class="management-layout">

    <aside class="management-sidebar">

        <div class="management-brand">
            <a href="dashboard.php">Freelancer<span>AI</span></a>
            <small>MANAGEMENT PORTAL</small>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">MAIN MENU</span>

            <a href="dashboard.php" class="sidebar-link">
                <span>▦</span> Dashboard
            </a>

            <a href="users.php" class="sidebar-link active">
                <span>♙</span> User Directory
            </a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">USER CATEGORIES</span>

            <a href="freelancers.php" class="sidebar-link">
                <span>♧</span> Freelancers
            </a>

            <a href="clients.php" class="sidebar-link">
                <span>♧</span> Clients
            </a>
        </div>

        <div class="sidebar-bottom">

            <div class="manager-profile">
                <div class="profile-avatar"><?= e(strtoupper(substr($managerName = $manager["full_name"] ?? "M", 0, 1))) ?></div>

                <div>
                    <strong><?= e($managerName) ?></strong>
                    <small>Management Staff</small>
                </div>
            </div>

            <a href="profile.php" class="logout-link">⚙ My Profile</a>
            <a href="../auth/logout.php" class="logout-link">↪ Sign Out</a>

        </div>

    </aside>

    <main class="management-main">

        <header class="management-topbar">

            <div>
                <span class="breadcrumb">Management / User Directory</span>
                <h1>User Directory</h1>
            </div>

            <div class="topbar-right">
                <span class="manager-status">Management Staff</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($managerName, 0, 1))) ?></div>
            </div>

        </header>

        <div class="content">

            <section class="page-heading">
                <span>PLATFORM USERS</span>
                <h2>Manage User Information</h2>
                <p>Search and review registered platform accounts and their account information.</p>
            </section>

            <section class="stats-grid">

                <div class="stat-card">
                    <span>Total Registered Users</span>
                    <h3><?= number_format($totalUsers) ?></h3>
                </div>

                <div class="stat-card">
                    <span>Active Accounts</span>
                    <h3><?= number_format($activeUsers) ?></h3>
                </div>

                <div class="stat-card">
                    <span>Inactive Accounts</span>
                    <h3><?= number_format($inactiveUsers) ?></h3>
                </div>

            </section>

            <section class="user-panel">

                <div class="panel-heading">
                    <div>
                        <h3>Registered Users</h3>
                        <p>Browse and filter platform user accounts.</p>
                    </div>

                    <span class="result-count">
                        <?= count($users) ?> Results
                    </span>
                </div>

                <form method="GET" action="users.php" class="filter-form">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search by name, email or user ID..."
                        value="<?= e($search) ?>"
                    >

                    <select name="role">
                        <option value="">All Account Types</option>
                        <option value="Freelancer" <?= $roleFilter === "Freelancer" ? "selected" : "" ?>>Freelancer</option>
                        <option value="Client" <?= $roleFilter === "Client" ? "selected" : "" ?>>Client</option>
                        <option value="Management" <?= $roleFilter === "Management" ? "selected" : "" ?>>Management</option>
                        <option value="Super Admin" <?= $roleFilter === "Super Admin" ? "selected" : "" ?>>Super Admin</option>
                    </select>

                    <select name="status">
                        <option value="">All Statuses</option>
                        <option value="active" <?= $statusFilter === "active" ? "selected" : "" ?>>Active</option>
                        <option value="inactive" <?= $statusFilter === "inactive" ? "selected" : "" ?>>Inactive</option>
                    </select>

                    <button type="submit" class="filter-button">Search</button>

                    <a href="users.php" class="reset-button">Reset</a>

                </form>

                <?php if (!empty($users)): ?>

                    <div class="table-wrapper">

                        <table class="users-table">

                            <thead>
                                <tr>
                                    <th>User ID</th>
                                    <th>Full Name</th>
                                    <th>Email Address</th>
                                    <th>Account Type</th>
                                    <th>Account Status</th>
                                    <th>Registration Date</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($users as $user): ?>

                                    <tr>

                                        <td>#<?= (int) $user["user_id"] ?></td>

                                        <td>
                                            <span class="user-name">
                                                <?= e($user["full_name"]) ?>
                                            </span>
                                        </td>

                                        <td><?= e($user["email"]) ?></td>

                                        <td>
                                            <span class="role-label <?= e(roleClass($user["user_role"])) ?>">
                                                <?= e($user["user_role"]) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="account-status <?= e(strtolower($user["account_status"])) ?>">
                                                <?= e($user["account_status"]) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= $user["created_at"] ? e(date("d M Y", strtotime($user["created_at"]))) : "—" ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="empty-state">
                        <h3>No Users Found</h3>
                        <p>Try changing your search keywords or filters.</p>
                    </div>

                <?php endif; ?>

            </section>

        </div>

        <footer class="management-footer">
            <span>FreelancerAI Management Portal</span>
            <span>Management Workspace</span>
        </footer>

    </main>

</div>

</body>
</html>
