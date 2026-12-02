
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'client') {
    header("Location: ../auth/login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$clientCheck = $pdo->prepare("SELECT user_id FROM CLIENT WHERE user_id = ?");
$clientCheck->execute([$userId]);

if (!$clientCheck->fetch()) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$message = "";
$messageType = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";
    } else {
        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $paymentMethod = $_POST['payment_method'] ?? '';
        $allowedMethods = ['bank_transfer', 'credit_card', 'paypal'];

        if (!$assignmentId || !in_array($paymentMethod, $allowedMethods, true)) {
            $message = "Please select a valid payment method.";
            $messageType = "error";
        } else {
            try {
                $pdo->beginTransaction();

                $assignmentQuery = $pdo->prepare("
                    SELECT a.assignment_id, a.assignment_status, a.agreed_amount
                    FROM ASSIGNMENT a
                    INNER JOIN PROPOSAL p ON a.proposal_id = p.proposal_id
                    INNER JOIN USER_PROJECT up ON p.project_id = up.project_id
                    WHERE a.assignment_id = ?
                    AND up.user_id = ?
                    FOR UPDATE
                ");

                $assignmentQuery->execute([$assignmentId, $userId]);
                $assignment = $assignmentQuery->fetch(PDO::FETCH_ASSOC);

                if (!$assignment) {
                    throw new Exception("Assignment not found.");
                }

                if ($assignment['assignment_status'] !== 'completed') {
                    throw new Exception("Payment is only available for completed work.");
                }

                $existingPayment = $pdo->prepare("
                    SELECT payment_id
                    FROM PAYMENT
                    WHERE assignment_id = ?
                    AND payment_status = 'completed'
                    LIMIT 1
                ");

                $existingPayment->execute([$assignmentId]);

                if ($existingPayment->fetch()) {
                    throw new Exception("This assignment has already been paid.");
                }

                $reference = 'FAI-' . strtoupper(bin2hex(random_bytes(6)));

                $paymentInsert = $pdo->prepare("
                    INSERT INTO PAYMENT (
                        assignment_id,
                        amount,
                        payment_date,
                        payment_method,
                        payment_status,
                        transaction_reference
                    )
                    VALUES (?, ?, NOW(), ?, 'completed', ?)
                ");

                $paymentInsert->execute([
                    $assignmentId,
                    $assignment['agreed_amount'],
                    $paymentMethod,
                    $reference
                ]);

                $pdo->commit();

                header("Location: my_assignments.php?payment=success");
                exit();

            } catch (Exception $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $exception->getMessage();
                $messageType = "error";
            }
        }
    }
}

if (isset($_GET['payment']) && $_GET['payment'] === 'success') {
    $message = "Payment completed successfully. Your transaction has been recorded.";
    $messageType = "success";
}

$assignmentsQuery = $pdo->prepare("
    SELECT
        a.assignment_id,
        a.assignment_status,
        a.agreed_amount,
        a.assigned_at,
        a.start_date,
        a.completion_date,
        pr.project_title,
        pr.project_description,
        u.full_name AS freelancer_name,
        u.email AS freelancer_email,
        py.payment_id,
        py.payment_status,
        py.payment_method,
        py.payment_date,
        py.transaction_reference
    FROM ASSIGNMENT a
    INNER JOIN PROPOSAL p ON a.proposal_id = p.proposal_id
    INNER JOIN PROJECT pr ON p.project_id = pr.project_id
    INNER JOIN USER_PROJECT up ON pr.project_id = up.project_id
    INNER JOIN `USER` u ON p.user_id = u.user_id
    LEFT JOIN PAYMENT py
        ON a.assignment_id = py.assignment_id
        AND py.payment_status = 'completed'
    WHERE up.user_id = ?
    ORDER BY a.assigned_at DESC
");

$assignmentsQuery->execute([$userId]);
$assignments = $assignmentsQuery->fetchAll(PDO::FETCH_ASSOC);

$totalAssignments = count($assignments);
$completedAssignments = 0;
$inProgressAssignments = 0;
$totalPaid = 0;

foreach ($assignments as $assignment) {
    if ($assignment['assignment_status'] === 'completed') {
        $completedAssignments++;
    }

    if (in_array($assignment['assignment_status'], ['active', 'in_progress'], true)) {
        $inProgressAssignments++;
    }

    if ($assignment['payment_status'] === 'completed') {
        $totalPaid += (float)$assignment['agreed_amount'];
    }
}

$pendingPayments = $completedAssignments;

foreach ($assignments as $assignment) {
    if ($assignment['payment_status'] === 'completed') {
        $pendingPayments--;
    }
}

$clientNameQuery = $pdo->prepare("SELECT full_name FROM `USER` WHERE user_id = ?");
$clientNameQuery->execute([$userId]);
$clientName = $clientNameQuery->fetchColumn() ?: 'Client';

$firstName = explode(' ', trim($clientName))[0];

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assignments | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .assignments-page {
            background: #F5F8FA;
            min-height: 80vh;
            padding: 35px 0 65px;
        }

        .assignment-hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(120deg, #03045E, #0077B6);
            border-radius: 16px;
            padding: 38px 40px;
            margin-bottom: 28px;
            color: #FFFFFF;
        }

        .assignment-hero::after {
            content: "";
            position: absolute;
            width: 260px;
            height: 260px;
            border: 35px solid rgba(255,255,255,0.08);
            border-radius: 50%;
            right: -65px;
            top: -110px;
        }

        .hero-content {
            position: relative;
            z-index: 1;
        }

        .hero-eyebrow {
            color: #90E0EF;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.5px;
        }

        .assignment-hero h1 {
            font-size: 32px;
            margin: 12px 0 8px;
            color: #FFFFFF;
        }

        .assignment-hero p {
            color: #D6F3FA;
            font-size: 14px;
            margin: 0;
        }

        .hero-link {
            display: inline-block;
            margin-top: 22px;
            padding: 11px 18px;
            background: #FFFFFF;
            color: #023E8A;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
        }

        .hero-link:hover {
            background: #CAF0F8;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 21px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 3px 12px rgba(3, 4, 94, 0.025);
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .icon-blue {
            background: #E8F4FA;
            color: #0077B6;
        }

        .icon-green {
            background: #E8F8EF;
            color: #16834A;
        }

        .icon-orange {
            background: #FFF4E5;
            color: #C07816;
        }

        .icon-purple {
            background: #F0ECFF;
            color: #7453C8;
        }

        .stat-info small {
            display: block;
            color: #718096;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .stat-info strong {
            display: block;
            color: #03045E;
            font-size: 23px;
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .section-heading h2 {
            color: #03045E;
            font-size: 21px;
            margin: 0 0 5px;
        }

        .section-heading p {
            color: #718096;
            font-size: 13px;
            margin: 0;
        }

        .assignment-count {
            background: #E8F4FA;
            color: #0077B6;
            border-radius: 20px;
            padding: 7px 13px;
            font-size: 12px;
            font-weight: 700;
        }

        .assignment-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(3, 4, 94, 0.035);
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .assignment-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(3, 4, 94, 0.07);
        }

        .assignment-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
        }

        .project-label {
            color: #0096C7;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .assignment-header h3 {
            color: #03045E;
            font-size: 19px;
            margin: 7px 0;
        }

        .assignment-reference {
            color: #94A3B8;
            font-size: 12px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 13px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
            text-transform: capitalize;
            white-space: nowrap;
        }

        .status-badge::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
        }

        .status-badge.completed {
            background: #E8F8EF;
            color: #16834A;
        }

        .status-badge.active,
        .status-badge.in_progress {
            background: #FFF4E5;
            color: #B7791F;
        }

        .status-badge.other {
            background: #EDF2F7;
            color: #526B82;
        }

        .assignment-description {
            color: #718096;
            font-size: 13px;
            line-height: 1.7;
            margin: 14px 0 20px;
        }

        .assignment-details {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            padding: 17px 0;
            border-top: 1px solid #EDF2F7;
            border-bottom: 1px solid #EDF2F7;
        }

        .detail-item {
            padding: 4px 10px;
            border-right: 1px solid #EDF2F7;
        }

        .detail-item:last-child {
            border-right: none;
        }

        .detail-item small {
            display: block;
            color: #94A3B8;
            font-size: 11px;
            margin-bottom: 7px;
        }

        .detail-item strong {
            color: #023E8A;
            font-size: 14px;
        }

        .freelancer-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 19px;
        }

        .freelancer-avatar {
            width: 39px;
            height: 39px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #CAF0F8;
            color: #0077B6;
            border-radius: 50%;
            font-size: 16px;
            font-weight: 700;
        }

        .freelancer-info small {
            display: block;
            color: #94A3B8;
            font-size: 11px;
            margin-bottom: 3px;
        }

        .freelancer-info strong {
            color: #023E8A;
            font-size: 13px;
        }

        .delivery-panel {
            background: #F4FAFD;
            border: 1px solid #D7EDF5;
            border-radius: 11px;
            padding: 21px;
            margin-top: 22px;
        }

        .delivery-heading {
            display: flex;
            align-items: center;
            gap: 11px;
            margin-bottom: 14px;
        }

        .delivery-icon {
            width: 37px;
            height: 37px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #DDF4FA;
            color: #0077B6;
            font-size: 18px;
        }

        .delivery-heading h4 {
            color: #023E8A;
            font-size: 15px;
            margin: 0;
        }

        .delivery-heading p {
            color: #718096;
            font-size: 11px;
            margin: 4px 0 0;
        }

        .delivery-content {
            color: #526B82;
            font-size: 13px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .delivery-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 6px 8px 6px 0;
            padding: 9px 13px;
            background: #FFFFFF;
            border: 1px solid #D7E7EF;
            border-radius: 7px;
            color: #0077B6;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
        }

        .delivery-link:hover {
            border-color: #48CAE4;
            background: #F0FBFE;
        }

        .payment-panel {
            margin-top: 22px;
            padding: 21px;
            border: 1px solid #E2E8F0;
            border-radius: 11px;
            background: #FFFFFF;
        }

        .payment-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 17px;
        }

        .payment-top h4 {
            color: #03045E;
            font-size: 16px;
            margin: 0 0 5px;
        }

        .payment-top p {
            color: #718096;
            font-size: 12px;
            margin: 0;
        }

        .payment-amount {
            color: #0077B6;
            font-size: 22px;
            font-weight: 800;
        }

        .payment-form {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .payment-form select {
            flex: 1;
            min-width: 190px;
            padding: 12px 14px;
            border: 1px solid #CBD5E0;
            border-radius: 7px;
            background: #FFFFFF;
            color: #263445;
            font-family: inherit;
        }

        .payment-form select:focus {
            outline: none;
            border-color: #0077B6;
        }

        .pay-button {
            padding: 12px 23px;
            background: linear-gradient(110deg, #0077B6, #0096C7);
            color: #FFFFFF;
            border: none;
            border-radius: 7px;
            font-weight: 700;
            font-size: 13px;
            cursor: pointer;
            transition: 0.2s;
        }

        .pay-button:hover {
            background: #023E8A;
            transform: translateY(-1px);
        }

        .payment-note {
            color: #94A3B8;
            font-size: 11px;
            margin: 12px 0 0;
        }

        .paid-panel {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 16px;
            background: #E8F8EF;
            border: 1px solid #B7E4C7;
            border-radius: 9px;
        }

        .paid-icon {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #C7F0D6;
            color: #16834A;
            border-radius: 50%;
            font-size: 19px;
            flex-shrink: 0;
        }

        .paid-info strong {
            display: block;
            color: #166534;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .paid-info small {
            display: block;
            color: #43845D;
            font-size: 11px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .alert {
            padding: 15px 18px;
            border-radius: 9px;
            margin-bottom: 22px;
            font-size: 13px;
        }

        .alert.success {
            background: #E8F8EF;
            border: 1px solid #B7E4C7;
            color: #166534;
        }

        .alert.error {
            background: #FDECEC;
            border: 1px solid #FECACA;
            color: #B42318;
        }

        .empty-state {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 55px 20px;
            text-align: center;
        }

        .empty-icon {
            width: 65px;
            height: 65px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #E8F4FA;
            color: #0077B6;
            border-radius: 18px;
            font-size: 28px;
            margin: 0 auto 18px;
        }

        .empty-state h3 {
            color: #03045E;
            margin: 0 0 9px;
        }

        .empty-state p {
            color: #718096;
            font-size: 13px;
            margin-bottom: 20px;
        }

        .empty-state a {
            display: inline-block;
            padding: 11px 19px;
            background: #0077B6;
            color: #FFFFFF;
            text-decoration: none;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
        }

        .history-link {
            color: #0077B6;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .history-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 900px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .assignment-hero {
                padding: 29px 23px;
            }

            .assignment-hero h1 {
                font-size: 26px;
            }

            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px 12px;
                gap: 9px;
            }

            .stat-icon {
                width: 37px;
                height: 37px;
                font-size: 17px;
            }

            .stat-info strong {
                font-size: 19px;
            }

            .assignment-card {
                padding: 19px;
            }

            .assignment-details {
                grid-template-columns: 1fr;
                gap: 13px;
            }

            .detail-item {
                border-right: none;
                padding: 0;
            }

            .payment-form {
                flex-direction: column;
                align-items: stretch;
            }

            .payment-form select,
            .pay-button {
                width: 100%;
            }

            .payment-top {
                align-items: flex-start;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="profile.php" class="account-link">My Profile</a>
    </div>
</header>

<nav class="navigation" aria-label="Client navigation">
    <div class="container nav-content">
        <a href="dashboard.php">Dashboard</a>
        <a href="../projects/my_projects.php">My Projects</a>
        <a href="../projects/create.php">Create Project</a>
        <a href="../proposals/manage.php">Proposals</a>
        <a href="my_assignments.php" class="active">My Assignments</a>
        <a href="../reviews/view.php">Reviews</a>
        <a href="profile.php">My Profile</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>

<main class="assignments-page">
    <div class="container">

        <section class="assignment-hero">
            <div class="hero-content">
                <span class="hero-eyebrow">CLIENT WORKSPACE</span>
                <h1>Your Assignments, <?= e($firstName) ?>.</h1>
                <p>Track freelancer progress, review completed work and manage your payments.</p>
                <a href="../payments/history.php" class="hero-link">View Payment History →</a>
            </div>
        </section>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <section class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon icon-blue">▣</div>
                <div class="stat-info">
                    <small>Total Assignments</small>
                    <strong><?= $totalAssignments ?></strong>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-orange">◷</div>
                <div class="stat-info">
                    <small>In Progress</small>
                    <strong><?= $inProgressAssignments ?></strong>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-green">✓</div>
                <div class="stat-info">
                    <small>Completed</small>
                    <strong><?= $completedAssignments ?></strong>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-purple">Rs</div>
                <div class="stat-info">
                    <small>Total Paid</small>
                    <strong style="font-size:18px;">Rs. <?= number_format($totalPaid, 0) ?></strong>
                </div>
            </div>

        </section>

        <section>

            <div class="section-heading">
                <div>
                    <h2>Assignment Overview</h2>
                    <p>All projects currently assigned to freelancers.</p>
                </div>

                <span class="assignment-count">
                    <?= $totalAssignments ?> Assignments
                </span>
            </div>

            <?php if ($assignments): ?>

                <?php foreach ($assignments as $assignment): ?>

                    <?php
                    $status = strtolower($assignment['assignment_status']);
                    $statusClass = in_array($status, ['completed', 'active', 'in_progress'], true) ? $status : 'other';
                    $freelancerInitial = strtoupper(substr($assignment['freelancer_name'], 0, 1));
                    ?>

                    <article class="assignment-card">

                        <div class="assignment-header">
                            <div>
                                <span class="project-label">Project Assignment</span>
                                <h3><?= e($assignment['project_title']) ?></h3>
                                <span class="assignment-reference">
                                    Assignment #<?= (int)$assignment['assignment_id'] ?>
                                </span>
                            </div>

                            <span class="status-badge <?= e($statusClass) ?>">
                                <?= e(ucwords(str_replace('_', ' ', $status))) ?>
                            </span>
                        </div>

                        <?php if (!empty($assignment['project_description'])): ?>
                            <p class="assignment-description">
                                <?= e(mb_strimwidth($assignment['project_description'], 0, 220, '...')) ?>
                            </p>
                        <?php endif; ?>

                        <div class="assignment-details">

                            <div class="detail-item">
                                <small>AGREED AMOUNT</small>
                                <strong>Rs. <?= number_format((float)$assignment['agreed_amount'], 2) ?></strong>
                            </div>

                            <div class="detail-item">
                                <small>ASSIGNED DATE</small>
                                <strong>
                                    <?= $assignment['assigned_at'] ? e(date('d M Y', strtotime($assignment['assigned_at']))) : 'N/A' ?>
                                </strong>
                            </div>

                            <div class="detail-item">
                                <small>COMPLETION DATE</small>
                                <strong>
                                    <?= $assignment['completion_date'] ? e(date('d M Y', strtotime($assignment['completion_date']))) : 'Pending' ?>
                                </strong>
                            </div>

                        </div>

                        <div class="freelancer-row">
                            <div class="freelancer-avatar">
                                <?= e($freelancerInitial) ?>
                            </div>

                            <div class="freelancer-info">
                                <small>ASSIGNED FREELANCER</small>
                                <strong><?= e($assignment['freelancer_name']) ?></strong>
                            </div>
                        </div>

                        <?php if ($status === 'completed'): ?>

                            <div class="delivery-panel">

                                <div class="delivery-heading">
                                    <div class="delivery-icon">↗</div>
                                    <div>
                                        <h4>Work Delivery</h4>
                                        <p>Review the freelancer's submitted work.</p>
                                    </div>
                                </div>

                                <div class="delivery-content">

                                    <?php
                                    $deliveryPath = __DIR__ . "/../uploads/deliveries/" . (int)$assignment['assignment_id'];
                                    $deliveryUrl = "../uploads/deliveries/" . (int)$assignment['assignment_id'];
                                    $githubFile = $deliveryPath . "/github_link.txt";
                                    $messageFile = $deliveryPath . "/delivery_message.txt";
                                    ?>

                                    <?php if (is_dir($deliveryPath)): ?>

                                        <?php if (file_exists($githubFile)): ?>
                                            <?php
                                            $githubLink = trim(file_get_contents($githubFile));
                                            $githubParts = parse_url($githubLink);
                                            ?>

                                            <?php if (
                                                filter_var($githubLink, FILTER_VALIDATE_URL) &&
                                                strtolower($githubParts['host'] ?? '') === 'github.com'
                                            ): ?>
                                                <a class="delivery-link" href="<?= e($githubLink) ?>" target="_blank" rel="noopener noreferrer">
                                                    ↗ View GitHub Repository
                                                </a>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if (file_exists($messageFile)): ?>
                                            <p>
                                                <strong>Freelancer Message:</strong><br>
                                                <?= nl2br(e(file_get_contents($messageFile))) ?>
                                            </p>
                                        <?php endif; ?>

                                        <?php
                                        $deliveryFiles = glob($deliveryPath . "/*");
                                        $hasFiles = false;
                                        ?>

                                        <?php if ($deliveryFiles): ?>

                                            <p><strong>Submitted Files</strong></p>

                                            <?php foreach ($deliveryFiles as $file): ?>

                                                <?php
                                                $fileName = basename($file);

                                                if (
                                                    in_array($fileName, ['github_link.txt', 'delivery_message.txt', 'files.txt'], true) ||
                                                    !is_file($file)
                                                ) {
                                                    continue;
                                                }

                                                $hasFiles = true;
                                                ?>

                                                <a class="delivery-link" href="<?= e($deliveryUrl . '/' . rawurlencode($fileName)) ?>" target="_blank" rel="noopener noreferrer">
                                                    ↓ Download Submitted File
                                                </a>

                                            <?php endforeach; ?>

                                            <?php if (!$hasFiles): ?>
                                                <p>No uploaded files were found.</p>
                                            <?php endif; ?>

                                        <?php endif; ?>

                                    <?php else: ?>

                                        <p>No delivery files were found for this assignment.</p>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <div class="payment-panel">

                                <?php if ($assignment['payment_status'] === 'completed'): ?>

                                    <div class="paid-panel">
                                        <div class="paid-icon">✓</div>

                                        <div class="paid-info">
                                            <strong>Payment Successfully Completed</strong>
                                            <small>
                                                Rs. <?= number_format((float)$assignment['agreed_amount'], 2) ?>
                                                · <?= e(ucwords(str_replace('_', ' ', $assignment['payment_method']))) ?>
                                                <br>
                                                Reference: <?= e($assignment['transaction_reference']) ?>
                                                <br>
                                                <?= $assignment['payment_date'] ? e(date('d M Y, h:i A', strtotime($assignment['payment_date']))) : '' ?>
                                            </small>
                                        </div>
                                    </div>

                                <?php else: ?>

                                    <div class="payment-top">
                                        <div>
                                            <h4>Ready to Complete Payment?</h4>
                                            <p>Work has been submitted. Complete the payment to finalize the transaction.</p>
                                        </div>

                                        <div class="payment-amount">
                                            Rs. <?= number_format((float)$assignment['agreed_amount'], 2) ?>
                                        </div>
                                    </div>

                                    <form method="POST" class="payment-form" onsubmit="return confirm('Confirm this simulated payment?');">

                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                                        <input type="hidden" name="assignment_id" value="<?= (int)$assignment['assignment_id'] ?>">

                                        <select name="payment_method" required>
                                            <option value="">Choose Payment Method</option>
                                            <option value="bank_transfer">Bank Transfer</option>
                                            <option value="credit_card">Credit Card</option>
                                            <option value="paypal">PayPal</option>
                                        </select>

                                        <button type="submit" class="pay-button">
                                            Pay Now →
                                        </button>

                                    </form>

                                    <p class="payment-note">
                                        Demonstration payment interface. No real money will be transferred.
                                    </p>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">
                    <div class="empty-icon">▣</div>
                    <h3>No Assignments Yet</h3>
                    <p>Once a freelancer accepts one of your projects, the assignment will appear here.</p>
                    <a href="../projects/my_projects.php">Explore My Projects</a>
                </div>

            <?php endif; ?>

        </section>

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
