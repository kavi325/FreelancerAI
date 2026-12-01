
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

$adminName = $_SESSION["full_name"] ?? "Administrator";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];
$message = "";
$messageType = "success";

$allowedStatuses = ["pending", "completed", "failed", "refunded"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($csrfToken, $_POST["csrf_token"] ?? "")) {
        $message = "Invalid request. Please try again.";
        $messageType = "error";
    } else {
        $paymentId = filter_input(INPUT_POST, "payment_id", FILTER_VALIDATE_INT);
        $newStatus = $_POST["payment_status"] ?? "";

        if (!$paymentId || !in_array($newStatus, $allowedStatuses, true)) {
            $message = "Invalid payment information.";
            $messageType = "error";
        } else {
            try {
                if ($newStatus === "completed") {
                    $stmt = $pdo->prepare("
                        UPDATE PAYMENT
                        SET payment_status = ?,
                            payment_date = COALESCE(payment_date, NOW())
                        WHERE payment_id = ?
                    ");
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE PAYMENT
                        SET payment_status = ?
                        WHERE payment_id = ?
                    ");
                }

                $stmt->execute([$newStatus, $paymentId]);

                $message = "Payment status updated successfully.";
            } catch (PDOException $e) {
                $message = "Unable to update the payment.";
                $messageType = "error";
            }
        }
    }
}

$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "";

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

$searchCondition = "";
$params = [];

if ($search !== "") {
    $searchCondition = "
        AND (
            CAST(pay.payment_id AS CHAR) LIKE ?
            OR COALESCE(pay.transaction_reference, '') LIKE ?
            OR client_user.full_name LIKE ?
            OR freelancer_user.full_name LIKE ?
            OR project.project_title LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";
    $params = array_fill(0, 5, $searchValue);
}

$statusCondition = "";

if ($statusFilter !== "") {
    $statusCondition = " AND pay.payment_status = ?";
    $params[] = $statusFilter;
}

$baseQuery = "
    FROM PAYMENT pay
    INNER JOIN ASSIGNMENT assignment
        ON pay.assignment_id = assignment.assignment_id
    INNER JOIN PROPOSAL proposal
        ON assignment.proposal_id = proposal.proposal_id
    INNER JOIN PROJECT project
        ON proposal.project_id = project.project_id
    INNER JOIN FREELANCER freelancer
        ON proposal.user_id = freelancer.user_id
    INNER JOIN `USER` freelancer_user
        ON freelancer.user_id = freelancer_user.user_id
    INNER JOIN USER_PROJECT user_project
        ON project.project_id = user_project.project_id
    INNER JOIN CLIENT client
        ON user_project.user_id = client.user_id
    INNER JOIN `USER` client_user
        ON client.user_id = client_user.user_id
    WHERE 1 = 1
    $searchCondition
    $statusCondition
";

$stats = [
    "total_payments" => 0,
    "completed_payments" => 0,
    "pending_payments" => 0,
    "failed_payments" => 0,
    "total_value" => 0
];

$payments = [];
$totalRecords = 0;
$totalPages = 1;
$currentPage = 1;
$limit = 10;

try {
    $statsStmt = $pdo->query("
        SELECT
            COUNT(*) AS total_payments,
            SUM(CASE WHEN payment_status = 'completed' THEN 1 ELSE 0 END) AS completed_payments,
            SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) AS pending_payments,
            SUM(CASE WHEN payment_status = 'failed' THEN 1 ELSE 0 END) AS failed_payments,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN amount ELSE 0 END), 0) AS total_value
        FROM PAYMENT
    ");

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        $baseQuery
    ");

    $countStmt->execute($params);
    $totalRecords = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRecords / $limit));
    $currentPage = max(1, min((int) ($_GET["page"] ?? 1), $totalPages));
    $offset = ($currentPage - 1) * $limit;

    $listQuery = "
        SELECT
            pay.payment_id,
            pay.assignment_id,
            pay.amount,
            pay.payment_date,
            pay.payment_method,
            pay.payment_status,
            pay.transaction_reference,
            project.project_title,
            freelancer_user.full_name AS freelancer_name,
            client_user.full_name AS client_name
        $baseQuery
        ORDER BY pay.payment_id DESC
        LIMIT $limit OFFSET $offset
    ";

    $listStmt = $pdo->prepare($listQuery);
    $listStmt->execute($params);
    $payments = $listStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Unable to load payment information. Please check the database.";
    $messageType = "error";
}

