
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

$stmt = $pdo->prepare("
    SELECT
        u.user_id,
        u.full_name,
        u.email,
        u.account_status,
        u.created_at,
        m.department,
        m.designation
    FROM `USER` u
    INNER JOIN MANAGEMENT m ON u.user_id = m.user_id
    WHERE u.user_id = ?
");

$stmt->execute([$userId]);
$manager = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$manager) {
    session_unset();
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

$managerName = $manager["full_name"];
$managerInitial = strtoupper(substr($managerName, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | FreelancerAI Management</title>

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
            max-width: 1200px;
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

        .profile-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            overflow: hidden;
        }

        .profile-banner {
            background: linear-gradient(120deg, #03045E, #0077B6);
            padding: 35px;
            display: flex;
            align-items: center;
            gap: 22px;
            color: #FFFFFF;
        }

        .large-avatar {
            width: 85px;
            height: 85px;
            border-radius: 50%;
            background: #48CAE4;
            color: #03045E;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            font-weight: 800;
            border: 4px solid rgba(255,255,255,0.5);
        }

        .profile-banner h3 {
            margin: 0 0 7px;
            font-size: 23px;
        }

        .profile-banner p {
            margin: 0;
            color: #CAF0F8;
            font-size: 13px;
        }

        .profile-details {
            padding: 28px 35px;
        }

        .section-title {
            color: #03045E;
            font-size: 16px;
            margin: 0 0 22px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
        }

        .detail-item {
            padding-bottom: 16px;
            border-bottom: 1px solid #EDF1F5;
        }

        .detail-item span {
            display: block;
            color: #718096;
            font-size: 11px;
            margin-bottom: 8px;
        }

        .detail-item strong {
            display: block;
            color: #263445;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .status-active {
            color: #15803D !important;
        }

        .status-inactive {
            color: #B42318 !important;
        }

        .account-notice {
            margin-top: 25px;
            padding: 16px 18px;
            background: #EAF8FC;
            border: 1px solid #BAE6F2;
            border-radius: 8px;
            color: #023E8A;
            font-size: 12px;
            line-height: 1.7;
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

            .profile-banner {
                padding: 25px 20px;
                flex-direction: column;
                align-items: flex-start;
            }

            .profile-details {
                padding: 22px 20px;
            }

            .details-grid {
                grid-template-columns: 1fr;
                gap: 18px;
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
                <span class="breadcrumb">Management / My Profile</span>
                <h1>My Profile</h1>
            </div>

            <div class="topbar-right">
                <span class="manager-status">Management Staff</span>
                <div class="topbar-avatar"><?= e($managerInitial) ?></div>
            </div>

        </header>

        <div class="content">

            <section class="page-heading">
                <span>ACCOUNT INFORMATION</span>
                <h2>My Management Profile</h2>
                <p>View your registered personal and professional account information.</p>
            </section>

            <section class="profile-card">

                <div class="profile-banner">

                    <div class="large-avatar">
                        <?= e($managerInitial) ?>
                    </div>

                    <div>
                        <h3><?= e($manager["full_name"]) ?></h3>
                        <p><?= e($manager["designation"] ?: "Management Staff") ?></p>
                    </div>

                </div>

                <div class="profile-details">

                    <h3 class="section-title">Personal Information</h3>

                    <div class="details-grid">

                        <div class="detail-item">
                            <span>Full Name</span>
                            <strong><?= e($manager["full_name"]) ?></strong>
                        </div>

                        <div class="detail-item">
                            <span>Email Address</span>
                            <strong><?= e($manager["email"]) ?></strong>
                        </div>

                        <div class="detail-item">
                            <span>Management ID</span>
                            <strong>#<?= (int) $manager["user_id"] ?></strong>
                        </div>

                        <div class="detail-item">
                            <span>Department</span>
                            <strong><?= e($manager["department"] ?: "Not specified") ?></strong>
                        </div>

                        <div class="detail-item">
                            <span>Designation</span>
                            <strong><?= e($manager["designation"] ?: "Not specified") ?></strong>
                        </div>

                        <div class="detail-item">
                            <span>Account Status</span>
                            <strong class="<?= strtolower($manager["account_status"]) === "active" ? "status-active" : "status-inactive" ?>">
                                <?= e(ucfirst($manager["account_status"])) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <span>Registration Date</span>
                            <strong>
                                <?= $manager["created_at"]
                                    ? e(date("d F Y", strtotime($manager["created_at"])))
                                    : "Not available" ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <span>Platform Role</span>
                            <strong>Management Staff</strong>
                        </div>

                    </div>

                    <div class="account-notice">
                        <strong>Account information:</strong>
                        This page provides a read-only view of your management account. Administrative permissions, platform settings and administrator accounts are managed separately by the Super Administrator.
                    </div>

                </div>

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
