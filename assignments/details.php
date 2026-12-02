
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

$assignmentId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$assignmentId || $assignmentId <= 0) {
    header("Location: my_assignments.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        a.assignment_id,
        a.agreed_amount,
        a.assigned_at,
        a.assignment_status,
        a.start_date,
        a.completion_date,

        pr.proposal_id,
        pr.proposed_amount,
        pr.estimated_duration,
        pr.cover_letter,

        p.project_id,
        p.project_title,
        p.project_description,
        p.budget_min,
        p.budget_max,
        p.deadline,
        p.project_status,

        u.full_name AS freelancer_name,
        u.email AS freelancer_email,

        f.professional_title,
        f.biography,
        f.experience_years,
        f.hourly_rate,
        f.country,
        f.availability_status,

        (
            SELECT COALESCE(SUM(pay.amount), 0)
            FROM PAYMENT pay
            WHERE pay.assignment_id = a.assignment_id
            AND pay.payment_status = 'completed'
        ) AS paid_amount,

        (
            SELECT COUNT(*)
            FROM PAYMENT pay
            WHERE pay.assignment_id = a.assignment_id
        ) AS payment_count

    FROM ASSIGNMENT a

    INNER JOIN PROPOSAL pr
        ON a.proposal_id = pr.proposal_id

    INNER JOIN PROJECT p
        ON pr.project_id = p.project_id

    INNER JOIN USER_PROJECT up
        ON p.project_id = up.project_id

    INNER JOIN FREELANCER f
        ON pr.user_id = f.user_id

    INNER JOIN `USER` u
        ON f.user_id = u.user_id

    WHERE a.assignment_id = ?
    AND up.user_id = ?
");

$stmt->execute([$assignmentId, $userId]);
$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    http_response_code(404);
    exit("Assignment not found or you do not have permission to view it.");
}

$stmt = $pdo->prepare("
    SELECT
        payment_id,
        amount,
        payment_date,
        payment_method,
        payment_status,
        transaction_reference
    FROM PAYMENT
    WHERE assignment_id = ?
    ORDER BY payment_id DESC
");

$stmt->execute([$assignmentId]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$agreedAmount = (float) $assignment["agreed_amount"];
$paidAmount = (float) $assignment["paid_amount"];
$remainingAmount = max(0, $agreedAmount - $paidAmount);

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

function formatDate($date)
{
    return $date ? date("d F Y", strtotime($date)) : "Not specified";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assignment Details | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .details-page {
            padding-bottom: 55px;
        }

        .back-link {
            display: inline-block;
            margin: 25px 0 15px;
            color: #0077B6;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .details-hero {
            background: #CAF0F8;
            border: 1px solid #ADE8F4;
            border-radius: 10px;
            padding: 35px 40px;
            margin-bottom: 25px;
        }

        .details-hero .eyebrow {
            color: #0077B6;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .details-hero h1 {
            color: #03045E;
            font-size: 31px;
            margin: 12px 0;
        }

        .details-hero p {
            color: #718096;
            margin: 0;
        }

        .status-badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: capitalize;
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

        .details-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(260px, 0.8fr);
            gap: 22px;
            align-items: start;
        }

        .details-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 11px;
            padding: 25px;
            margin-bottom: 22px;
        }

        .details-panel h2 {
            color: #03045E;
            font-size: 19px;
            margin: 0 0 20px;
        }

        .details-panel h3 {
            color: #023E8A;
            font-size: 15px;
            margin: 20px 0 10px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding: 13px 0;
            border-bottom: 1px solid #EDF1F5;
            font-size: 13px;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            color: #718096;
        }

        .detail-value {
            color: #263445;
            font-weight: 600;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .description-text {
            color: #526174;
            font-size: 14px;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .freelancer-card {
            text-align: center;
        }

        .freelancer-avatar {
            width: 75px;
            height: 75px;
            margin: 0 auto 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 50%;
            background: #0077B6;
            color: #FFFFFF;
            font-size: 30px;
            font-weight: 700;
        }

        .freelancer-card h2 {
            margin-bottom: 7px;
        }

        .freelancer-card .professional-title {
            color: #0077B6;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .freelancer-card .freelancer-email {
            color: #718096;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .payment-summary {
            background: #F5F8FA;
            border-radius: 9px;
            padding: 16px;
            margin-bottom: 12px;
        }

        .payment-summary span {
            display: block;
            color: #718096;
            font-size: 12px;
            margin-bottom: 6px;
        }

        .payment-summary strong {
            color: #03045E;
            font-size: 21px;
        }

        .payment-table-wrapper {
            overflow-x: auto;
        }

        .payment-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 500px;
        }

        .payment-table th {
            text-align: left;
            background: #F5F8FA;
            color: #475569;
            padding: 12px;
            font-size: 12px;
        }

        .payment-table td {
            padding: 13px 12px;
            border-bottom: 1px solid #E2E8F0;
            color: #263445;
            font-size: 12px;
        }

        .empty-payments {
            color: #718096;
            font-size: 13px;
            padding: 15px 0;
        }

        @media (max-width: 800px) {
            .details-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 550px) {
            .details-hero {
                padding: 25px 20px;
            }

            .details-hero h1 {
                font-size: 25px;
            }

            .details-panel {
                padding: 18px;
            }

            .detail-row {
                flex-direction: column;
                gap: 5px;
            }

            .detail-value {
                text-align: left;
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

<main class="container details-page">

    <a href="my_assignments.php" class="back-link">← Back to My Assignments</a>

    <section class="details-hero">
        <span class="eyebrow">ASSIGNMENT #<?= (int) $assignment["assignment_id"] ?></span>

        <h1><?= e($assignment["project_title"]) ?></h1>

        <p>
            Assigned on <?= e(formatDate($assignment["assigned_at"])) ?>
        </p>

        <div style="margin-top: 18px;">
            <span class="status-badge <?= e(statusClass($assignment["assignment_status"])) ?>">
                <?= e(str_replace("_", " ", $assignment["assignment_status"])) ?>
            </span>
        </div>
    </section>

    <div class="details-layout">

        <div>

            <section class="details-panel">

                <h2>Project Details</h2>

                <div class="detail-row">
                    <span class="detail-label">Project Title</span>
                    <span class="detail-value"><?= e($assignment["project_title"]) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Project Status</span>
                    <span class="detail-value"><?= e(str_replace("_", " ", $assignment["project_status"])) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Project Budget</span>
                    <span class="detail-value">
                        <?= number_format((float) $assignment["budget_min"], 2) ?>
                        –
                        <?= number_format((float) $assignment["budget_max"], 2) ?>
                    </span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Agreed Amount</span>
                    <span class="detail-value"><?= number_format($agreedAmount, 2) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Original Proposed Amount</span>
                    <span class="detail-value"><?= number_format((float) $assignment["proposed_amount"], 2) ?></span>
                </div>

                <h3>Project Description</h3>

                <div class="description-text"><?= e($assignment["project_description"]) ?></div>

            </section>

            <section class="details-panel">

                <h2>Assignment Timeline</h2>

                <div class="detail-row">
                    <span class="detail-label">Assignment Created</span>
                    <span class="detail-value"><?= e(formatDate($assignment["assigned_at"])) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Start Date</span>
                    <span class="detail-value"><?= e(formatDate($assignment["start_date"])) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Project Deadline</span>
                    <span class="detail-value"><?= e(formatDate($assignment["deadline"])) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Completion Date</span>
                    <span class="detail-value"><?= e(formatDate($assignment["completion_date"])) ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Estimated Duration</span>
                    <span class="detail-value"><?= e($assignment["estimated_duration"] ?: "Not specified") ?></span>
                </div>

            </section>

            <section class="details-panel">

                <h2>Payment Information</h2>

                <div class="payment-summary">
                    <span>Agreed Assignment Amount</span>
                    <strong><?= number_format($agreedAmount, 2) ?></strong>
                </div>

                <div class="payment-summary">
                    <span>Total Completed Payments</span>
                    <strong><?= number_format($paidAmount, 2) ?></strong>
                </div>

                <div class="payment-summary">
                    <span>Remaining Against Agreed Amount</span>
                    <strong><?= number_format($remainingAmount, 2) ?></strong>
                </div>

                <h3>Payment History</h3>

                <?php if (!empty($payments)): ?>

                    <div class="payment-table-wrapper">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>Payment ID</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <td><?= (int) $payment["payment_id"] ?></td>
                                        <td><?= number_format((float) $payment["amount"], 2) ?></td>
                                        <td><?= e(str_replace("_", " ", $payment["payment_method"])) ?></td>
                                        <td><?= e(ucfirst($payment["payment_status"])) ?></td>
                                        <td><?= e(formatDate($payment["payment_date"])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php else: ?>

                    <p class="empty-payments">No payment records have been added for this assignment.</p>

                <?php endif; ?>

            </section>

        </div>

        <aside>

            <section class="details-panel freelancer-card">

                <div class="freelancer-avatar">
                    <?= e(strtoupper(substr($assignment["freelancer_name"], 0, 1))) ?>
                </div>

                <h2><?= e($assignment["freelancer_name"]) ?></h2>

                <p class="professional-title">
                    <?= e($assignment["professional_title"] ?: "AI Freelancer") ?>
                </p>

                <p class="freelancer-email">
                    <?= e($assignment["freelancer_email"]) ?>
                </p>

                <h3>Freelancer Information</h3>

                <div class="detail-row">
                    <span class="detail-label">Country</span>
                    <span class="detail-value"><?= e($assignment["country"] ?: "Not specified") ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Experience</span>
                    <span class="detail-value">
                        <?= (int) $assignment["experience_years"] ?> years
                    </span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Availability</span>
                    <span class="detail-value"><?= e($assignment["availability_status"] ?: "Not specified") ?></span>
                </div>

                <?php if (!empty($assignment["biography"])): ?>
                    <h3>About the Freelancer</h3>
                    <p class="description-text"><?= e($assignment["biography"]) ?></p>
                <?php endif; ?>

            </section>

            <section class="details-panel">

                <h2>Assignment Summary</h2>

                <div class="detail-row">
                    <span class="detail-label">Assignment ID</span>
                    <span class="detail-value">#<?= (int) $assignment["assignment_id"] ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Proposal ID</span>
                    <span class="detail-value">#<?= (int) $assignment["proposal_id"] ?></span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Payment Records</span>
                    <span class="detail-value"><?= (int) $assignment["payment_count"] ?></span>
                </div>

            </section>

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
