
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

$stmt = $pdo->prepare("
    SELECT
        p.project_id,
        p.project_title,
        p.budget_min,
        p.budget_max,
        p.deadline,
        p.project_status,
        p.created_at,
        COUNT(DISTINCT pr.proposal_id) AS proposal_count
    FROM PROJECT p
    INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
    LEFT JOIN PROPOSAL pr ON pr.project_id = p.project_id
    WHERE up.user_id = ?
    GROUP BY
        p.project_id,
        p.project_title,
        p.budget_min,
        p.budget_max,
        p.deadline,
        p.project_status,
        p.created_at
    ORDER BY p.created_at DESC
");

$stmt->execute([$clientId]);
$projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalProjects = count($projects);
$openProjects = 0;
$closedProjects = 0;
$totalProposals = 0;

foreach ($projects as $project) {
    if ($project["project_status"] === "open") {
        $openProjects++;
    } else {
        $closedProjects++;
    }

    $totalProposals += (int) $project["proposal_count"];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Projects | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .project-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin: 25px 0;
        }

        .project-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 20px;
        }

        .project-stat span {
            color: #718096;
            font-size: 14px;
        }

        .project-stat strong {
            display: block;
            color: #023E8A;
            font-size: 27px;
            margin-top: 8px;
        }

        .project-table-wrapper {
            overflow-x: auto;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
        }

        .project-table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .project-table th,
        .project-table td {
            padding: 16px;
            text-align: left;
            border-bottom: 1px solid #E2E8F0;
        }

        .project-table th {
            background: #F5F8FA;
            color: #718096;
            font-size: 13px;
            font-weight: 600;
        }

        .project-table td {
            color: #263445;
            font-size: 14px;
        }

        .project-table tr:last-child td {
            border-bottom: none;
        }

        .project-status {
            display: inline-block;
            padding: 6px 11px;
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

        .project-action {
            color: #0077B6;
            font-weight: 600;
            text-decoration: none;
        }

        .project-action:hover {
            text-decoration: underline;
        }

        .empty-state {
            text-align: center;
            padding: 45px 20px;
            color: #718096;
        }

        .empty-state h3 {
            color: #023E8A;
            margin-bottom: 10px;
        }

        .empty-state a {
            display: inline-block;
            margin-top: 15px;
            text-decoration: none;
        }

        .success-message {
            padding: 15px 18px;
            background: #DDF7E8;
            color: #167443;
            border-radius: 8px;
            margin: 20px 0;
        }

        .bottom-banner {
            margin-top: 35px;
        }

        @media (max-width: 750px) {
            .project-stats {
                grid-template-columns: repeat(2, 1fr);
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
            <h1>My <span>Projects</span></h1>
            <p>View, organise and monitor all the projects you have posted.</p>

            <div class="hero-buttons">
                <a href="create.php" class="btn-primary">+ Create New Project</a>
            </div>
        </div>
    </section>

    <?php if (isset($_GET["created"]) && $_GET["created"] === "1"): ?>
        <div class="success-message">
            Your project has been published successfully!
        </div>
    <?php endif; ?>

    <section class="project-stats">

        <div class="project-stat">
            <span>Total Projects</span>
            <strong><?= $totalProjects ?></strong>
        </div>

        <div class="project-stat">
            <span>Open Projects</span>
            <strong><?= $openProjects ?></strong>
        </div>

        <div class="project-stat">
            <span>Other Statuses</span>
            <strong><?= $closedProjects ?></strong>
        </div>

        <div class="project-stat">
            <span>Received Proposals</span>
            <strong><?= $totalProposals ?></strong>
        </div>

    </section>

    <section>

        <div class="section-heading">
            <div>
                <h2>All Projects</h2>
                <p>Overview of your published projects and their progress.</p>
            </div>
        </div>

        <div class="project-table-wrapper">

            <table class="project-table">

                <thead>
                    <tr>
                        <th>Project Title</th>
                        <th>Budget Range</th>
                        <th>Deadline</th>
                        <th>Proposals</th>
                        <th>Status</th>
                        <th>Created Date</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($projects)): ?>

                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <h3>No Projects Yet</h3>
                                    <p>You haven't published any projects.</p>
                                    <a href="create.php" class="btn-primary">Create Your First Project</a>
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($projects as $project): ?>

                            <?php
                            $statusClass = match ($project["project_status"]) {
                                "open" => "status-open",
                                "closed" => "status-closed",
                                default => "status-other"
                            };
                            ?>

                            <tr>

                                <td>
                                    <strong><?= e($project["project_title"]) ?></strong>
                                </td>

                                <td>
                                    <?= number_format((float) $project["budget_min"], 2) ?>
                                    -
                                    <?= number_format((float) $project["budget_max"], 2) ?>
                                </td>

                                <td>
                                    <?= e($project["deadline"] ?: "Not specified") ?>
                                </td>

                                <td>
                                    <?= (int) $project["proposal_count"] ?>
                                </td>

                                <td>
                                    <span class="project-status <?= $statusClass ?>">
                                        <?= e($project["project_status"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e($project["created_at"]) ?>
                                </td>

                                <td>
                                    <a
                                        href="details.php?id=<?= (int) $project["project_id"] ?>"
                                        class="project-action"
                                    >
                                        View Details
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <section class="bottom-banner">
        <div>
            <h2>Have a New Idea?</h2>
            <p>Publish another project and connect with AI professionals.</p>
        </div>

        <a href="create.php" class="btn-primary">Post a Project</a>
    </section>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

</body>
</html>
