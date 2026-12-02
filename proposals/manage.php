
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "client") {
    header("Location: ../auth/login.php");
    exit;
}

$clientId = (int) $_SESSION["user_id"];
$errors = [];
$success = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $proposalId = filter_input(INPUT_POST, "proposal_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $errors[] = "Invalid request. Please try again.";
    } elseif (!$proposalId || !in_array($action, ["accept", "reject"], true)) {
        $errors[] = "Invalid proposal action.";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT p.proposal_id, p.proposed_amount, p.proposal_status,
                       p.project_id, up.user_id AS client_id
                FROM PROPOSAL p
                INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
                WHERE p.proposal_id = ?
                FOR UPDATE
            ");
            $stmt->execute([$proposalId]);
            $proposal = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$proposal || (int) $proposal["client_id"] !== $clientId) {
                throw new Exception("You do not have permission to manage this proposal.");
            }

            if ($proposal["proposal_status"] !== "pending") {
                throw new Exception("This proposal has already been processed.");
            }

            if ($action === "accept") {
                $stmt = $pdo->prepare("
                    SELECT assignment_id
                    FROM ASSIGNMENT
                    WHERE proposal_id = ?
                ");
                $stmt->execute([$proposalId]);

                if ($stmt->fetch()) {
                    throw new Exception("An assignment already exists for this proposal.");
                }

                $stmt = $pdo->prepare("
                    INSERT INTO ASSIGNMENT (proposal_id, agreed_amount, assigned_at)
                    VALUES (?, ?, NOW())
                ");
                $stmt->execute([
                    $proposalId,
                    $proposal["proposed_amount"]
                ]);

                $stmt = $pdo->prepare("
                    UPDATE PROPOSAL
                    SET proposal_status = 'accepted'
                    WHERE proposal_id = ?
                ");
                $stmt->execute([$proposalId]);

                $stmt = $pdo->prepare("
                    UPDATE PROPOSAL
                    SET proposal_status = 'rejected'
                    WHERE project_id = ?
                    AND proposal_id != ?
                    AND proposal_status = 'pending'
                ");
                $stmt->execute([
                    $proposal["project_id"],
                    $proposalId
                ]);

                $success = "Proposal accepted successfully. The other pending proposals for this project have been rejected.";
            } else {
                $stmt = $pdo->prepare("
                    UPDATE PROPOSAL
                    SET proposal_status = 'rejected'
                    WHERE proposal_id = ?
                ");
                $stmt->execute([$proposalId]);

                $success = "Proposal rejected successfully.";
            }

            $pdo->commit();
        } catch (Exception $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $exception->getMessage();
        }
    }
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
        pr.project_status,
        u.user_id AS freelancer_id,
        u.full_name AS freelancer_name,
        f.professional_title,
        f.experience_years,
        f.hourly_rate,
        f.country,
        GROUP_CONCAT(DISTINCT s.skill_name SEPARATOR ', ') AS skills
    FROM PROPOSAL p
    INNER JOIN PROJECT pr ON pr.project_id = p.project_id
    INNER JOIN USER_PROJECT up ON up.project_id = pr.project_id
    INNER JOIN USER u ON u.user_id = p.user_id
    LEFT JOIN FREELANCER f ON f.user_id = u.user_id
    LEFT JOIN FREELANCER_SKILL fs ON fs.user_id = u.user_id
    LEFT JOIN AI_SKILL s ON s.skill_id = fs.skill_id
    WHERE up.user_id = ?
    GROUP BY
        p.proposal_id,
        p.project_id,
        p.proposed_amount,
        p.estimated_duration,
        p.cover_letter,
        p.proposal_status,
        p.submitted_at,
        pr.project_title,
        pr.project_status,
        u.user_id,
        u.full_name,
        f.professional_title,
        f.experience_years,
        f.hourly_rate,
        f.country
    ORDER BY p.submitted_at DESC
");
$stmt->execute([$clientId]);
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
    <title>Manage Proposals | FreelancerAI</title>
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

        .proposal-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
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

        .proposal-table-wrapper {
            overflow-x: auto;
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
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

        .proposal-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .proposal-actions form {
            margin: 0;
        }

        .proposal-actions button {
            border: 0;
            cursor: pointer;
        }

        .btn-reject {
            background: #FDE2E2;
            color: #B42318;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 600;
        }

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin: 20px 0;
        }

        .message-success {
            background: #DDF7E8;
            color: #167443;
        }

        .message-error {
            background: #FDE2E2;
            color: #B42318;
        }

        .empty-state {
            text-align: center;
            padding: 35px 15px;
            color: #718096;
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
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="../client/profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation" aria-label="Client navigation">
    <div class="container nav-content">
        <a href="../client/dashboard.php">Dashboard</a>
        <a href="../projects/my_projects.php">My Projects</a>
        <a href="../projects/create.php">Create Project</a>
        <a href="manage.php" class="active">Proposals</a>
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="../client/profile.php">My Profile</a>
    </div>
</nav>

<main class="container">

    <section class="hero">
        <div>
            <span class="eyebrow">PROPOSAL MANAGEMENT</span>
            <h1>Freelancer <span>Proposals</span></h1>
            <p>Review freelancer applications and choose the right professional for your projects.</p>
        </div>
    </section>

    <?php if ($success): ?>
        <div class="message message-success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="message message-error"><?= e($error) ?></div>
    <?php endforeach; ?>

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
                <h2>Received Proposals</h2>
                <p>Review the proposals submitted for your projects.</p>
            </div>
        </div>

        <div class="proposal-table-wrapper">
            <table class="proposal-table">
                <thead>
                    <tr>
                        <th>Freelancer</th>
                        <th>Project</th>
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
                                    <h3>No proposals yet</h3>
                                    <p>Proposals submitted for your projects will appear here.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($proposals as $proposal): ?>
                            <tr>
                                <td><?= e($proposal["freelancer_name"]) ?></td>
                                <td><?= e($proposal["project_title"]) ?></td>
                                <td><?= number_format((float) $proposal["proposed_amount"], 2) ?></td>
                                <td><?= e($proposal["estimated_duration"]) ?></td>
                                <td>
                                    <span class="proposal-status status-<?= e($proposal["proposal_status"]) ?>">
                                        <?= e($proposal["proposal_status"]) ?>
                                    </span>
                                </td>
                                <td>
                                    <a class="proposal-view-link" href="manage.php?proposal_id=<?= (int) $proposal["proposal_id"] ?>">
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
                    <p>Review the details of the selected freelancer proposal.</p>
                </div>
            </div>

            <article class="proposal-details">
                <h3>Freelancer Details</h3>
                <p><strong>Name:</strong> <?= e($selectedProposal["freelancer_name"]) ?></p>
                <p><strong>Professional Title:</strong> <?= e($selectedProposal["professional_title"] ?: "Not provided") ?></p>
                <p><strong>Skills:</strong> <?= e($selectedProposal["skills"] ?: "No skills listed") ?></p>
                <p><strong>Experience:</strong> <?= e($selectedProposal["experience_years"] ?? "Not provided") ?> years</p>
                <p><strong>Country:</strong> <?= e($selectedProposal["country"] ?: "Not provided") ?></p>

                <h3>Proposal Details</h3>
                <p><strong>Project:</strong> <?= e($selectedProposal["project_title"]) ?></p>
                <p><strong>Proposed Amount:</strong> <?= number_format((float) $selectedProposal["proposed_amount"], 2) ?></p>
                <p><strong>Estimated Duration:</strong> <?= e($selectedProposal["estimated_duration"]) ?></p>
                <p><strong>Submitted:</strong> <?= e($selectedProposal["submitted_at"]) ?></p>
                <p>
                    <strong>Status:</strong>
                    <span class="proposal-status status-<?= e($selectedProposal["proposal_status"]) ?>">
                        <?= e($selectedProposal["proposal_status"]) ?>
                    </span>
                </p>

                <h3>Cover Letter</h3>
                <p><?= nl2br(e($selectedProposal["cover_letter"])) ?></p>

                <?php if ($selectedProposal["proposal_status"] === "pending"): ?>
                    <div class="proposal-actions">
                        <form method="POST" onsubmit="return confirm('Are you sure you want to accept this proposal? Other pending proposals for this project will be rejected.');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                            <input type="hidden" name="proposal_id" value="<?= (int) $selectedProposal["proposal_id"] ?>">
                            <input type="hidden" name="action" value="accept">
                            <button type="submit" class="btn-primary">Accept Proposal</button>
                        </form>

                        <form method="POST" onsubmit="return confirm('Are you sure you want to reject this proposal?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                            <input type="hidden" name="proposal_id" value="<?= (int) $selectedProposal["proposal_id"] ?>">
                            <input type="hidden" name="action" value="reject">
                            <button type="submit" class="btn-reject">Reject Proposal</button>
                        </form>
                    </div>
                <?php endif; ?>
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
