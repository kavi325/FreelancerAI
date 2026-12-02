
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
    SELECT
        u.full_name,
        u.email,
        u.account_status,
        m.department,
        m.designation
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

$_SESSION["full_name"] = $manager["full_name"];

$totalUsers = (int) $pdo->query("
    SELECT COUNT(*) FROM `USER`
")->fetchColumn();

$totalFreelancers = (int) $pdo->query("
    SELECT COUNT(*) FROM FREELANCER
")->fetchColumn();

$totalClients = (int) $pdo->query("
    SELECT COUNT(*) FROM CLIENT
")->fetchColumn();

$totalManagement = (int) $pdo->query("
    SELECT COUNT(*) FROM MANAGEMENT
")->fetchColumn();

$activeUsers = (int) $pdo->query("
    SELECT COUNT(*)
    FROM `USER`
    WHERE account_status = 'active'
")->fetchColumn();

$inactiveUsers = (int) $pdo->query("
    SELECT COUNT(*)
    FROM `USER`
    WHERE account_status = 'inactive'
")->fetchColumn();

$recentStmt = $pdo->query("
    SELECT
        u.user_id,
        u.full_name,
        u.email,
        u.account_status,
        u.created_at,
        CASE
            WHEN a.user_id IS NOT NULL THEN 'Super Admin'
            WHEN m.user_id IS NOT NULL THEN 'Management'
            WHEN f.user_id IS NOT NULL THEN 'Freelancer'
            WHEN c.user_id IS NOT NULL THEN 'Client'
            ELSE 'User'
        END AS user_role
    FROM `USER` u
    LEFT JOIN ADMINISTRATION a ON u.user_id = a.user_id
    LEFT JOIN MANAGEMENT m ON u.user_id = m.user_id
    LEFT JOIN FREELANCER f ON u.user_id = f.user_id
    LEFT JOIN CLIENT c ON u.user_id = c.user_id
    ORDER BY u.created_at DESC
    LIMIT 8
");

$recentUsers = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

$managerName = $manager["full_name"];
$managerInitial = strtoupper(substr($managerName, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Management Dashboard | FreelancerAI</title>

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

        .dashboard-content {
            padding: 30px 32px;
            max-width: 1500px;
            margin: auto;
        }

        .welcome-banner {
            background: #CAF0F8;
            border: 1px solid #ADE8F4;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .welcome-banner span {
            color: #0077B6;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1.3px;
        }

        .welcome-banner h2 {
            color: #03045E;
            font-size: 27px;
            margin: 12px 0 8px;
        }

        .welcome-banner p {
            color: #526174;
            font-size: 13px;
            margin: 0;
            line-height: 1.6;
        }

        .manager-information {
            display: flex;
            flex-wrap: wrap;
            gap: 25px;
            margin-top: 18px;
            font-size: 12px;
            color: #023E8A;
        }

        .manager-information strong {
            color: #03045E;
        }

        .section-title {
            color: #03045E;
            font-size: 19px;
            margin: 30px 0 16px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
        }

        .stat-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 22px;
        }

        .stat-card .stat-label {
            color: #718096;
            font-size: 12px;
        }

        .stat-card h3 {
            color: #03045E;
            font-size: 28px;
            margin: 12px 0 5px;
        }

        .stat-card small {
            color: #718096;
            font-size: 11px;
        }

        .recent-section {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 22px;
            margin-top: 25px;
        }

        .recent-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .recent-heading h2 {
            color: #03045E;
            font-size: 18px;
            margin: 0;
        }

        .recent-heading a {
            color: #0077B6;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .users-table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        .users-table th {
            text-align: left;
            padding: 13px 12px;
            background: #F5F8FA;
            color: #718096;
            font-size: 11px;
        }

        .users-table td {
            padding: 14px 12px;
            border-bottom: 1px solid #EDF1F5;
            color: #263445;
            font-size: 12px;
        }

        .users-table tr:last-child td {
            border-bottom: none;
        }

        .user-name {
            font-weight: 600;
            color: #023E8A;
        }

        .role-label {
            display: inline-block;
            padding: 5px 9px;
            background: #EAF8FC;
            color: #0077B6;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .account-status {
            font-weight: 600;
            text-transform: capitalize;
        }

        .account-status.active {
            color: #15803D;
        }

        .account-status.inactive {
            color: #B42318;
        }

        .empty-state {
            padding: 30px;
            text-align: center;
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

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 700px) {
            .management-layout {
                flex-direction: column;
            }

            .management-sidebar {
                width: 100%;
            }

            .sidebar-section {
                padding-top: 12px;
            }

            .sidebar-bottom {
                margin-top: 0;
            }

            .management-topbar {
                padding: 18px;
            }

            .dashboard-content {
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

            <a href="dashboard.php" class="sidebar-link active">
                <span>▦</span> Dashboard
            </a>

            <a href="users.php" class="sidebar-link">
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
                <div class="profile-avatar"><?= e($managerInitial) ?></div>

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
                <span class="breadcrumb">Management / Overview</span>
                <h1>Dashboard</h1>
            </div>

            <div class="topbar-right">
                <span class="manager-status">Management Staff</span>
                <div class="topbar-avatar"><?= e($managerInitial) ?></div>
            </div>

        </header>

        <div class="dashboard-content">

            <section class="welcome-banner">

                <span>MANAGEMENT OVERVIEW</span>

                <h2>Welcome back, <?= e($managerName) ?>!</h2>

                <p>
                    Monitor platform users and review account information
                    through your Management workspace.
                </p>

                <div class="manager-information">

                    <div>
                        Department:
                        <strong><?= e($manager["department"] ?: "Not specified") ?></strong>
                    </div>

                    <div>
                        Designation:
                        <strong><?= e($manager["designation"] ?: "Management Staff") ?></strong>
                    </div>

                </div>

            </section>

            <h2 class="section-title">Platform Overview</h2>

            <section class="stats-grid">

                <div class="stat-card">
                    <span class="stat-label">Total Platform Users</span>
                    <h3><?= number_format($totalUsers) ?></h3>
                    <small>Registered user accounts</small>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Freelancers</span>
                    <h3><?= number_format($totalFreelancers) ?></h3>
                    <small>Registered freelancer accounts</small>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Clients</span>
                    <h3><?= number_format($totalClients) ?></h3>
                    <small>Registered client accounts</small>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Active Accounts</span>
                    <h3><?= number_format($activeUsers) ?></h3>
                    <small>Currently active user accounts</small>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Inactive Accounts</span>
                    <h3><?= number_format($inactiveUsers) ?></h3>
                    <small>Currently inactive user accounts</small>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Management Staff</span>
                    <h3><?= number_format($totalManagement) ?></h3>
                    <small>Registered management accounts</small>
                </div>

            </section>

            <section class="recent-section">

                <div class="recent-heading">
                    <h2>Recently Registered Users</h2>
                    <a href="users.php">View User Directory →</a>
                </div>

                <?php if (!empty($recentUsers)): ?>

                    <div class="table-wrapper">

                        <table class="users-table">

                            <thead>
                                <tr>
                                    <th>User ID</th>
                                    <th>Full Name</th>
                                    <th>Email Address</th>
                                    <th>Account Type</th>
                                    <th>Status</th>
                                    <th>Registered</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($recentUsers as $user): ?>

                                    <tr>

                                        <td>#<?= (int) $user["user_id"] ?></td>

                                        <td>
                                            <span class="user-name">
                                                <?= e($user["full_name"]) ?>
                                            </span>
                                        </td>

                                        <td><?= e($user["email"]) ?></td>

                                        <td>
                                            <span class="role-label">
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
                        No registered users found.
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