function paymentEscape($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

function paymentStatusClass($status) {
    switch ($status) {
        case "completed":
            return "completed";
        case "pending":
            return "pending";
        case "failed":
            return "failed";
        case "refunded":
            return "refunded";
        default:
            return "pending";
    }
}

function paymentMethodLabel($method) {
    switch ($method) {
        case "bank_transfer":
            return "Bank Transfer";
        case "credit_card":
            return "Credit Card";
        case "paypal":
            return "PayPal";
        default:
            return ucfirst(str_replace("_", " ", $method));
    }
}

$paginationQuery = $_GET;
unset($paginationQuery["page"]);
$paginationUrl = http_build_query($paginationQuery);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments Management | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .page-heading h2 {
            font-size: 24px;
            color: var(--deep-twilight);
            margin: 0 0 6px;
        }

        .page-heading p {
            color: var(--text-muted);
            font-size: 14px;
            margin: 0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 25px;
        }

        .payment-stat-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
        }

        .payment-stat-card .stat-label {
            color: var(--text-muted);
            font-size: 13px;
            margin-bottom: 12px;
        }

        .payment-stat-card .stat-value {
            font-size: 25px;
            font-weight: 700;
            color: var(--deep-twilight);
        }

        .payment-stat-card .stat-note {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 7px;
        }

        .payment-stat-card.total-value {
            background: linear-gradient(135deg, #023E8A, #0077B6);
        }

        .payment-stat-card.total-value .stat-label,
        .payment-stat-card.total-value .stat-value,
        .payment-stat-card.total-value .stat-note {
            color: white;
        }

        .payment-content-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 22px;
        }

        .payment-content-heading {
            margin-bottom: 20px;
        }

        .payment-content-heading h2 {
            color: var(--deep-twilight);
            font-size: 18px;
            margin: 0 0 5px;
        }

        .payment-content-heading p {
            color: var(--text-muted);
            font-size: 13px;
            margin: 0;
        }

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }

        .filter-bar input,
        .filter-bar select {
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 11px 13px;
            font-size: 13px;
            background: white;
            color: var(--text);
        }

        .filter-bar input {
            flex: 1;
            min-width: 200px;
        }

        .filter-bar select {
            min-width: 160px;
        }

        .filter-btn {
            border: none;
            background: var(--bright-teal-blue);
            color: white;
            padding: 11px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
        }

        .reset-btn {
            display: inline-flex;
            align-items: center;
            text-decoration: none;
            padding: 11px 15px;
            border-radius: 8px;
            color: var(--text-muted);
            background: #F1F5F9;
            font-size: 13px;
        }

        .payment-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .payments-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
        }

        .payments-table th {
            text-align: left;
            padding: 14px 12px;
            background: #F5F8FA;
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .payments-table td {
            padding: 15px 12px;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
            color: var(--text);
            vertical-align: middle;
        }

        .payment-id {
            font-weight: 700;
            color: var(--bright-teal-blue);
        }

        .person-name {
            font-weight: 600;
            color: var(--deep-twilight);
        }

        .secondary-text {
            display: block;
            color: var(--text-muted);
            font-size: 11px;
            margin-top: 4px;
        }

        .payment-amount {
            font-weight: 700;
            white-space: nowrap;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .status-badge.completed {
            background: #DCFCE7;
            color: #15803D;
        }

        .status-badge.pending {
            background: #FEF3C7;
            color: #B45309;
        }

        .status-badge.failed {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .status-badge.refunded {
            background: #EDE9FE;
            color: #6D28D9;
        }

        .status-form {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .status-form select {
            padding: 7px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 11px;
            background: white;
        }

        .update-btn {
            border: none;
            background: var(--bright-teal-blue);
            color: white;
            padding: 8px 10px;
            border-radius: 6px;
            font-size: 11px;
            cursor: pointer;
        }

        .message {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .message.success {
            background: #DCFCE7;
            color: #166534;
        }

        .message.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .empty-state {
            text-align: center;
            padding: 45px 15px;
            color: var(--text-muted);
        }

        .empty-state h3 {
            color: var(--deep-twilight);
            margin-bottom: 8px;
        }

        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .pagination-info {
            color: var(--text-muted);
            font-size: 12px;
        }

        .pagination-links {
            display: flex;
            gap: 6px;
        }

        .pagination-links a,
        .pagination-links span {
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
            color: var(--text);
        }

        .pagination-links .current {
            background: var(--bright-teal-blue);
            border-color: var(--bright-teal-blue);
            color: white;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .payment-content-card {
                padding: 14px;
            }

            .page-heading h2 {
                font-size: 21px;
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
                <span>▦</span> Dashboard
            </a>

            <a href="users.php" class="sidebar-link">
                <span>♙</span> All Users
            </a>

            <a href="freelancers.php" class="sidebar-link">
                <span>♧</span> Freelancers
            </a>

            <a href="clients.php" class="sidebar-link">
                <span>♧</span> Clients
            </a>

            <a href="projects.php" class="sidebar-link">
                <span>▣</span> Projects
            </a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>

            <a href="management.php" class="sidebar-link">
                <span>♙</span> Management
            </a>

            <a href="administrators.php" class="sidebar-link">
                <span>♜</span> Super Admins
            </a>

            <a href="services.php" class="sidebar-link">
                <span>✧</span> AI Services
            </a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">FINANCIAL CONTROL</span>

            <a href="payments.php" class="sidebar-link active">
                <span>▤</span> Payments
            </a>

            <a href="reviews.php" class="sidebar-link">
                <span>☆</span> Reviews
            </a>

            <a href="system_settings.php" class="sidebar-link">
                <span>⚙</span> System Settings
            </a>
        </div>

        <div class="sidebar-bottom">
            <div class="admin-profile">
                <div class="profile-avatar">
                    <?= strtoupper(substr($adminName, 0, 1)) ?>
                </div>
                <div>
                    <strong><?= paymentEscape($adminName) ?></strong>
                    <small>Super Administrator</small>
                </div>
            </div>

            <a href="../auth/logout.php" class="logout-link">↪ Sign Out</a>
        </div>

    </aside>

    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <span class="breadcrumb">Administration / Financial Control</span>
                <h1>Payments</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status">
                    <span></span> System Administrator
                </span>

                <div class="topbar-avatar">
                    <?= strtoupper(substr($adminName, 0, 1)) ?>
                </div>
            </div>
        </header>

        <section class="page-heading">
            <div>
                <h2>Payments Management</h2>
                <p>Monitor and manage platform payment transactions.</p>
            </div>
        </section>

        <?php if ($message !== ""): ?>
            <div class="message <?= paymentEscape($messageType) ?>">
                <?= paymentEscape($message) ?>
            </div>
        <?php endif; ?>

        <section class="stats-grid">

            <div class="payment-stat-card">
                <div class="stat-label">Total Payments</div>
                <div class="stat-value">
                    <?= number_format((int) $stats["total_payments"]) ?>
                </div>
                <div class="stat-note">All recorded transactions</div>
            </div>

            <div class="payment-stat-card">
                <div class="stat-label">Completed Payments</div>
                <div class="stat-value">
                    <?= number_format((int) $stats["completed_payments"]) ?>
                </div>
                <div class="stat-note">Successfully completed</div>
            </div>

            <div class="payment-stat-card">
                <div class="stat-label">Pending Payments</div>
                <div class="stat-value">
                    <?= number_format((int) $stats["pending_payments"]) ?>
                </div>
                <div class="stat-note">Awaiting completion</div>
            </div>

            <div class="payment-stat-card total-value">
                <div class="stat-label">Completed Payment Value</div>
                <div class="stat-value">
                    <?= number_format((float) $stats["total_value"], 2) ?>
                </div>
                <div class="stat-note">Total value of completed payments</div>
            </div>

        </section>

        <section class="payment-content-card">

            <div class="payment-content-heading">
                <h2>All Transactions</h2>
                <p>View payment details and manage transaction statuses.</p>
            </div>

            <form method="GET" class="filter-bar">

                <input
                    type="text"
                    name="search"
                    placeholder="Search payment, transaction, client or freelancer..."
                    value="<?= paymentEscape($search) ?>"
                >

                <select name="status">
                    <option value="">All Payment Statuses</option>
                    <option value="pending" <?= $statusFilter === "pending" ? "selected" : "" ?>>Pending</option>
                    <option value="completed" <?= $statusFilter === "completed" ? "selected" : "" ?>>Completed</option>
                    <option value="failed" <?= $statusFilter === "failed" ? "selected" : "" ?>>Failed</option>
                    <option value="refunded" <?= $statusFilter === "refunded" ? "selected" : "" ?>>Refunded</option>
                </select>

                <button type="submit" class="filter-btn">Search</button>
                <a href="payments.php" class="reset-btn">Reset</a>

            </form>

            <div class="payment-table-wrapper">

                <table class="payments-table">

                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Project</th>
                            <th>Client</th>
                            <th>Freelancer</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($payments)): ?>

                        <?php foreach ($payments as $payment): ?>

                            <tr>
                                <td>
                                    <span class="payment-id">
                                        #<?= (int) $payment["payment_id"] ?>
                                    </span>
                                    <span class="secondary-text">
                                        Assignment #<?= (int) $payment["assignment_id"] ?>
                                    </span>
                                </td>

                                <td>
                                    <?= paymentEscape($payment["project_title"]) ?>
                                    <span class="secondary-text">
                                        <?= paymentEscape($payment["transaction_reference"] ?? "No transaction reference") ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="person-name">
                                        <?= paymentEscape($payment["client_name"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="person-name">
                                        <?= paymentEscape($payment["freelancer_name"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="payment-amount">
                                        <?= number_format((float) $payment["amount"], 2) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= paymentEscape(paymentMethodLabel($payment["payment_method"])) ?>
                                </td>

                                <td>
                                    <?php if ($payment["payment_date"]): ?>
                                        <?= paymentEscape(date("d M Y", strtotime($payment["payment_date"]))) ?>
                                    <?php else: ?>
                                        Not recorded
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="status-badge <?= paymentStatusClass($payment["payment_status"]) ?>">
                                        <?= paymentEscape($payment["payment_status"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <form method="POST" class="status-form">
                                        <input type="hidden" name="csrf_token" value="<?= paymentEscape($csrfToken) ?>">
                                        <input type="hidden" name="payment_id" value="<?= (int) $payment["payment_id"] ?>">

                                        <select name="payment_status">
                                            <?php foreach ($allowedStatuses as $status): ?>
                                                <option value="<?= paymentEscape($status) ?>"
                                                    <?= $payment["payment_status"] === $status ? "selected" : "" ?>>
                                                    <?= paymentEscape(ucfirst($status)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button type="submit" class="update-btn">Save</button>
                                    </form>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <h3>No payments found</h3>
                                    <p>There are no payment records matching your search.</p>
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="pagination">

                <div class="pagination-info">
                    Showing <?= count($payments) ?> of <?= $totalRecords ?> payment records
                </div>

                <div class="pagination-links">

                    <?php if ($currentPage > 1): ?>
                        <a href="?<?= paymentEscape($paginationUrl) ?><?= $paginationUrl !== "" ? "&" : "" ?>page=<?= $currentPage - 1 ?>">Previous</a>
                    <?php endif; ?>

                    <span class="current">
                        <?= $currentPage ?> / <?= $totalPages ?>
                    </span>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="?<?= paymentEscape($paginationUrl) ?><?= $paginationUrl !== "" ? "&" : "" ?>page=<?= $currentPage + 1 ?>">Next</a>
                    <?php endif; ?>

                </div>

            </div>

        </section>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>Platform Control Centre</span>
        </footer>

    </main>

</div>

</body>
</html>
