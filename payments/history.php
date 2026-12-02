
<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"] ?? "", ["client", "freelancer"], true)) {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$role = $_SESSION["role"];

function e($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

$userQuery = $pdo->prepare("
    SELECT full_name
    FROM USER
    WHERE user_id = ?
");
$userQuery->execute([$userId]);
$currentUser = $userQuery->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    header("Location: ../auth/login.php");
    exit;
}

$userName = $currentUser["full_name"];

if ($role === "client") {
    $historyQuery = $pdo->prepare("
        SELECT
            py.payment_id,
            py.amount,
            py.payment_date,
            py.payment_method,
            py.payment_status,
            py.transaction_reference,
            a.assignment_id,
            a.assignment_status,
            pr.project_title,
            freelancer.full_name AS other_party,
            'Freelancer' AS party_type
        FROM PAYMENT py
        INNER JOIN ASSIGNMENT a ON py.assignment_id = a.assignment_id
        INNER JOIN PROPOSAL p ON a.proposal_id = p.proposal_id
        INNER JOIN PROJECT pr ON p.project_id = pr.project_id
        INNER JOIN USER_PROJECT up ON up.project_id = pr.project_id
        INNER JOIN USER freelancer ON freelancer.user_id = p.user_id
        WHERE up.user_id = ?
        ORDER BY py.payment_date DESC, py.payment_id DESC
    ");
} else {
    $historyQuery = $pdo->prepare("
        SELECT
            py.payment_id,
            py.amount,
            py.payment_date,
            py.payment_method,
            py.payment_status,
            py.transaction_reference,
            a.assignment_id,
            a.assignment_status,
            pr.project_title,
            COALESCE(NULLIF(c.organization_name, ''), client_user.full_name) AS other_party,
            'Client' AS party_type
        FROM PAYMENT py
        INNER JOIN ASSIGNMENT a ON py.assignment_id = a.assignment_id
        INNER JOIN PROPOSAL p ON a.proposal_id = p.proposal_id
        INNER JOIN PROJECT pr ON p.project_id = pr.project_id
        INNER JOIN USER_PROJECT up ON up.project_id = pr.project_id
        INNER JOIN USER client_user ON client_user.user_id = up.user_id
        LEFT JOIN CLIENT c ON c.user_id = up.user_id
        WHERE p.user_id = ?
        ORDER BY py.payment_date DESC, py.payment_id DESC
    ");
}

$historyQuery->execute([$userId]);
$allPayments = $historyQuery->fetchAll(PDO::FETCH_ASSOC);

$totalPayments = count($allPayments);
$completedPayments = 0;
$pendingPayments = 0;
$failedPayments = 0;
$totalCompletedAmount = 0;

foreach ($allPayments as $payment) {
    if ($payment["payment_status"] === "completed") {
        $completedPayments++;
        $totalCompletedAmount += (float) $payment["amount"];
    } elseif ($payment["payment_status"] === "pending") {
        $pendingPayments++;
    } elseif ($payment["payment_status"] === "failed") {
        $failedPayments++;
    }
}

$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "all";

$allowedStatuses = ["all", "completed", "pending", "failed", "refunded"];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "all";
}

$payments = array_filter($allPayments, function ($payment) use ($search, $statusFilter) {
    $matchesStatus = $statusFilter === "all" || $payment["payment_status"] === $statusFilter;

    $searchText = strtolower(
        ($payment["project_title"] ?? "") . " " .
        ($payment["other_party"] ?? "") . " " .
        ($payment["transaction_reference"] ?? "") . " " .
        ($payment["payment_method"] ?? "")
    );

    $matchesSearch = $search === "" || str_contains($searchText, strtolower($search));

    return $matchesStatus && $matchesSearch;
});

$payments = array_values($payments);

$dashboardLink = $role === "client" ? "../client/dashboard.php" : "../freelancer/dashboard.php";
$assignmentsLink = $role === "client" ? "../client/my_assignments.php" : "../assignments/my_assignments.php";
$profileLink = $role === "client" ? "../client/profile.php" : "../freelancer/profile.php";
$paymentHeading = $role === "client" ? "Your Payment History" : "Your Earnings History";
$amountLabel = $role === "client" ? "Total Spent" : "Total Received";
$amountDescription = $role === "client" ? "Successfully paid" : "Successfully received";

function statusClass($status) {
    return match ($status) {
        "completed" => "status-completed",
        "pending" => "status-pending",
        "failed" => "status-failed",
        "refunded" => "status-refunded",
        default => "status-default"
    };
}

function statusLabel($status) {
    return ucfirst(str_replace("_", " ", $status));
}

function methodLabel($method) {
    return match ($method) {
        "bank_transfer" => "Bank Transfer",
        "credit_card" => "Credit Card",
        "paypal" => "PayPal",
        default => ucfirst(str_replace("_", " ", $method ?? "Unknown"))
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment History | FreelancerAI</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --deep-twilight: #03045E;
            --french-blue: #023E8A;
            --bright-blue: #0077B6;
            --blue-green: #0096C7;
            --turquoise: #00B4D8;
            --sky-aqua: #48CAE4;
            --light-cyan: #CAF0F8;
            --page-bg: #F5F8FA;
            --text: #263445;
            --muted: #718096;
            --border: #E5EDF2;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--page-bg);
            color: var(--text);
            min-height: 100vh;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        .site-header {
            background: #fff;
            border-bottom: 1px solid var(--border);
        }

        .header-inner {
            max-width: 1240px;
            margin: auto;
            padding: 17px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .brand {
            font-size: 25px;
            font-weight: 800;
            color: var(--deep-twilight);
            letter-spacing: -1px;
        }

        .brand span {
            color: var(--turquoise);
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 18px;
        }

        .header-link {
            color: var(--muted);
            font-size: 13px;
            font-weight: 600;
        }

        .header-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--light-cyan);
            color: var(--french-blue);
            display: grid;
            place-items: center;
            font-weight: 800;
        }

        .navigation {
            background: #fff;
        }

        .nav-inner {
            max-width: 1240px;
            margin: auto;
            padding: 0 28px;
            display: flex;
            gap: 30px;
            overflow-x: auto;
        }

        .nav-link {
            padding: 15px 2px;
            color: var(--muted);
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            border-bottom: 3px solid transparent;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--bright-blue);
            border-bottom-color: var(--turquoise);
        }

        .container {
            max-width: 1240px;
            margin: auto;
            padding: 35px 28px 60px;
        }

        .hero {
            position: relative;
            overflow: hidden;
            padding: 38px 42px;
            border-radius: 18px;
            background: linear-gradient(120deg, #03045E 0%, #023E8A 52%, #0077B6 100%);
            color: #fff;
            margin-bottom: 28px;
        }

        .hero::before {
            content: "";
            position: absolute;
            width: 270px;
            height: 270px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            right: 70px;
            top: -145px;
        }

        .hero::after {
            content: "";
            position: absolute;
            width: 190px;
            height: 190px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            right: -35px;
            bottom: -125px;
        }

        .hero-content {
            position: relative;
            z-index: 1;
        }

        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: rgba(255,255,255,.13);
            border: 1px solid rgba(255,255,255,.17);
            padding: 7px 12px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .5px;
            margin-bottom: 16px;
        }

        .hero h1 {
            font-size: 30px;
            letter-spacing: -.8px;
            margin-bottom: 10px;
        }

        .hero p {
            color: #DCEBFF;
            font-size: 14px;
            line-height: 1.7;
            max-width: 560px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 22px;
            box-shadow: 0 4px 15px rgba(20, 60, 90, .035);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 17px;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            font-size: 19px;
        }

        .icon-blue {
            background: #E8F4FF;
            color: #0077B6;
        }

        .icon-green {
            background: #E7F8EF;
            color: #15965B;
        }

        .icon-orange {
            background: #FFF4E5;
            color: #D97706;
        }

        .icon-purple {
            background: #F1ECFF;
            color: #7655C7;
        }

        .stat-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
        }

        .stat-value {
            font-size: 25px;
            font-weight: 800;
            color: var(--deep-twilight);
            letter-spacing: -.6px;
            margin-bottom: 6px;
            overflow-wrap: anywhere;
        }

        .stat-description {
            color: #91A0AF;
            font-size: 11px;
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 17px;
        }

        .section-heading h2 {
            font-size: 19px;
            color: var(--deep-twilight);
        }

        .section-heading p {
            color: var(--muted);
            font-size: 12px;
            margin-top: 5px;
        }

        .filter-panel {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 17px;
            display: flex;
            gap: 12px;
            margin-bottom: 18px;
        }

        .search-box {
            flex: 1;
            min-width: 150px;
        }

        .search-box input,
        .filter-panel select {
            width: 100%;
            height: 43px;
            border: 1px solid var(--border);
            border-radius: 9px;
            padding: 0 13px;
            font-family: inherit;
            font-size: 12px;
            color: var(--text);
            background: #fff;
            outline: none;
        }

        .search-box input:focus,
        .filter-panel select:focus {
            border-color: var(--sky-aqua);
            box-shadow: 0 0 0 3px rgba(72,202,228,.13);
        }

        .filter-panel select {
            width: 170px;
        }

        .filter-button {
            border: none;
            background: var(--french-blue);
            color: #fff;
            border-radius: 9px;
            padding: 0 22px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .filter-button:hover {
            background: var(--bright-blue);
        }

        .reset-link {
            display: flex;
            align-items: center;
            padding: 0 8px;
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
        }

        .payment-list {
            display: flex;
            flex-direction: column;
            gap: 13px;
        }

        .payment-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 22px 24px;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 20px;
            align-items: center;
            transition: .2s ease;
        }

        .payment-card:hover {
            border-color: #B8E6F2;
            box-shadow: 0 7px 22px rgba(20, 60, 90, .06);
            transform: translateY(-2px);
        }

        .payment-main {
            min-width: 0;
        }

        .payment-title-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }

        .payment-title-row h3 {
            font-size: 15px;
            color: var(--deep-twilight);
            overflow-wrap: anywhere;
        }

        .status {
            padding: 6px 10px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .3px;
        }

        .status-completed {
            background: #E7F8EF;
            color: #14834F;
        }

        .status-pending {
            background: #FFF4E5;
            color: #B76B0B;
        }

        .status-failed {
            background: #FDECEC;
            color: #C03939;
        }

        .status-refunded {
            background: #F0EBFF;
            color: #7452B8;
        }

        .status-default {
            background: #EDF1F5;
            color: #64748B;
        }

        .payment-subtitle {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 16px;
        }

        .payment-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
        }

        .meta-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .meta-label {
            color: #91A0AF;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .meta-value {
            color: #46566A;
            font-size: 11px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .payment-amount {
            text-align: right;
            min-width: 145px;
        }

        .amount-label {
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .amount-value {
            color: var(--deep-twilight);
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.6px;
            white-space: nowrap;
        }

        .amount-currency {
            color: var(--muted);
            font-size: 10px;
            margin-top: 5px;
        }

        .empty-state {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 55px 20px;
            text-align: center;
        }

        .empty-icon {
            width: 65px;
            height: 65px;
            border-radius: 20px;
            display: grid;
            place-items: center;
            margin: 0 auto 17px;
            background: #EAF8FC;
            font-size: 27px;
        }

        .empty-state h3 {
            color: var(--deep-twilight);
            font-size: 17px;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: var(--muted);
            font-size: 12px;
            line-height: 1.7;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-top: 22px;
            background: #EAF8FC;
            color: var(--french-blue);
            padding: 11px 16px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
        }

        .back-link:hover {
            background: var(--light-cyan);
        }

        .footer {
            border-top: 1px solid var(--border);
            background: #fff;
            padding: 22px 28px;
            color: var(--muted);
            font-size: 11px;
        }

        .footer-inner {
            max-width: 1240px;
            margin: auto;
            display: flex;
            justify-content: space-between;
            gap: 15px;
        }

        @media (max-width: 900px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .header-inner,
            .nav-inner {
                padding-left: 17px;
                padding-right: 17px;
            }

            .container {
                padding: 24px 16px 45px;
            }

            .hero {
                padding: 28px 24px;
            }

            .hero h1 {
                font-size: 24px;
            }

            .stats-grid {
                gap: 10px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-value {
                font-size: 21px;
            }

            .filter-panel {
                flex-wrap: wrap;
            }

            .filter-box,
            .filter-panel select {
                width: 100%;
            }

            .filter-button {
                height: 42px;
                flex: 1;
            }

            .payment-card {
                grid-template-columns: 1fr;
                padding: 19px;
            }

            .payment-amount {
                border-top: 1px solid var(--border);
                padding-top: 15px;
                text-align: left;
            }

            .payment-meta {
                gap: 14px;
            }

            .footer-inner {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<header class="site-header">
    <div class="header-inner">
        <a href="<?= e($dashboardLink) ?>" class="brand">Freelancer<span>AI</span></a>

        <div class="header-right">
            <a href="<?= e($profileLink) ?>" class="header-link">My Account</a>
            <div class="header-avatar"><?= e(strtoupper(substr($userName, 0, 1))) ?></div>
        </div>
    </div>
</header>

<nav class="navigation">
    <div class="nav-inner">
        <a href="<?= e($dashboardLink) ?>" class="nav-link">Dashboard</a>
        <a href="<?= e($assignmentsLink) ?>" class="nav-link">Assignments</a>
        <a href="history.php" class="nav-link active">Payment History</a>
        <a href="../reviews/view.php" class="nav-link">Reviews</a>
        <a href="<?= e($profileLink) ?>" class="nav-link">My Profile</a>
    </div>
</nav>

<main class="container">

    <section class="hero">
        <div class="hero-content">
            <div class="hero-tag">↗ FINANCIAL OVERVIEW</div>
            <h1><?= e($paymentHeading) ?></h1>
            <p>
                Keep track of your transactions, payment statuses and financial activity
                across your FreelancerAI projects.
            </p>
        </div>
    </section>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Total Transactions</span>
                <div class="stat-icon icon-blue">▤</div>
            </div>
            <div class="stat-value"><?= number_format($totalPayments) ?></div>
            <div class="stat-description">All recorded transactions</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Completed</span>
                <div class="stat-icon icon-green">✓</div>
            </div>
            <div class="stat-value"><?= number_format($completedPayments) ?></div>
            <div class="stat-description">Successfully processed payments</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Pending</span>
                <div class="stat-icon icon-orange">◷</div>
            </div>
            <div class="stat-value"><?= number_format($pendingPayments) ?></div>
            <div class="stat-description">Awaiting payment completion</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label"><?= e($amountLabel) ?></span>
                <div class="stat-icon icon-purple">₨</div>
            </div>
            <div class="stat-value">Rs. <?= number_format($totalCompletedAmount, 2) ?></div>
            <div class="stat-description"><?= e($amountDescription) ?></div>
        </div>

    </section>

    <section>
        <div class="section-heading">
            <div>
                <h2>Transaction Records</h2>
                <p>View and manage your recorded payment activity.</p>
            </div>
        </div>

        <form method="GET" action="history.php" class="filter-panel">
            <div class="search-box">
                <input
                    type="text"
                    name="search"
                    placeholder="Search project, person or transaction reference..."
                    value="<?= e($search) ?>"
                >
            </div>

            <select name="status">
                <option value="all" <?= $statusFilter === "all" ? "selected" : "" ?>>All Statuses</option>
                <option value="completed" <?= $statusFilter === "completed" ? "selected" : "" ?>>Completed</option>
                <option value="pending" <?= $statusFilter === "pending" ? "selected" : "" ?>>Pending</option>
                <option value="failed" <?= $statusFilter === "failed" ? "selected" : "" ?>>Failed</option>
                <option value="refunded" <?= $statusFilter === "refunded" ? "selected" : "" ?>>Refunded</option>
            </select>

            <button type="submit" class="filter-button">Apply Filters</button>

            <a href="history.php" class="reset-link">Reset</a>
        </form>

        <?php if (empty($payments)): ?>

            <div class="empty-state">
                <div class="empty-icon">💳</div>
                <h3>No Transactions Found</h3>
                <p>
                    <?php if ($totalPayments === 0): ?>
                        Your payment history is currently empty. Transactions will appear here once payments are recorded.
                    <?php else: ?>
                        No transactions match your current search or filter. Try changing your search criteria.
                    <?php endif; ?>
                </p>
                <a href="<?= e($assignmentsLink) ?>" class="back-link">← View Assignments</a>
            </div>

        <?php else: ?>

            <div class="payment-list">

                <?php foreach ($payments as $payment): ?>

                    <article class="payment-card">

                        <div class="payment-main">

                            <div class="payment-title-row">
                                <h3><?= e($payment["project_title"]) ?></h3>
                                <span class="status <?= e(statusClass($payment["payment_status"])) ?>">
                                    <?= e(statusLabel($payment["payment_status"])) ?>
                                </span>
                            </div>

                            <div class="payment-subtitle">
                                <?= e($payment["party_type"]) ?>:
                                <?= e($payment["other_party"]) ?>
                            </div>

                            <div class="payment-meta">

                                <div class="meta-item">
                                    <span class="meta-label">Transaction ID</span>
                                    <span class="meta-value">
                                        <?= e($payment["transaction_reference"] ?: "Not available") ?>
                                    </span>
                                </div>

                                <div class="meta-item">
                                    <span class="meta-label">Payment Method</span>
                                    <span class="meta-value">
                                        <?= e(methodLabel($payment["payment_method"])) ?>
                                    </span>
                                </div>

                                <div class="meta-item">
                                    <span class="meta-label">Payment Date</span>
                                    <span class="meta-value">
                                        <?= $payment["payment_date"] ? e(date("d M Y", strtotime($payment["payment_date"]))) : "Not recorded" ?>
                                    </span>
                                </div>

                                <div class="meta-item">
                                    <span class="meta-label">Assignment</span>
                                    <span class="meta-value">#<?= (int) $payment["assignment_id"] ?></span>
                                </div>

                            </div>

                        </div>

                        <div class="payment-amount">
                            <div class="amount-label">
                                <?= $role === "client" ? "Amount Paid" : "Amount Received" ?>
                            </div>
                            <div class="amount-value">
                                Rs. <?= number_format((float) $payment["amount"], 2) ?>
                            </div>
                            <div class="amount-currency">Sri Lankan Rupees</div>
                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<footer class="footer">
    <div class="footer-inner">
        <span>© <?= date("Y") ?> FreelancerAI. All rights reserved.</span>
        <span>Connecting Talent with Opportunity.</span>
    </div>
</footer>

</body>
</html>
