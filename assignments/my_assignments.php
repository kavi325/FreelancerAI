
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "client") {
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
        a.assignment_id,
        a.agreed_amount,
        a.assigned_at,
        a.assignment_status,
        a.start_date,
        a.completion_date,
        p.project_title,
        p.project_status,
        u.full_name AS freelancer_name,
        f.professional_title,
        (
            SELECT COALESCE(SUM(pay.amount), 0)
            FROM PAYMENT pay
            WHERE pay.assignment_id = a.assignment_id
            AND pay.payment_status = 'completed'
        ) AS paid_amount
    FROM ASSIGNMENT a
    INNER JOIN PROPOSAL pr ON a.proposal_id = pr.proposal_id
    INNER JOIN PROJECT p ON pr.project_id = p.project_id
    INNER JOIN USER_PROJECT up ON p.project_id = up.project_id
    INNER JOIN FREELANCER f ON pr.user_id = f.user_id
    INNER JOIN `USER` u ON f.user_id = u.user_id
    WHERE up.user_id = ?
    ORDER BY a.assigned_at DESC
");

$stmt->execute([$userId]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalAssignments = count($assignments);
$activeAssignments = 0;
$completedAssignments = 0;
$totalValue = 0;

foreach ($assignments as $assignment) {
    $status = strtolower($assignment["assignment_status"]);

    if ($status === "completed") {
        $completedAssignments++;
    } else {
        $activeAssignments++;
    }

    $totalValue += (float) $assignment["agreed_amount"];
}

function statusClass($status)
{
    return match (strtolower($status)) {
        "completed" => "completed",
        "in_progress" => "progress",
        "pending" => "pending",
        "cancelled" => "cancelled",
        default => "default"
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assignments | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .assignment-page {
            padding-bottom: 55px;
        }

        .assignment-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin: 30px 0;
        }

        .stat-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 20px;
        }

        .stat-card span {
            color: #718096;
            font-size: 13px;
        }

        .stat-card h3 {
            color: #03045E;
            font-size: 26px;
            margin: 10px 0 0;
        }

        .assignment-section {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 25px;
            margin-top: 25px;
        }

        .assignment-table-wrapper {
            overflow-x: auto;
        }

        .assignment-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .assignment-table th {
            background: #F5F8FA;
            color: #475569;
            font-size: 12px;
            text-align: left;
            padding: 15px 12px;
            white-space: nowrap;
        }

        .assignment-table td {
            padding: 16px 12px;
            border-bottom: 1px solid #E2E8F0;
            color: #263445;
            font-size: 13px;
        }

        .assignment-table tr:last-child td {
            border-bottom: none;
        }

        .project-name {
            color: #023E8A;
            font-weight: 700;
        }

        .freelancer-name {
            font-weight: 600;
            color: #263445;
        }

        .freelancer-title {
            display: block;
            color: #718096;
            font-size: 12px;
            margin-top: 4px;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
            white-space: nowrap;
        }

        .status-badge.completed {
            background: #DCFCE7;
            color: #166534;
        }

        .status-badge.progress {
            background: #DBEAFE;
            color: #1D4ED8;
        }

        .status-badge.pending {
            background: #FEF3C7;
            color: #92400E;
        }

        .status-badge.cancelled {
            background: #FEE2E2;
            color: #B42318;
        }

        .status-badge.default {
            background: #F1F5F9;
            color: #475569;
        }

        .view-button {
            display: inline-block;
            background: #0077B6;
            color: #FFFFFF;
            text-decoration: none;
            padding: 8px 13px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .view-button:hover {
            background: #023E8A;
        }

        .empty-state {
            text-align: center;
            padding: 45px 20px;
            color: #718096;
        }

        .empty-state h3 {
            color: #03045E;
            margin-bottom: 8px;
        }

        .empty-state a {
            display: inline-block;
            margin-top: 15px;
            color: #0077B6;
            font-weight: 600;
            text-decoration: none;
        }

        .section-heading {
            margin-bottom: 22px;
        }

        @media (max-width: 850px) {
            .assignment-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 500px) {
            .assignment-stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card h3 {
                font-size: 21px;
            }

            .assignment-section {
                padding: 15px;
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
        <a href="../projects/my_projects.php">My Projects</a>
        <a href="../projects/create.php">Create Project</a>
        <a href="../proposals/manage.php">Proposals</a>
        <a href="my_assignments.php" class="active">Assignments</a>
        <a href="../client/profile.php">My Profile</a>
    </div>
</nav>

<main class="container assignment-page">

    <section class="hero">
        <div>
            <span class="eyebrow">ASSIGNMENT TRACKING</span>
            <h1>My <span>Assignments</span></h1>
            <p>Monitor your accepted projects and track the progress of your freelancers.</p>
        </div>
    </section>

    <section class="assignment-stats">

        <div class="stat-card">
            <span>Total Assignments</span>
            <h3><?= $totalAssignments ?></h3>
        </div>

        <div class="stat-card">
            <span>Active Assignments</span>
            <h3><?= $activeAssignments ?></h3>
        </div>

        <div class="stat-card">
            <span>Completed Assignments</span>
            <h3><?= $completedAssignments ?></h3>
        </div>

        <div class="stat-card">
            <span>Total Agreed Value</span>
            <h3><?= number_format($totalValue, 2) ?></h3>
        </div>

    </section>

    <section class="assignment-section">

        <div class="section-heading">
            <div>
                <h2>Current Assignments</h2>
                <p>Overview of your ongoing and completed assignments.</p>
            </div>
        </div>

        <?php if (!empty($assignments)): ?>

            <div class="assignment-table-wrapper">

                <table class="assignment-table">

                    <thead>
                        <tr>
                            <th>Project Title</th>
                            <th>Freelancer</th>
                            <th>Agreed Amount</th>
                            <th>Start Date</th>
                            <th>Completion Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($assignments as $assignment): ?>

                            <tr>
                                <td>
                                    <span class="project-name">
                                        <?= e($assignment["project_title"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="freelancer-name">
                                        <?= e($assignment["freelancer_name"]) ?>
                                    </span>
                                    <span class="freelancer-title">
                                        <?= e($assignment["professional_title"] ?: "AI Freelancer") ?>
                                    </span>
                                </td>

                                <td>
                                    <?= number_format((float) $assignment["agreed_amount"], 2) ?>
                                </td>

                                <td>
                                    <?= $assignment["start_date"] ? e(date("d M Y", strtotime($assignment["start_date"]))) : "Not started" ?>
                                </td>

                                <td>
                                    <?= $assignment["completion_date"] ? e(date("d M Y", strtotime($assignment["completion_date"]))) : "—" ?>
                                </td>

                                <td>
                                    <span class="status-badge <?= e(statusClass($assignment["assignment_status"])) ?>">
                                        <?= e(str_replace("_", " ", $assignment["assignment_status"])) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        class="view-button"
                                        href="details.php?id=<?= (int) $assignment["assignment_id"] ?>"
                                    >
                                        View Details
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="empty-state">
                <h3>No Assignments Yet</h3>
                <p>When you accept a freelancer's proposal, the resulting assignment will appear here.</p>
                <a href="../projects/my_projects.php">View My Projects</a>
            </div>

        <?php endif; ?>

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
