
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

function paymentStatusClass($status)
{
    return match (strtolower($status)) {
        "completed" => "completed",
        "pending" => "pending",
        "failed" => "failed",
        "refunded" => "refunded",
        default => "default"
    };
}

$search = trim($_GET["search"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");

$allowedStatuses = ["completed", "pending", "failed", "refunded"];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

$where = ["up.user_id = ?"];
$params = [$userId];

if ($search !== "") {
    $where[] = "(
        p.project_title LIKE ?
        OR u.full_name LIKE ?
        OR pay.transaction_reference LIKE ?
        OR CAST(pay.payment_id AS CHAR) LIKE ?
    )";

    $term = "%" . $search . "%";

    array_push($params, $term, $term, $term, $term);
}

if ($statusFilter !== "") {
    $where[] = "pay.payment_status = ?";
    $params[] = $statusFilter;
}

$whereSql = implode(" AND ", $where);

$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'completed' THEN pay.amount ELSE 0 END), 0) AS completed_amount,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'pending' THEN pay.amount ELSE 0 END), 0) AS pending_amount,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_count,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'failed' THEN 1 ELSE 0 END), 0) AS failed_count,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'refunded' THEN 1 ELSE 0 END), 0) AS refunded_count
    FROM PAYMENT pay
    INNER JOIN ASSIGNMENT a ON pay.assignment_id = a.assignment_id
    INNER JOIN PROPOSAL pr ON a.proposal_id = pr.proposal_id
    INNER JOIN PROJECT p ON pr.project_id = p.project_id
    INNER JOIN USER_PROJECT up ON p.project_id = up.project_id
    WHERE up.user_id = ?
");

$summaryStmt->execute([$userId]);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

$sql = "
    SELECT
        pay.payment_id,
        pay.amount,
        pay.payment_date,
        pay.payment_method,
        pay.payment_status,
        pay.transaction_reference,
        a.assignment_id,
        p.project_title,
        u.full_name AS freelancer_name
    FROM PAYMENT pay
    INNER JOIN ASSIGNMENT a ON pay.assignment_id = a.assignment_id
    INNER JOIN PROPOSAL pr ON a.proposal_id = pr.proposal_id
    INNER JOIN PROJECT p ON pr.project_id = p.project_id
    INNER JOIN USER_PROJECT up ON p.project_id = up.project_id
    INNER JOIN `USER` u ON pr.user_id = u.user_id
    WHERE $whereSql
    ORDER BY pay.payment_id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalPayments = (int) $summary["total_payments"];
