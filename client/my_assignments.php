
<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'client') {
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/database.php";

$userId = $_SESSION['user_id'];

$clientCheck = $pdo->prepare("
    SELECT user_id FROM CLIENT WHERE user_id = ?
");
$clientCheck->execute([$userId]);

if (!$clientCheck->fetch()) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please try again.";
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
                    SELECT
                        a.assignment_id,
                        a.assignment_status,
                        a.agreed_amount,
                        pr.project_id
                    FROM ASSIGNMENT a
                    INNER JOIN PROPOSAL pr ON a.proposal_id = pr.proposal_id
                    INNER JOIN USER_PROJECT up ON pr.project_id = up.project_id
                    WHERE a.assignment_id = ?
                    AND up.user_id = ?
                    FOR UPDATE
                ");

                $assignmentQuery->execute([$assignmentId, $userId]);
                $assignment = $assignmentQuery->fetch();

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

                $message = "Payment completed successfully! Reference: " . $reference;
                $messageType = "success";

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e->getMessage();
                $messageType = "error";
            }
        }
    }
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
    LEFT JOIN PAYMENT py ON a.assignment_id = py.assignment_id
    WHERE up.user_id = ?
    ORDER BY a.assigned_at DESC
");

$assignmentsQuery->execute([$userId]);
$assignments = $assignmentsQuery->fetchAll();

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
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
        .assignments-page {
            background: #F4F8FB;
            min-height: 75vh;
            padding: 40px 0 60px;
        }

        .page-heading {
            margin-bottom: 30px;
        }

        .page-heading h1 {
            color: #03045E;
            font-size: 30px;
            margin: 0 0 10px;
        }

        .page-heading p {
            color: #718096;
            margin: 0;
        }

        .assignment-card {
            background: #FFFFFF;
            border: 1px solid #DCE7EF;
            padding: 25px;
            margin-bottom: 22px;
        }

        .assignment-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .assignment-top h2 {
            color: #023E8A;
            font-size: 20px;
            margin: 0 0 8px;
        }

        .assignment-id {
            color: #718096;
            font-size: 13px;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            background: #E8F4FA;
            color: #0077B6;
            text-transform: capitalize;
        }

        .status.completed {
            background: #DDF7E8;
            color: #187344;
        }

        .status.in_progress,
        .status.active {
            background: #FFF4D6;
            color: #946200;
        }

        .assignment-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            padding: 18px 0;
            border-top: 1px solid #E7EEF4;
            border-bottom: 1px solid #E7EEF4;
        }

        .info-item small {
            display: block;
            color: #718096;
            font-size: 12px;
            margin-bottom: 6px;
        }

        .info-item strong {
            color: #023E8A;
            font-size: 15px;
        }

        .delivery-section {
            margin-top: 20px;
            padding: 20px;
            background: #F4F8FB;
            border: 1px solid #DCE7EF;
        }

        .delivery-section h3 {
            color: #03045E;
            font-size: 16px;
            margin: 0 0 12px;
        }

        .delivery-section a {
            display: inline-block;
            color: #0077B6;
            margin: 5px 12px 5px 0;
            overflow-wrap: anywhere;
        }

        .delivery-section p {
            color: #526B82;
            font-size: 14px;
        }

        .payment-section {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #E7EEF4;
        }

        .payment-section h3 {
            color: #03045E;
            margin: 0 0 12px;
            font-size: 17px;
        }

        .payment-form {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .payment-form select {
            padding: 12px;
            border: 1px solid #CBD5E1;
            background: #FFFFFF;
            color: #263445;
            min-width: 200px;
        }

        .pay-button {
            padding: 12px 22px;
            background: #0077B6;
            color: #FFFFFF;
            border: none;
            cursor: pointer;
            font-weight: 700;
            border-radius: 5px;
        }

        .pay-button:hover {
            background: #023E8A;
        }

        .paid-message {
            padding: 14px;
            background: #DDF7E8;
            color: #187344;
            font-size: 14px;
            border-radius: 5px;
        }

        .alert {
            padding: 15px 18px;
            margin-bottom: 22px;
            border-radius: 5px;
        }

        .alert.success {
            background: #DDF7E8;
            color: #187344;
        }

        .alert.error {
            background: #FCE4E4;
            color: #B42318;
        }

        .empty-state {
            background: #FFFFFF;
            padding: 50px 20px;
            text-align: center;
            border: 1px solid #DCE7EF;
            color: #718096;
        }

        .empty-state h3 {
            color: #03045E;
            margin-bottom: 10px;
        }

        .history-link {
            display: inline-block;
            margin-top: 12px;
            color: #0077B6;
            font-weight: 600;
            text-decoration: none;
        }

        @media (max-width: 650px) {
            .assignment-info {
                grid-template-columns: 1fr;
            }

            .payment-form {
                align-items: stretch;
                flex-direction: column;
            }

            .payment-form select,
            .pay-button {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation">
    <div class="container nav-content">
        <a href="dashboard.php">Dashboard</a>
        <a href="../projects/my_projects.php">My Projects</a>
        <a href="my_assignments.php" class="active">My Assignments</a>
        <a href="../reviews/view.php">Reviews</a>
        <a href="profile.php">My Profile</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>

<main class="assignments-page">
    <div class="container">

        <div class="page-heading">
            <h1>My Assignments</h1>
            <p>Track your projects, review submitted work and manage payments.</p>
            <a href="../payments/history.php" class="history-link">View Payment History →</a>
        </div>

        <?php if ($message): ?>
            <div class="alert <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($assignments): ?>

            <?php foreach ($assignments as $assignment): ?>

                <div class="assignment-card">

                    <div class="assignment-top">
                        <div>
                            <h2><?= e($assignment['project_title']) ?></h2>
                            <span class="assignment-id">
                                Assignment #<?= (int)$assignment['assignment_id'] ?>
                            </span>
                        </div>

                        <span class="status <?= e(strtolower($assignment['assignment_status'])) ?>">
                            <?= e(ucwords(str_replace('_', ' ', $assignment['assignment_status']))) ?>
                        </span>
                    </div>

                    <div class="assignment-info">

                        <div class="info-item">
                            <small>Freelancer</small>
                            <strong><?= e($assignment['freelancer_name']) ?></strong>
                        </div>

                        <div class="info-item">
                            <small>Agreed Amount</small>
                            <strong>Rs. <?= number_format((float)$assignment['agreed_amount'], 2) ?></strong>
                        </div>

                        <div class="info-item">
                            <small>Assigned Date</small>
                            <strong>
                                <?= $assignment['assigned_at'] ? e(date('d M Y', strtotime($assignment['assigned_at']))) : 'N/A' ?>
                            </strong>
                        </div>

                    </div>

                    <?php if ($assignment['assignment_status'] === 'completed'): ?>

                        <div class="delivery-section">
                            <h3><span class="status completed">Work Completed</span></h3>

                            <p>
                                The freelancer has marked this assignment as completed.
                            </p>

                            <?php
                            $deliveryDirectory = "../uploads/deliveries/" . (int)$assignment['assignment_id'];
                            $deliveryPath = __DIR__ . "/../uploads/deliveries/" . (int)$assignment['assignment_id'];
                            ?>

                            <?php if (is_dir($deliveryPath)): ?>

                                <?php
                                $githubFile = $deliveryPath . "/github_link.txt";
                                $messageFile = $deliveryPath . "/delivery_message.txt";

                                if (file_exists($githubFile)):
                                    $githubLink = trim(file_get_contents($githubFile));
                                    if (filter_var($githubLink, FILTER_VALIDATE_URL)):
                                ?>

                                    <p>
                                        <strong>GitHub Submission:</strong>
                                        <a href="<?= e($githubLink) ?>" target="_blank" rel="noopener noreferrer">
                                            View GitHub Repository
                                        </a>
                                    </p>

                                <?php
                                    endif;
                                endif;
                                ?>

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

                                    <p><strong>Submitted Files:</strong></p>

                                    <?php foreach ($deliveryFiles as $file): ?>

                                        <?php
                                        $fileName = basename($file);

                                        if (in_array($fileName, ['github_link.txt', 'delivery_message.txt', 'files.txt'], true) || !is_file($file)) {
                                            continue;
                                        }

                                        $hasFiles = true;
                                        ?>

                                        <a href="<?= e($deliveryDirectory . '/' . rawurlencode($fileName)) ?>" target="_blank" rel="noopener noreferrer">
                                            <?= e($fileName) ?>
                                        </a>

                                    <?php endforeach; ?>

                                    <?php if (!$hasFiles): ?>
                                        <p>No uploaded files were found.</p>
                                    <?php endif; ?>

                                <?php endif; ?>

                            <?php else: ?>

                                <p>No delivery files were found.</p>

                            <?php endif; ?>
                        </div>

                        <div class="payment-section">

                            <?php if ($assignment['payment_status'] === 'completed'): ?>

                                <div class="paid-message">
                                    Payment Completed

                                    <br>
                                    Amount: Rs. <?= number_format((float)$assignment['agreed_amount'], 2) ?>

                                    <br>
                                    Method: <?= e(ucwords(str_replace('_', ' ', $assignment['payment_method']))) ?>

                                    <br>
                                    Reference: <?= e($assignment['transaction_reference']) ?>
                                </div>

                            <?php else: ?>

                                <h3>Complete Payment</h3>

                                <p>
                                    Payable Amount:
                                    <strong>
                                        Rs. <?= number_format((float)$assignment['agreed_amount'], 2) ?>
                                    </strong>
                                </p>

                                <form method="POST" class="payment-form"
                                      onsubmit="return confirm('Confirm this simulated payment?');">

                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                                    <input type="hidden" name="assignment_id" value="<?= (int)$assignment['assignment_id'] ?>">

                                    <select name="payment_method" required>
                                        <option value="">Select Payment Method</option>
                                        <option value="bank_transfer">Bank Transfer</option>
                                        <option value="credit_card">Credit Card</option>
                                        <option value="paypal">PayPal</option>
                                    </select>

                                    <button type="submit" class="pay-button">
                                        Pay Now
                                    </button>

                                </form>

                                <p>
                                    <small>This is a simulated payment for demonstration purposes.</small>
                                </p>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty-state">
                <h3>No Assignments Yet</h3>
                <p>Assignments will appear here when your projects receive accepted proposals.</p>
                <a href="../projects/my_projects.php" class="history-link">View My Projects</a>
            </div>

        <?php endif; ?>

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
