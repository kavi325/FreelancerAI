
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "freelancer") {
    header("Location: ../auth/login.php");
    exit;
}

$freelancerId = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$stmt = $pdo->prepare("
    SELECT
        p.proposal_id,
        p.project_id,
        p.proposed_amount,
        p.estimated_duration,
        p.cover_letter,
        p.proposal_status,
        p.submitted_at,
        pr.project_title,
        pr.project_description,
        pr.project_status,
        pr.budget_min,
        pr.budget_max,
        pr.deadline,
        u.full_name AS client_name,
        c.organization_name
    FROM PROPOSAL p
    INNER JOIN PROJECT pr ON pr.project_id = p.project_id
    INNER JOIN USER_PROJECT up ON up.project_id = pr.project_id
    INNER JOIN USER u ON u.user_id = up.user_id
    LEFT JOIN CLIENT c ON c.user_id = u.user_id
    WHERE p.user_id = ?
    ORDER BY p.submitted_at DESC
");

$stmt->execute([$freelancerId]);
$proposals = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedProposal = null;
$selectedId = filter_input(INPUT_GET, "proposal_id", FILTER_VALIDATE_INT);

if ($selectedId) {
    foreach ($proposals as $proposal) {
        if ((int) $proposal["proposal_id"] === $selectedId) {
            $selectedProposal = $proposal;
            break;
        }
    }
}

if (!$selectedProposal && !empty($proposals)) {
    $selectedProposal = $proposals[0];
}

$totalProposals = count($proposals);
$pendingCount = 0;
$acceptedCount = 0;
$rejectedCount = 0;

foreach ($proposals as $proposal) {
    if ($proposal["proposal_status"] === "pending") {
        $pendingCount++;
    } elseif ($proposal["proposal_status"] === "accepted") {
        $acceptedCount++;
    } elseif ($proposal["proposal_status"] === "rejected") {
        $rejectedCount++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Proposals | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .proposal-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin: 25px 0;
        }

        .proposal-stat {
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 20px;
        }

        .proposal-stat span {
            color: #718096;
            font-size: 14px;
        }

        .proposal-stat strong {
            display: block;
            font-size: 27px;
            margin-top: 8px;
            color: #023E8A;
        }

        .proposal-table-wrapper {
            overflow-x: auto;
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
        }

        .proposal-table {
            width: 100%;
            min-width: 750px;
            border-collapse: collapse;
        }

        .proposal-table th,
        .proposal-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #E2E8F0;
        }

        .proposal-table th {
            color: #718096;
            font-size: 13px;
            background: #F5F8FA;
        }

        .proposal-table td {
            color: #263445;
            font-size: 14px;
        }

        .proposal-status {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .status-pending {
            background: #FFF4D6;
            color: #946200;
        }

        .status-accepted {
            background: #DDF7E8;
            color: #167443;
        }

        .status-rejected {
            background: #FDE2E2;
            color: #B42318;
        }

        .proposal-view-link {
            color: #0077B6;
            font-weight: 600;
            text-decoration: none;
        }

        .proposal-details {
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 25px;
            margin-top: 25px;
        }

        .proposal-details h3 {
            color: #023E8A;
            margin: 22px 0 12px;
        }

        .proposal-details h3:first-child {
            margin-top: 0;
        }

        .proposal-details p {
            line-height: 1.7;
            color: #526174;
            overflow-wrap: anywhere;
        }

        .empty-state {
            text-align: center;
            padding: 40px 15px;
            color: #718096;
        }

        .empty-state a {
            display: inline-block;
            margin-top: 12px;
            color: #0077B6;
            font-weight: 600;
            text-decoration: none;
        }

        @media (max-width: 700px) {
            .proposal-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="..freelancer/index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="../freelancer/profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation" aria-label="Freelancer navigation">
    <div class="container nav-content">
        <a href="../freelancer/dashboard.php">Dashboard</a>
        <a href="../projects/browse.php">Browse Projects</a>
        <a href="my_proposals.php" class="active">My Proposals</a>
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="../freelancer/profile.php">My Profile</a>
    </div>
</nav>

<main class="container">

    <section class="hero">
        <div>
            <span class="eyebrow">FREELANCER WORKSPACE</span>
            <h1>My <span>Proposals</span></h1>
            <p>Track your applications, review submitted proposals and monitor client decisions.</p>
        </div>
    </section>

    <section class="proposal-stats">
        <div class="proposal-stat">
            <span>Total Proposals</span>
            <strong><?= $totalProposals ?></strong>
        </div>

        <div class="proposal-stat">
            <span>Pending</span>
            <strong><?= $pendingCount ?></strong>
        </div>

        <div class="proposal-stat">
            <span>Accepted</span>
            <strong><?= $acceptedCount ?></strong>
        </div>

        <div class="proposal-stat">
            <span>Rejected</span>
            <strong><?= $rejectedCount ?></strong>
        </div>
    </section>

    <section>
        <div class="section-heading">
            <div>
                <h2>Submitted Proposals</h2>
                <p>All proposals you have submitted to available projects.</p>
            </div>
        </div>

        <div class="proposal-table-wrapper">
            <table class="proposal-table">
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Client</th>
                        <th>Proposed Amount</th>
                        <th>Estimated Duration</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($proposals)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <h3>No proposals submitted yet</h3>
                                    <p>Your submitted proposals will appear here.</p>
                                    <a href="../projects/browse.php">Explore Available Projects</a>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($proposals as $proposal): ?>
                            <tr>
                                <td><?= e($proposal["project_title"]) ?></td>

                                <td>
                                    <?= e($proposal["organization_name"] ?: $proposal["client_name"]) ?>
                                </td>

                                <td>
                                    <?= number_format((float) $proposal["proposed_amount"], 2) ?>
                                </td>

                                <td><?= e($proposal["estimated_duration"]) ?></td>

                                <td>
                                    <span class="proposal-status status-<?= e($proposal["proposal_status"]) ?>">
                                        <?= e($proposal["proposal_status"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <a class="proposal-view-link"
                                       href="my_proposals.php?proposal_id=<?= (int) $proposal["proposal_id"] ?>">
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

    <?php if ($selectedProposal): ?>
        <section class="institution-section">

            <div class="section-heading">
                <div>
                    <h2>Proposal Information</h2>
                    <p>Details of your selected proposal.</p>
                </div>
            </div>

            <article class="proposal-details">

                <h3>Project Details</h3>

                <p>
                    <strong>Project Title:</strong>
                    <?= e($selectedProposal["project_title"]) ?>
                </p>

                <p>
                    <strong>Client:</strong>
                    <?= e($selectedProposal["organization_name"] ?: $selectedProposal["client_name"]) ?>
                </p>

                <p>
                    <strong>Project Description:</strong>
                    <?= nl2br(e($selectedProposal["project_description"])) ?>
                </p>

                <p>
                    <strong>Project Budget:</strong>
                    <?= number_format((float) $selectedProposal["budget_min"], 2) ?>
                    -
                    <?= number_format((float) $selectedProposal["budget_max"], 2) ?>
                </p>

                <p>
                    <strong>Project Deadline:</strong>
                    <?= e($selectedProposal["deadline"] ?: "Not specified") ?>
                </p>

                <h3>Your Proposal</h3>

                <p>
                    <strong>Proposed Amount:</strong>
                    <?= number_format((float) $selectedProposal["proposed_amount"], 2) ?>
                </p>

                <p>
                    <strong>Estimated Duration:</strong>
                    <?= e($selectedProposal["estimated_duration"]) ?>
                </p>

                <p>
                    <strong>Submitted Date:</strong>
                    <?= e($selectedProposal["submitted_at"]) ?>
                </p>

                <p>
                    <strong>Proposal Status:</strong>
                    <span class="proposal-status status-<?= e($selectedProposal["proposal_status"]) ?>">
                        <?= e($selectedProposal["proposal_status"]) ?>
                    </span>
                </p>

                <h3>Cover Letter</h3>

                <p><?= nl2br(e($selectedProposal["cover_letter"])) ?></p>

            </article>

        </section>
    <?php endif; ?>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

</body>
</html>