$completedAmount = (float) $summary["completed_amount"];
$pendingAmount = (float) $summary["pending_amount"];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment History | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .payment-page {
            padding-bottom: 55px;
        }

        .payment-hero {
            background: #CAF0F8;
            border: 1px solid #ADE8F4;
            padding: 38px 42px;
            margin: 30px 0;
        }

        .payment-hero .eyebrow {
            color: #0077B6;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .payment-hero h1 {
            color: #03045E;
            font-size: 34px;
            margin: 12px 0;
        }

        .payment-hero h1 span {
            color: #0077B6;
        }

        .payment-hero p {
            color: #718096;
            margin: 0;
        }

        .payment-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 20px;
        }

        .stat-card span {
            display: block;
            color: #718096;
            font-size: 13px;
        }

        .stat-card strong {
            display: block;
            color: #03045E;
            font-size: 24px;
            margin-top: 10px;
        }

        .stat-card small {
            display: block;
            color: #718096;
            font-size: 11px;
            margin-top: 5px;
        }

        .payment-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 25px;
        }

        .panel-heading {
            margin-bottom: 20px;
        }

        .panel-heading h2 {
            color: #03045E;
            font-size: 21px;
            margin: 0 0 7px;
        }

        .panel-heading p {
            color: #718096;
            font-size: 13px;
            margin: 0;
        }

        .filter-form {
            display: flex;
            gap: 12px;
            margin-bottom: 22px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px 13px;
            border: 1px solid #CBD5E0;
            border-radius: 7px;
            font-size: 13px;
            color: #263445;
            background: #FFFFFF;
        }

        .filter-form input {
            flex: 1;
            min-width: 180px;
        }

        .filter-form select {
            min-width: 150px;
        }

        .filter-button {
            background: #0077B6;
            color: #FFFFFF;
            border: none;
            padding: 11px 20px;
            border-radius: 7px;
            font-weight: 600;
            cursor: pointer;
        }

        .filter-button:hover {
            background: #023E8A;
        }

        .reset-button {
            display: inline-flex;
            align-items: center;
            padding: 11px 16px;
            background: #F1F5F9;
            color: #475569;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
        }

        .payment-table-wrapper {
            overflow-x: auto;
        }

        .payment-table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        .payment-table th {
            background: #F5F8FA;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
            text-align: left;
            padding: 15px 12px;
            white-space: nowrap;
        }

        .payment-table td {
            padding: 16px 12px;
            border-bottom: 1px solid #E2E8F0;
            color: #263445;
            font-size: 13px;
            vertical-align: middle;
        }

        .payment-table tr:last-child td {
            border-bottom: none;
        }

        .payment-id {
            color: #0077B6;
            font-weight: 700;
        }

        .project-name {
            color: #023E8A;
            font-weight: 600;
        }

        .freelancer-name {
            display: block;
            color: #263445;
            font-weight: 600;
        }

        .transaction-reference {
            color: #718096;
            font-size: 11px;
            overflow-wrap: anywhere;
        }

        .payment-amount {
            color: #03045E;
            font-weight: 700;
            white-space: nowrap;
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

        .status-badge.pending {
            background: #FEF3C7;
            color: #92400E;
        }

        .status-badge.failed {
            background: #FEE2E2;
            color: #B42318;
        }

        .status-badge.refunded {
            background: #EDE9FE;
            color: #6D28D9;
        }

        .status-badge.default {
            background: #F1F5F9;
            color: #475569;
        }

        .details-button {
            display: inline-block;
            background: #EAF8FC;
            color: #0077B6;
            text-decoration: none;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .details-button:hover {
            background: #CAF0F8;
        }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
        }

        .empty-state h3 {
            color: #03045E;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: #718096;
            font-size: 13px;
        }

        .empty-state a {
            display: inline-block;
            margin-top: 12px;
            color: #0077B6;
            font-weight: 600;
            text-decoration: none;
        }

        @media (max-width: 900px) {
            .payment-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            .payment-hero {
                padding: 28px 22px;
            }

            .payment-hero h1 {
                font-size: 28px;
            }

            .payment-panel {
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
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="history.php" class="active">Payments</a>
        <a href="../client/profile.php">My Profile</a>
    </div>
</nav>

<main class="container payment-page">

    <section class="payment-hero">
        <span class="eyebrow">FINANCIAL OVERVIEW</span>
        <h1>Payment <span>History</span></h1>
        <p>View and track payments associated with your freelancer assignments.</p>
    </section>

    <section class="payment-stats">

        <div class="stat-card">
            <span>Total Payments</span>
            <strong><?= $totalPayments ?></strong>
            <small>All recorded transactions</small>
        </div>

        <div class="stat-card">
            <span>Completed Payment Value</span>
            <strong><?= number_format($completedAmount, 2) ?></strong>
            <small><?= (int) $summary["completed_count"] ?> completed transactions</small>
        </div>

        <div class="stat-card">
            <span>Pending Payment Value</span>
            <strong><?= number_format($pendingAmount, 2) ?></strong>
            <small><?= (int) $summary["pending_count"] ?> pending transactions</small>
        </div>

        <div class="stat-card">
            <span>Failed / Refunded</span>
            <strong><?= (int) $summary["failed_count"] + (int) $summary["refunded_count"] ?></strong>
            <small>
                <?= (int) $summary["failed_count"] ?> failed,
                <?= (int) $summary["refunded_count"] ?> refunded
            </small>
        </div>

    </section>

    <section class="payment-panel">

        <div class="panel-heading">
            <h2>Transaction Records</h2>
            <p>Review your payment transactions and their current status.</p>
        </div>

        <form method="GET" action="history.php" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search project, freelancer or transaction..."
                value="<?= e($search) ?>"
            >

            <select name="status">
                <option value="">All Payment Statuses</option>
                <option value="completed" <?= $statusFilter === "completed" ? "selected" : "" ?>>Completed</option>
                <option value="pending" <?= $statusFilter === "pending" ? "selected" : "" ?>>Pending</option>
                <option value="failed" <?= $statusFilter === "failed" ? "selected" : "" ?>>Failed</option>
                <option value="refunded" <?= $statusFilter === "refunded" ? "selected" : "" ?>>Refunded</option>
            </select>

            <button type="submit" class="filter-button">Search</button>

            <a href="history.php" class="reset-button">Reset</a>

        </form>

        <?php if (!empty($payments)): ?>

            <div class="payment-table-wrapper">

                <table class="payment-table">

                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Project</th>
                            <th>Freelancer</th>
                            <th>Amount</th>
                            <th>Payment Method</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td>
                                    <span class="payment-id">
                                        #<?= (int) $payment["payment_id"] ?>
                                    </span>
                                    <br>
                                    <span class="transaction-reference">
                                        <?= e($payment["transaction_reference"] ?: "No reference") ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="project-name">
                                        <?= e($payment["project_title"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="freelancer-name">
                                        <?= e($payment["freelancer_name"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="payment-amount">
                                        <?= number_format((float) $payment["amount"], 2) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e(ucwords(str_replace("_", " ", $payment["payment_method"]))) ?>
                                </td>

                                <td>
                                    <?= $payment["payment_date"] ? e(date("d M Y", strtotime($payment["payment_date"]))) : "—" ?>
                                </td>

                                <td>
                                    <span class="status-badge <?= e(paymentStatusClass($payment["payment_status"])) ?>">
                                        <?= e($payment["payment_status"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="../assignments/details.php?id=<?= (int) $payment["assignment_id"] ?>"
                                        class="details-button"
                                    >
                                        View Assignment
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="empty-state">
                <h3>No Payment Records Found</h3>

                <?php if ($search !== "" || $statusFilter !== ""): ?>
                    <p>No transactions match your current search or filter.</p>
                    <a href="history.php">Clear Filters</a>
                <?php else: ?>
                    <p>Your payment transactions will appear here once payment records are created.</p>
                    <a href="../assignments/my_assignments.php">View My Assignments</a>
                <?php endif; ?>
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
