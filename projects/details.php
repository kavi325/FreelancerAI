
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "client") {
    header("Location: ../auth/login.php");
    exit;
}

$clientId = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$projectId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$projectId) {
    header("Location: my_projects.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        p.project_id,
        p.project_title,
        p.project_description,
        p.budget_min,
        p.budget_max,
        p.deadline,
        p.project_status,
        p.created_at,
        u.full_name AS client_name,
        u.email AS client_email,
        c.organization_name,
        c.country
    FROM PROJECT p
    INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
    INNER JOIN USER u ON u.user_id = up.user_id
    LEFT JOIN CLIENT c ON c.user_id = u.user_id
    WHERE p.project_id = ?
    AND up.user_id = ?
");

$stmt->execute([$projectId, $clientId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    header("Location: my_projects.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        s.skill_name,
        pr.requirement_description,
        pr.required_proficiency
    FROM PROJECT_REQUIREMENT pr
    INNER JOIN AI_SKILL s ON s.skill_id = pr.skill_id
    WHERE pr.project_id = ?
    ORDER BY s.skill_name
");

$stmt->execute([$projectId]);
$requirements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM PROPOSAL
    WHERE project_id = ?
");

$stmt->execute([$projectId]);
$proposalCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT
        p.proposal_id,
        p.proposed_amount,
        p.estimated_duration,
        p.proposal_status,
        p.submitted_at,
        u.full_name AS freelancer_name
    FROM PROPOSAL p
    INNER JOIN USER u ON u.user_id = p.user_id
    WHERE p.project_id = ?
    ORDER BY p.submitted_at DESC
");

$stmt->execute([$projectId]);
$proposals = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statusClass = match ($project["project_status"]) {
    "open" => "status-open",
    "closed" => "status-closed",
    default => "status-other"
};
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Details | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .details-layout {
            display: grid;
            grid-template-columns: 1.7fr 1fr;
            gap: 24px;
            align-items: start;
            margin: 30px 0;
        }

        .details-card,
        .information-card,
        .proposals-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 22px;
        }

        .details-card h2,
        .information-card h2,
        .proposals-card h2 {
            color: #023E8A;
            margin-bottom: 18px;
        }

        .details-card p {
            color: #526174;
            line-height: 1.8;
            overflow-wrap: anywhere;
        }

        .project-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .project-heading h2 {
            margin: 0;
            color: #023E8A;
        }

        .project-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .status-open {
            background: #DDF7E8;
            color: #167443;
        }

        .status-closed {
            background: #FDE2E2;
            color: #B42318;
        }

        .status-other {
            background: #CAF0F8;
            color: #023E8A;
        }

        .information-item {
            padding: 13px 0;
            border-bottom: 1px solid #E2E8F0;
        }

        .information-item:last-child {
            border-bottom: none;
        }

        .information-item span {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .information-item strong {
            color: #263445;
            overflow-wrap: anywhere;
        }

        .skill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 15px;
        }

        .skill-item {
            background: #E0F7FC;
            color: #023E8A;
            padding: 8px 13px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .proposal-table-wrapper {
            overflow-x: auto;
        }

        .proposal-table {
            width: 100%;
            min-width: 600px;
            border-collapse: collapse;
        }

        .proposal-table th,
        .proposal-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #E2E8F0;
        }

        .proposal-table th {
            background: #F5F8FA;
            color: #718096;
            font-size: 13px;
        }

        .proposal-table td {
            color: #263445;
            font-size: 14px;
        }

        .proposal-status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .proposal-pending {
            background: #FFF4D6;
            color: #946200;
        }

        .proposal-accepted {
            background: #DDF7E8;
            color: #167443;
        }

        .proposal-rejected {
            background: #FDE2E2;
            color: #B42318;
        }

        .empty-state {
            text-align: center;
            padding: 30px 15px;
            color: #718096;
        }

        .details-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .back-link {
            color: #0077B6;
            text-decoration: none;
            font-weight: 600;
        }

        @media (max-width: 800px) {
            .details-layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="../client/profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation" aria-label="Client navigation">
    <div class="container nav-content">
        <a href="../client/dashboard.php">Dashboard</a>
        <a href="my_projects.php" class="active">My Projects</a>
        <a href="create.php">Create Project</a>
        <a href="../proposals/manage.php">Proposals</a>
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="../client/profile.php">My Profile</a>
    </div>
</nav>

<main class="container">

    <section class="hero">
        <div>
            <span class="eyebrow">PROJECT MANAGEMENT</span>
            <h1>Project <span>Details</span></h1>
            <p>Review your project information and monitor freelancer applications.</p>
        </div>
    </section>

    <div class="details-layout">

        <div>

            <section class="details-card">

                <div class="project-heading">
                    <h2><?= e($project["project_title"]) ?></h2>

                    <span class="project-status <?= $statusClass ?>">
                        <?= e($project["project_status"]) ?>
                    </span>
                </div>

                <h3>Project Description</h3>

                <p><?= nl2br(e($project["project_description"])) ?></p>

                <h3>Required Skills</h3>

                <?php if (empty($requirements)): ?>

                    <p>No specific skills were added to this project.</p>

                <?php else: ?>

                    <div class="skill-list">

                        <?php foreach ($requirements as $requirement): ?>

                            <span class="skill-item">
                                <?= e($requirement["skill_name"]) ?>
                            </span>

                        <?php endforeach; ?>

                    </div>

                    <?php foreach ($requirements as $requirement): ?>

                        <?php if ($requirement["requirement_description"] || $requirement["required_proficiency"]): ?>

                            <p>
                                <strong><?= e($requirement["skill_name"]) ?>:</strong>

                                <?= e($requirement["required_proficiency"] ?? "") ?>

                                <?= e($requirement["requirement_description"] ?? "") ?>
                            </p>

                        <?php endif; ?>

                    <?php endforeach; ?>

                <?php endif; ?>

            </section>

            <section class="proposals-card">

                <h2>Received Proposals (<?= $proposalCount ?>)</h2>

                <?php if (empty($proposals)): ?>

                    <div class="empty-state">
                        <h3>No Proposals Yet</h3>
                        <p>Freelancer applications will appear here when submitted.</p>
                    </div>

                <?php else: ?>

                    <div class="proposal-table-wrapper">

                        <table class="proposal-table">

                            <thead>
                                <tr>
                                    <th>Freelancer</th>
                                    <th>Proposed Amount</th>
                                    <th>Duration</th>
                                    <th>Status</th>
                                    <th>Submitted</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($proposals as $proposal): ?>

                                    <?php
                                    $proposalStatusClass = match ($proposal["proposal_status"]) {
                                        "pending" => "proposal-pending",
                                        "accepted" => "proposal-accepted",
                                        "rejected" => "proposal-rejected",
                                        default => "proposal-pending"
                                    };
                                    ?>

                                    <tr>
                                        <td><?= e($proposal["freelancer_name"]) ?></td>

                                        <td>
                                            <?= number_format((float) $proposal["proposed_amount"], 2) ?>
                                        </td>

                                        <td><?= e($proposal["estimated_duration"]) ?></td>

                                        <td>
                                            <span class="proposal-status <?= $proposalStatusClass ?>">
                                                <?= e($proposal["proposal_status"]) ?>
                                            </span>
                                        </td>

                                        <td><?= e($proposal["submitted_at"]) ?></td>
                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

                <div class="details-actions">
                    <a href="../proposals/manage.php" class="btn-primary">
                        Manage Proposals
                    </a>
                </div>

            </section>

        </div>

        <aside>

            <section class="information-card">

                <h2>Project Information</h2>

                <div class="information-item">
                    <span>Minimum Budget</span>
                    <strong><?= number_format((float) $project["budget_min"], 2) ?></strong>
                </div>

                <div class="information-item">
                    <span>Maximum Budget</span>
                    <strong><?= number_format((float) $project["budget_max"], 2) ?></strong>
                </div>

                <div class="information-item">
                    <span>Project Deadline</span>
                    <strong><?= e($project["deadline"] ?: "Not specified") ?></strong>
                </div>

                <div class="information-item">
                    <span>Published Date</span>
                    <strong><?= e($project["created_at"]) ?></strong>
                </div>

                <div class="information-item">
                    <span>Total Proposals</span>
                    <strong><?= $proposalCount ?></strong>
                </div>

            </section>

            <section class="information-card">

                <h2>Client Information</h2>

                <div class="information-item">
                    <span>Client Name</span>
                    <strong><?= e($project["client_name"]) ?></strong>
                </div>

                <div class="information-item">
                    <span>Organisation</span>
                    <strong><?= e($project["organization_name"] ?: "Individual Client") ?></strong>
                </div>

                <div class="information-item">
                    <span>Country</span>
                    <strong><?= e($project["country"] ?: "Not specified") ?></strong>
                </div>

            </section>

            <a href="my_projects.php" class="back-link">
                ← Back to My Projects
            </a>

        </aside>

    </div>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

</body>
</html>
