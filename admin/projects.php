
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

$message = "";
$messageType = "";

$allowedStatuses = ["open", "in_progress", "completed", "cancelled"];

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["project_id"], $_POST["project_status"])) {
    $projectId = (int) $_POST["project_id"];
    $newStatus = $_POST["project_status"];

    if ($projectId > 0 && in_array($newStatus, $allowedStatuses, true)) {
        try {
            $stmt = $pdo->prepare("
                UPDATE PROJECT
                SET project_status = ?
                WHERE project_id = ?
            ");

            $stmt->execute([$newStatus, $projectId]);

            $message = "Project status updated successfully.";
            $messageType = "success";

        } catch (PDOException $e) {
            $message = "Unable to update the project status.";
            $messageType = "error";
        }
    }
}

$totalProjects = 0;
$openProjects = 0;
$completedProjects = 0;
$projects = [];

try {
    $totalProjects = (int) $pdo->query("
        SELECT COUNT(*) FROM PROJECT
    ")->fetchColumn();

    $openProjects = (int) $pdo->query("
        SELECT COUNT(*)
        FROM PROJECT
        WHERE project_status = 'open'
    ")->fetchColumn();

    $completedProjects = (int) $pdo->query("
        SELECT COUNT(*)
        FROM PROJECT
        WHERE project_status = 'completed'
    ")->fetchColumn();

    $stmt = $pdo->query("
        SELECT
            p.project_id,
            p.project_title,
            p.project_description,
            p.budget_min,
            p.budget_max,
            p.project_status,
            p.deadline,
            p.created_at,
            u.full_name AS client_name,
            u.email AS client_email,
            c.organization_name,
            (
                SELECT COUNT(*)
                FROM PROPOSAL pr
                WHERE pr.project_id = p.project_id
            ) AS proposal_count
        FROM PROJECT p
        INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
        INNER JOIN CLIENT c ON c.user_id = up.user_id
        INNER JOIN `USER` u ON u.user_id = c.user_id
        ORDER BY p.created_at DESC
    ");

    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Unable to load project information. Please check the database.";
    $messageType = "error";
}

function escapeProject($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

function projectStatusLabel($status) {
    return ucwords(str_replace("_", " ", $status));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Projects | FreelancerAI Administration</title>

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .projects-content {
            padding: 28px 34px;
        }

        .projects-heading {
            margin-bottom: 25px;
        }

        .projects-heading h1 {
            color: #03045E;
            font-size: 28px;
            margin-bottom: 8px;
        }

        .projects-heading p {
            color: #718096;
            font-size: 14px;
        }

        .project-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .project-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 22px;
        }

        .project-stat span {
            color: #718096;
            font-size: 14px;
        }

        .project-stat h2 {
            color: #03045E;
            font-size: 30px;
            margin-top: 10px;
        }

        .projects-table-container {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            overflow-x: auto;
        }

        .projects-table-header {
            padding: 22px;
            border-bottom: 1px solid #E2E8F0;
        }

        .projects-table-header h2 {
            color: #03045E;
            font-size: 19px;
        }

        .projects-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
        }

        .projects-table th {
            background: #F5F8FA;
            color: #718096;
            text-align: left;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 17px 18px;
        }

        .projects-table td {
            padding: 18px;
            border-top: 1px solid #E2E8F0;
            color: #263445;
            font-size: 14px;
            vertical-align: middle;
        }

        .project-name {
            font-weight: 600;
            color: #03045E;
            max-width: 230px;
        }

        .project-description {
            color: #718096;
            font-size: 12px;
            margin-top: 6px;
            max-width: 230px;
            line-height: 1.5;
        }

        .project-client {
            font-weight: 600;
            color: #263445;
        }

        .project-client-email {
            color: #718096;
            font-size: 12px;
            margin-top: 5px;
        }

        .project-budget {
            font-weight: 600;
            color: #03045E;
            white-space: nowrap;
        }

        .project-status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-open {
            background: #DCFCE7;
            color: #15803D;
        }

        .status-in_progress {
            background: #DBEAFE;
            color: #1D4ED8;
        }

        .status-completed {
            background: #EDE9FE;
            color: #6D28D9;
        }

        .status-cancelled {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .project-status-form {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 130px;
        }

        .project-status-form select {
            padding: 8px;
            border: 1px solid #E2E8F0;
            border-radius: 6px;
            background: #FFFFFF;
            color: #263445;
        }

        .project-update-button {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            background: #0077B6;
            color: #FFFFFF;
            cursor: pointer;
            font-weight: 600;
        }

        .project-update-button:hover {
            background: #023E8A;
        }

        .project-message {
            padding: 13px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .project-message.success {
            background: #DCFCE7;
            color: #166534;
        }

        .project-message.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .empty-projects {
            padding: 35px;
            text-align: center;
            color: #718096;
        }

        @media (max-width: 768px) {
            .projects-content {
                padding: 20px;
            }

            .project-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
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

            <a href="dashboard.php" class="sidebar-link">
                <span>▦</span>Dashboard
            </a>

            <a href="users.php" class="sidebar-link">
                <span>♟</span>All Users
            </a>

            <a href="freelancers.php" class="sidebar-link">
                <span>♧</span>Freelancers
            </a>

            <a href="clients.php" class="sidebar-link">
                <span>♧</span>Clients
            </a>

            <a href="projects.php" class="sidebar-link active">
                <span>▣</span>Projects
            </a>

        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>

            <a href="management.php" class="sidebar-link">
                <span>♙</span>Management
            </a>

            <a href="administrators.php" class="sidebar-link">
                <span>♜</span>Super Admins
            </a>

            <a href="services.php" class="sidebar-link">
                <span>✧</span>AI Services
            </a>


            <a href="system_settings.php" class="sidebar-link">
                <span>⚙</span>System Settings
            </a>
        </div>

    </aside>

    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <div class="breadcrumb">
                    Administration / Project Management
                </div>

                <h1>Projects</h1>
            </div>

            <div class="topbar-right">
                <div class="admin-status">
                    <span></span>
                    System Administrator
                </div>

                <div class="topbar-avatar">S</div>
            </div>

        </header>

        <section class="projects-content">

            <div class="projects-heading">
                <h1>Project Management</h1>
                <p>Monitor and manage all projects published on FreelancerAI.</p>
            </div>

            <?php if ($message): ?>
                <div class="project-message <?= escapeProject($messageType) ?>">
                    <?= escapeProject($message) ?>
                </div>
            <?php endif; ?>

            <div class="project-stats">

                <div class="project-stat">
                    <span>Total Projects</span>
                    <h2><?= $totalProjects ?></h2>
                </div>

                <div class="project-stat">
                    <span>Open Projects</span>
                    <h2><?= $openProjects ?></h2>
                </div>

                <div class="project-stat">
                    <span>Completed Projects</span>
                    <h2><?= $completedProjects ?></h2>
                </div>

            </div>

            <div class="projects-table-container">

                <div class="projects-table-header">
                    <h2>Registered Projects</h2>
                </div>

                <table class="projects-table">

                    <thead>
                        <tr>
                            <th>Project</th>
                            <th>Client</th>
                            <th>Budget (LKR)</th>
                            <th>Deadline</th>
                            <th>Proposals</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($projects) > 0): ?>

                            <?php foreach ($projects as $project): ?>

                                <tr>

                                    <td>
                                        <div class="project-name">
                                            <?= escapeProject($project["project_title"]) ?>
                                        </div>

                                        <div class="project-description">
                                            <?= escapeProject(mb_strimwidth($project["project_description"], 0, 85, "...")) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="project-client">
                                            <?= escapeProject($project["client_name"]) ?>
                                        </div>

                                        <div class="project-client-email">
                                            <?= escapeProject($project["client_email"]) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="project-budget">
                                            <?= number_format((float) $project["budget_min"], 2) ?>
                                            -
                                            <?= number_format((float) $project["budget_max"], 2) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= $project["deadline"] ? date("d M Y", strtotime($project["deadline"])) : "Not specified" ?>
                                    </td>

                                    <td>
                                        <?= (int) $project["proposal_count"] ?>
                                    </td>

                                    <td>
                                        <span class="project-status status-<?= escapeProject($project["project_status"]) ?>">
                                            <?= escapeProject(projectStatusLabel($project["project_status"])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <form method="POST" class="project-status-form" onsubmit="return confirm('Are you sure you want to update this project status?');">

                                            <input
                                                type="hidden"
                                                name="project_id"
                                                value="<?= (int) $project["project_id"] ?>"
                                            >

                                            <select name="project_status" required>
                                                <?php foreach ($allowedStatuses as $status): ?>
                                                    <option
                                                        value="<?= escapeProject($status) ?>"
                                                        <?= $project["project_status"] === $status ? "selected" : "" ?>
                                                    >
                                                        <?= escapeProject(projectStatusLabel($status)) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button type="submit" class="project-update-button">
                                                Update
                                            </button>

                                        </form>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="empty-projects">
                                    No projects have been published yet.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>Project Management</span>
        </footer>

    </main>

</div>

</body>
</html>
