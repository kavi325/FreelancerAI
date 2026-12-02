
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

$managerName = $manager["full_name"];
$managerInitial = strtoupper(substr($managerName, 0, 1));

$search = trim($_GET["search"] ?? "");
$availability = trim($_GET["availability"] ?? "");

$allowedAvailability = ["available", "busy", "unavailable"];

if (!in_array($availability, $allowedAvailability, true)) {
    $availability = "";
}

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(
        u.full_name LIKE ?
        OR u.email LIKE ?
        OR f.professional_title LIKE ?
        OR f.country LIKE ?
        OR CAST(u.user_id AS CHAR) LIKE ?
        OR EXISTS (
            SELECT 1
            FROM FREELANCER_SKILL fs
            INNER JOIN AI_SKILL s ON fs.skill_id = s.skill_id
            WHERE fs.user_id = f.user_id
            AND s.skill_name LIKE ?
        )
    )";

    $term = "%" . $search . "%";
    array_push($params, $term, $term, $term, $term, $term, $term);
}

if ($availability !== "") {
    $where[] = "f.availability_status = ?";
    $params[] = $availability;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

$totalFreelancers = (int) $pdo->query("
    SELECT COUNT(*) FROM FREELANCER
")->fetchColumn();

$availableFreelancers = (int) $pdo->query("
    SELECT COUNT(*)
    FROM FREELANCER
    WHERE availability_status = 'available'
")->fetchColumn();

$averageRate = $pdo->query("
    SELECT AVG(hourly_rate)
    FROM FREELANCER
    WHERE hourly_rate IS NOT NULL
")->fetchColumn();

$averageExperience = $pdo->query("
    SELECT AVG(experience_years)
    FROM FREELANCER
    WHERE experience_years IS NOT NULL
")->fetchColumn();

$sql = "
    SELECT
        f.user_id,
        u.full_name,
        u.email,
        u.account_status,
        f.professional_title,
        f.biography,
        f.experience_years,
        f.hourly_rate,
        f.country,
        f.availability_status,
        (
            SELECT GROUP_CONCAT(
                DISTINCT s.skill_name
                ORDER BY s.skill_name
                SEPARATOR ', '
            )
            FROM FREELANCER_SKILL fs
            INNER JOIN AI_SKILL s ON fs.skill_id = s.skill_id
            WHERE fs.user_id = f.user_id
        ) AS skills
    FROM FREELANCER f
    INNER JOIN `USER` u ON f.user_id = u.user_id
    $whereSql
    ORDER BY u.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$freelancers = $stmt->fetchAll(PDO::FETCH_ASSOC);

function availabilityClass($status)
{
    return match (strtolower((string) $status)) {
        "available" => "available",
        "busy" => "busy",
        "unavailable" => "unavailable",
        default => "default"
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Freelancers | FreelancerAI Management</title>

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

        .freelancer-panel {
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
            min-width: 160px;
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

        .freelancer-table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        .freelancer-table th {
            text-align: left;
            padding: 14px 12px;
            background: #F5F8FA;
            color: #718096;
            font-size: 11px;
            white-space: nowrap;
        }

        .freelancer-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #EDF1F5;
            color: #263445;
            font-size: 12px;
            vertical-align: top;
        }

        .freelancer-table tr:last-child td {
            border-bottom: none;
        }

        .freelancer-name {
            color: #023E8A;
            font-weight: 700;
            display: block;
            margin-bottom: 5px;
        }

        .freelancer-email {
            color: #718096;
            font-size: 11px;
        }

        .professional-title {
            font-weight: 600;
            color: #263445;
            max-width: 200px;
        }

        .skills-list {
            max-width: 230px;
            color: #526174;
            line-height: 1.6;
        }

        .availability {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            text-transform: capitalize;
            white-space: nowrap;
        }

        .availability.available {
            background: #DCFCE7;
            color: #166534;
        }

        .availability.busy {
            background: #FEF3C7;
            color: #92400E;
        }

        .availability.unavailable {
            background: #FEE2E2;
            color: #991B1B;
        }

        .availability.default {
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

            .freelancer-panel {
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

            <a href="users.php" class="sidebar-link">
                <span>♙</span> User Directory
            </a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">USER CATEGORIES</span>

            <a href="freelancers.php" class="sidebar-link active">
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
                <span class="breadcrumb">Management / Freelancers</span>
                <h1>Freelancers</h1>
            </div>

            <div class="topbar-right">
                <span class="manager-status">Management Staff</span>
                <div class="topbar-avatar"><?= e($managerInitial) ?></div>
            </div>

        </header>

        <div class="content">

            <section class="page-heading">
                <span>FREELANCER DIRECTORY</span>
                <h2>Professional Talent Overview</h2>
                <p>Review freelancer profiles, professional expertise, experience and availability across the platform.</p>
            </section>

            <section class="stats-grid">

                <div class="stat-card">
                    <span>Total Freelancers</span>
                    <h3><?= number_format($totalFreelancers) ?></h3>
                </div>

                <div class="stat-card">
                    <span>Available Freelancers</span>
                    <h3><?= number_format($availableFreelancers) ?></h3>
                </div>

                <div class="stat-card">
                    <span>Average Hourly Rate</span>
                    <h3><?= $averageRate !== false && $averageRate !== null ? number_format((float) $averageRate, 2) : "—" ?></h3>
                </div>

            </section>

            <section class="freelancer-panel">

                <div class="panel-heading">

                    <div>
                        <h3>Registered Freelancers</h3>
                        <p>Search professional profiles and review their listed skills.</p>
                    </div>

                    <span class="result-count">
                        <?= count($freelancers) ?> Results
                    </span>

                </div>

                <form method="GET" action="freelancers.php" class="filter-form">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search name, email, title, country or skill..."
                        value="<?= e($search) ?>"
                    >

                    <select name="availability">
                        <option value="">All Availability</option>
                        <option value="available" <?= $availability === "available" ? "selected" : "" ?>>Available</option>
                        <option value="busy" <?= $availability === "busy" ? "selected" : "" ?>>Busy</option>
                        <option value="unavailable" <?= $availability === "unavailable" ? "selected" : "" ?>>Unavailable</option>
                    </select>

                    <button type="submit" class="filter-button">Search</button>

                    <a href="freelancers.php" class="reset-button">Reset</a>

                </form>

                <?php if (!empty($freelancers)): ?>

                    <div class="table-wrapper">

                        <table class="freelancer-table">

                            <thead>
                                <tr>
                                    <th>Freelancer</th>
                                    <th>Professional Title</th>
                                    <th>Skills</th>
                                    <th>Experience</th>
                                    <th>Hourly Rate</th>
                                    <th>Country</th>
                                    <th>Availability</th>
                                    <th>Account</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($freelancers as $freelancer): ?>

                                    <tr>

                                        <td>
                                            <span class="freelancer-name">
                                                <?= e($freelancer["full_name"]) ?>
                                            </span>

                                            <span class="freelancer-email">
                                                <?= e($freelancer["email"]) ?>
                                            </span>

                                            <div class="freelancer-email">
                                                ID: #<?= (int) $freelancer["user_id"] ?>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="professional-title">
                                                <?= e($freelancer["professional_title"] ?: "Not specified") ?>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="skills-list">
                                                <?= e($freelancer["skills"] ?: "No skills listed") ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= $freelancer["experience_years"] !== null
                                                ? (int) $freelancer["experience_years"] . " years"
                                                : "Not specified" ?>
                                        </td>

                                        <td>
                                            <?= $freelancer["hourly_rate"] !== null
                                                ? number_format((float) $freelancer["hourly_rate"], 2)
                                                : "Not specified" ?>
                                        </td>

                                        <td>
                                            <?= e($freelancer["country"] ?: "Not specified") ?>
                                        </td>

                                        <td>
                                            <span class="availability <?= e(availabilityClass($freelancer["availability_status"])) ?>">
                                                <?= e($freelancer["availability_status"] ?: "Not specified") ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="account-status <?= e(strtolower($freelancer["account_status"])) ?>">
                                                <?= e($freelancer["account_status"]) ?>
                                            </span>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="empty-state">
                        <h3>No Freelancers Found</h3>
                        <p>Try changing your search keywords or availability filter.</p>
                    </div>

                <?php endif; ?>

            </section>

        </div>
<br>
<br>
        <footer class="management-footer">
            <span>FreelancerAI Management Portal</span>
            <span>Management Workspace</span>
        </footer>

    </main>

</div>

</body>
</html>
