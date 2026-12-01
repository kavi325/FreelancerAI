
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminName = $_SESSION["full_name"] ?? "Administrator";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];
$message = "";
$messageType = "success";

function e($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($csrfToken, $_POST["csrf_token"] ?? "")) {
        $message = "Invalid security token. Please refresh the page.";
        $messageType = "error";
    } else {
        $action = $_POST["action"] ?? "";

        if ($action === "add") {
            $fullName = trim($_POST["full_name"] ?? "");
            $email = strtolower(trim($_POST["email"] ?? ""));
            $password = $_POST["password"] ?? "";
            $department = trim($_POST["department"] ?? "");
            $designation = trim($_POST["designation"] ?? "");

            if (
                $fullName === "" ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                strlen($password) < 8 ||
                $department === "" ||
                $designation === ""
            ) {
                $message = "Please complete all fields. Password must contain at least 8 characters.";
                $messageType = "error";
            } else {
                try {
                    $pdo->beginTransaction();

                    $checkStmt = $pdo->prepare("
                        SELECT user_id
                        FROM `USER`
                        WHERE email = ?
                        FOR UPDATE
                    ");
                    $checkStmt->execute([$email]);

                    if ($checkStmt->fetch()) {
                        throw new Exception("An account with this email already exists.");
                    }

                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    $userStmt = $pdo->prepare("
                        INSERT INTO `USER`
                        (full_name, email, password_hash, account_status)
                        VALUES (?, ?, ?, 'active')
                    ");
                    $userStmt->execute([$fullName, $email, $passwordHash]);

                    $userId = (int) $pdo->lastInsertId();

                    $managementStmt = $pdo->prepare("
                        INSERT INTO MANAGEMENT
                        (user_id, department, designation)
                        VALUES (?, ?, ?)
                    ");
                    $managementStmt->execute([
                        $userId,
                        $department,
                        $designation
                    ]);

                    $pdo->commit();

                    $message = "Management account created successfully.";
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = $e instanceof PDOException
                        ? "Unable to create the account. Please check the database structure."
                        : $e->getMessage();

                    $messageType = "error";
                }
            }
        }

        if ($action === "status") {
            $userId = filter_var($_POST["user_id"] ?? "", FILTER_VALIDATE_INT);
            $newStatus = $_POST["new_status"] ?? "";

            if (!$userId || !in_array($newStatus, ["active", "inactive"], true)) {
                $message = "Invalid account action.";
                $messageType = "error";
            } elseif ($userId == ($_SESSION["user_id"] ?? 0)) {
                $message = "You cannot change your own account status.";
                $messageType = "error";
            } else {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE `USER` u
                        INNER JOIN MANAGEMENT m ON m.user_id = u.user_id
                        SET u.account_status = ?
                        WHERE u.user_id = ?
                    ");
                    $stmt->execute([$newStatus, $userId]);

                    $message = $stmt->rowCount() > 0
                        ? "Management account status updated."
                        : "No account changes were made.";
                } catch (PDOException $e) {
                    $message = "Unable to update the account status.";
                    $messageType = "error";
                }
            }
        }
    }
}

$totalManagement = 0;
$activeManagement = 0;
$inactiveManagement = 0;
$managementUsers = [];

try {
    $totalManagement = (int) $pdo->query("
        SELECT COUNT(*)
        FROM MANAGEMENT
    ")->fetchColumn();

    $activeManagement = (int) $pdo->query("
        SELECT COUNT(*)
        FROM MANAGEMENT m
        INNER JOIN `USER` u ON u.user_id = m.user_id
        WHERE u.account_status = 'active'
    ")->fetchColumn();

    $inactiveManagement = (int) $pdo->query("
        SELECT COUNT(*)
        FROM MANAGEMENT m
        INNER JOIN `USER` u ON u.user_id = m.user_id
        WHERE u.account_status = 'inactive'
    ")->fetchColumn();

    $stmt = $pdo->query("
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.account_status,
            u.created_at,
            m.department,
            m.designation
        FROM MANAGEMENT m
        INNER JOIN `USER` u ON u.user_id = m.user_id
        ORDER BY u.created_at DESC
    ");

    $managementUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Unable to load management records. Check the database connection and table structure.";
    $messageType = "error";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Management | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .management-content {
            padding: 28px 34px;
        }

        .management-heading {
            margin-bottom: 25px;
        }

        .management-heading h2 {
            color: #03045E;
            font-size: 27px;
            margin-bottom: 7px;
        }

        .management-heading p {
            color: #718096;
            font-size: 14px;
        }

        .management-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }

        .management-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 22px;
        }

        .management-stat span {
            color: #718096;
            font-size: 14px;
        }

        .management-stat strong {
            display: block;
            color: #03045E;
            font-size: 30px;
            margin-top: 10px;
        }

        .management-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            margin-bottom: 25px;
            overflow: hidden;
        }

        .management-panel-header {
            padding: 20px 23px;
            border-bottom: 1px solid #E2E8F0;
        }

        .management-panel-header h3 {
            color: #03045E;
            font-size: 19px;
        }

        .management-panel-header p {
            color: #718096;
            font-size: 13px;
            margin-top: 6px;
        }

        .management-form {
            padding: 24px;
        }

        .management-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .management-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .management-field label {
            color: #263445;
            font-size: 13px;
            font-weight: 600;
        }

        .management-field input {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #DCE4EC;
            border-radius: 7px;
            font-size: 14px;
            outline: none;
            box-sizing: border-box;
        }

        .management-field input:focus {
            border-color: #0077B6;
            box-shadow: 0 0 0 3px rgba(0, 119, 182, 0.1);
        }

        .management-form-actions {
            margin-top: 22px;
        }

        .management-add-button {
            background: #0077B6;
            color: #FFFFFF;
            border: none;
            border-radius: 7px;
            padding: 11px 20px;
            font-weight: 600;
            cursor: pointer;
        }

        .management-add-button:hover {
            background: #023E8A;
        }

        .management-table-wrapper {
            overflow-x: auto;
        }

        .management-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .management-table th {
            background: #F5F8FA;
            color: #718096;
            text-align: left;
            padding: 16px;
            font-size: 12px;
            text-transform: uppercase;
        }

        .management-table td {
            padding: 17px 16px;
            border-top: 1px solid #E2E8F0;
            font-size: 14px;
            color: #263445;
        }

        .management-person {
            color: #03045E;
            font-weight: 600;
        }

        .management-email {
            color: #718096;
            font-size: 12px;
            margin-top: 5px;
        }

        .management-status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .management-status.active {
            background: #DCFCE7;
            color: #15803D;
        }

        .management-status.inactive {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .management-action {
            border: none;
            border-radius: 6px;
            padding: 8px 12px;
            cursor: pointer;
            font-weight: 600;
        }

        .management-action.deactivate {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .management-action.activate {
            background: #DCFCE7;
            color: #15803D;
        }

        .management-alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .management-alert.success {
            background: #DCFCE7;
            color: #166534;
        }

        .management-alert.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .management-empty {
            text-align: center;
            padding: 30px;
            color: #718096;
        }

        @media (max-width: 768px) {
            .management-content {
                padding: 20px;
            }

            .management-stats,
            .management-form-grid {
                grid-template-columns: 1fr;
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
            <a href="dashboard.php" class="sidebar-link"><span>▦</span> Dashboard</a>
            <a href="users.php" class="sidebar-link">
                <span>♙</span> All Users</a>
            <a href="freelancers.php" class="sidebar-link">
                <span>♧</span> Freelancers</a>
            <a href="clients.php" class="sidebar-link"><span>♧</span> Clients</a>
            <a href="projects.php" class="sidebar-link"><span>▣</span> Projects</a>
            <a href="payments.php" class="sidebar-link">
                <span>▤</span> Payments</a>
            <a href="reviews.php" class="sidebar-link"><span>☆</span> Reviews</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>
            <a href="management.php" class="sidebar-link active"><span>♙</span> Management</a>
            <a href="administrators.php" class="sidebar-link"><span>♜</span> Super Admins</a>
            <a href="services.php" class="sidebar-link"><span>✧</span> AI Services</a>
            <a href="system_settings.php" class="sidebar-link"><span>⚙</span> System Settings</a>
        </div>

        <div class="sidebar-bottom">
            <div class="admin-profile">
                <div class="profile-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
                <div>
                    <strong><?= e($adminName) ?></strong>
                    <small>Super Administrator</small>
                </div>
            </div>
            <a href="../auth/logout.php" class="logout-link">↪ Sign Out</a>
        </div>

    </aside>

    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <span class="breadcrumb">Administration / Management</span>
                <h1>Management Users</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status"><span></span> System Administrator</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            </div>
        </header>

        <section class="management-content">

            <div class="management-heading">
                <h2>Management Management</h2>
                <p>Create and manage staff accounts responsible for platform operations.</p>
            </div>

            <?php if ($message): ?>
                <div class="management-alert <?= e($messageType) ?>">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <section class="management-stats">

                <div class="management-stat">
                    <span>Total Management Users</span>
                    <strong><?= number_format($totalManagement) ?></strong>
                </div>

                <div class="management-stat">
                    <span>Active Accounts</span>
                    <strong><?= number_format($activeManagement) ?></strong>
                </div>

                <div class="management-stat">
                    <span>Inactive Accounts</span>
                    <strong><?= number_format($inactiveManagement) ?></strong>
                </div>

            </section>

            <section class="management-panel">

                <div class="management-panel-header">
                    <h3>Add Management User</h3>
                    <p>Create a new staff account for the FreelancerAI platform.</p>
                </div>

                <form method="POST" class="management-form">

                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="add">

                    <div class="management-form-grid">

                        <div class="management-field">
                            <label for="full_name">Full Name</label>
                            <input type="text" id="full_name" name="full_name" maxlength="100" required>
                        </div>

                        <div class="management-field">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" maxlength="255" required>
                        </div>

                        <div class="management-field">
                            <label for="password">Temporary Password</label>
                            <input type="password" id="password" name="password" minlength="8" required>
                        </div>

                        <div class="management-field">
                            <label for="department">Department</label>
                            <input type="text" id="department" name="department" maxlength="100" placeholder="e.g. Human Resources" required>
                        </div>

                        <div class="management-field">
                            <label for="designation">Designation</label>
                            <input type="text" id="designation" name="designation" maxlength="100" placeholder="e.g. HR Manager" required>
                        </div>

                    </div>

                    <div class="management-form-actions">
                        <button type="submit" class="management-add-button">
                            + Create Management Account
                        </button>
                    </div>

                </form>

            </section>

            <section class="management-panel">

                <div class="management-panel-header">
                    <h3>Registered Management Users</h3>
                    <p>View and manage existing management accounts.</p>
                </div>

                <div class="management-table-wrapper">

                    <table class="management-table">

                        <thead>
                            <tr>
                                <th>Staff Member</th>
                                <th>Department</th>
                                <th>Designation</th>
                                <th>Registered</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($managementUsers)): ?>

                                <tr>
                                    <td colspan="6" class="management-empty">
                                        No management users have been added yet.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($managementUsers as $staff): ?>

                                    <tr>
                                        <td>
                                            <div class="management-person">
                                                <?= e($staff["full_name"]) ?>
                                            </div>
                                            <div class="management-email">
                                                <?= e($staff["email"]) ?>
                                            </div>
                                        </td>

                                        <td><?= e($staff["department"]) ?></td>

                                        <td><?= e($staff["designation"]) ?></td>

                                        <td><?= e(date("d M Y", strtotime($staff["created_at"]))) ?></td>

                                        <td>
                                            <span class="management-status <?= e($staff["account_status"]) ?>">
                                                <?= e(ucfirst($staff["account_status"])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if ($staff["user_id"] == ($_SESSION["user_id"] ?? 0)): ?>

                                                Current account

                                            <?php else: ?>

                                                <form method="POST" onsubmit="return confirm('Are you sure you want to change this account status?');">

                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="status">
                                                    <input type="hidden" name="user_id" value="<?= (int) $staff["user_id"] ?>">
                                                    <input type="hidden" name="new_status" value="<?= $staff["account_status"] === "active" ? "inactive" : "active" ?>">

                                                    <button type="submit" class="management-action <?= $staff["account_status"] === "active" ? "deactivate" : "activate" ?>">
                                                        <?= $staff["account_status"] === "active" ? "Deactivate" : "Activate" ?>
                                                    </button>

                                                </form>

                                            <?php endif; ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </section>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>Management Control</span>
        </footer>

    </main>

</div>

</body>
</html>
