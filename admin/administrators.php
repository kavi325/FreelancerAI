
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminName = $_SESSION["full_name"] ?? "System Administrator";
$currentUserId = (int) ($_SESSION["user_id"] ?? 0);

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
        $message = "Invalid security token. Refresh the page and try again.";
        $messageType = "error";
    } else {
        $action = $_POST["action"] ?? "";

        if ($action === "add") {
            $fullName = trim($_POST["full_name"] ?? "");
            $email = strtolower(trim($_POST["email"] ?? ""));
            $password = $_POST["password"] ?? "";

            if (
                $fullName === "" ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                strlen($password) < 8
            ) {
                $message = "Enter a valid name and email. Password must have at least 8 characters.";
                $messageType = "error";
            } else {
                try {
                    $pdo->beginTransaction();

                    $check = $pdo->prepare("
                        SELECT user_id
                        FROM `USER`
                        WHERE email = ?
                        FOR UPDATE
                    ");
                    $check->execute([$email]);

                    if ($check->fetch()) {
                        throw new Exception("An account with this email already exists.");
                    }

                    $userStmt = $pdo->prepare("
                        INSERT INTO `USER`
                        (full_name, email, password_hash, account_status)
                        VALUES (?, ?, ?, 'active')
                    ");

                    $userStmt->execute([
                        $fullName,
                        $email,
                        password_hash($password, PASSWORD_DEFAULT)
                    ]);

                    $newUserId = (int) $pdo->lastInsertId();

                    $adminStmt = $pdo->prepare("
                        INSERT INTO ADMINISTRATION
                        (user_id, admin_level, department, assigned_date)
                        VALUES (?, 'super_admin', 'System Administration', CURDATE())
                    ");

                    $adminStmt->execute([$newUserId]);

                    $pdo->commit();

                    $message = "New Super Admin account created successfully.";
                } catch (Exception $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = $ex instanceof PDOException
                        ? "Database error. Please check the database connection and constraints."
                        : $ex->getMessage();

                    $messageType = "error";
                }
            }
        }

        if ($action === "status") {
            $targetId = filter_var($_POST["user_id"] ?? "", FILTER_VALIDATE_INT);
            $newStatus = $_POST["new_status"] ?? "";

            if (!$targetId || !in_array($newStatus, ["active", "suspended"], true)) {
                $message = "Invalid account action.";
                $messageType = "error";
            } elseif ($targetId === $currentUserId) {
                $message = "You cannot change your own account status.";
                $messageType = "error";
            } else {
                try {
                    $pdo->beginTransaction();

                    $targetStmt = $pdo->prepare("
                        SELECT u.user_id, u.account_status
                        FROM `USER` u
                        INNER JOIN ADMINISTRATION a ON a.user_id = u.user_id
                        WHERE u.user_id = ?
                          AND a.admin_level = 'super_admin'
                        FOR UPDATE
                    ");
                    $targetStmt->execute([$targetId]);
                    $target = $targetStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$target) {
                        throw new Exception("Super Admin account not found.");
                    }

                    if ($newStatus === "suspended" && $target["account_status"] === "active") {
                        $countStmt = $pdo->query("
                            SELECT COUNT(*)
                            FROM `USER` u
                            INNER JOIN ADMINISTRATION a ON a.user_id = u.user_id
                            WHERE a.admin_level = 'super_admin'
                              AND u.account_status = 'active'
                            FOR UPDATE
                        ");

                        $activeCount = (int) $countStmt->fetchColumn();

                        if ($activeCount <= 1) {
                            throw new Exception("You cannot suspend the last active Super Admin.");
                        }
                    }

                    $updateStmt = $pdo->prepare("
                        UPDATE `USER`
                        SET account_status = ?
                        WHERE user_id = ?
                    ");
                    $updateStmt->execute([$newStatus, $targetId]);

                    $pdo->commit();

                    $message = "Super Admin account status updated successfully.";
                } catch (Exception $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = $ex->getMessage();
                    $messageType = "error";
                }
            }
        }
    }
}

$totalAdmins = 0;
$activeAdmins = 0;
$suspendedAdmins = 0;
$administrators = [];

try {
    $totalAdmins = (int) $pdo->query("
        SELECT COUNT(*)
        FROM ADMINISTRATION
        WHERE admin_level = 'super_admin'
    ")->fetchColumn();

    $activeAdmins = (int) $pdo->query("
        SELECT COUNT(*)
        FROM ADMINISTRATION a
        INNER JOIN `USER` u ON u.user_id = a.user_id
        WHERE a.admin_level = 'super_admin'
          AND u.account_status = 'active'
    ")->fetchColumn();

    $suspendedAdmins = (int) $pdo->query("
        SELECT COUNT(*)
        FROM ADMINISTRATION a
        INNER JOIN `USER` u ON u.user_id = a.user_id
        WHERE a.admin_level = 'super_admin'
          AND u.account_status = 'suspended'
    ")->fetchColumn();

    $stmt = $pdo->query("
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.account_status,
            u.created_at,
            a.department,
            a.assigned_date
        FROM ADMINISTRATION a
        INNER JOIN `USER` u ON u.user_id = a.user_id
        WHERE a.admin_level = 'super_admin'
        ORDER BY a.assigned_date DESC, u.user_id DESC
    ");

    $administrators = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    $message = "Unable to load Super Admin records. Check your database structure.";
    $messageType = "error";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admins | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .super-content {
            padding: 28px 34px;
        }

        .super-heading {
            margin-bottom: 25px;
        }

        .super-heading h2 {
            color: #03045E;
            font-size: 27px;
            margin-bottom: 7px;
        }

        .super-heading p {
            color: #718096;
            font-size: 14px;
        }

        .super-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }

        .super-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 22px;
        }

        .super-stat span {
            color: #718096;
            font-size: 14px;
        }

        .super-stat strong {
            display: block;
            color: #03045E;
            font-size: 30px;
            margin-top: 10px;
        }

        .super-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            margin-bottom: 25px;
            overflow: hidden;
        }

        .super-panel-header {
            padding: 20px 23px;
            border-bottom: 1px solid #E2E8F0;
        }

        .super-panel-header h3 {
            color: #03045E;
            font-size: 19px;
        }

        .super-panel-header p {
            color: #718096;
            font-size: 13px;
            margin-top: 6px;
        }

        .super-form {
            padding: 24px;
        }

        .super-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .super-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .super-field label {
            color: #263445;
            font-size: 13px;
            font-weight: 600;
        }

        .super-field input {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #DCE4EC;
            border-radius: 7px;
            font-size: 14px;
            box-sizing: border-box;
            outline: none;
        }

        .super-field input:focus {
            border-color: #0077B6;
            box-shadow: 0 0 0 3px rgba(0, 119, 182, 0.1);
        }

        .super-form-actions {
            margin-top: 22px;
        }

        .super-add-button {
            background: #0077B6;
            color: #FFFFFF;
            border: none;
            border-radius: 7px;
            padding: 11px 20px;
            font-weight: 600;
            cursor: pointer;
        }

        .super-add-button:hover {
            background: #023E8A;
        }

        .super-table-wrapper {
            overflow-x: auto;
        }

        .super-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        .super-table th {
            background: #F5F8FA;
            color: #718096;
            text-align: left;
            padding: 16px;
            font-size: 12px;
            text-transform: uppercase;
        }

        .super-table td {
            padding: 17px 16px;
            border-top: 1px solid #E2E8F0;
            font-size: 14px;
            color: #263445;
        }

        .super-person {
            color: #03045E;
            font-weight: 600;
        }

        .super-email {
            color: #718096;
            font-size: 12px;
            margin-top: 5px;
        }

        .super-status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .super-status.active {
            background: #DCFCE7;
            color: #15803D;
        }

        .super-status.suspended {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .super-action {
            border: none;
            border-radius: 6px;
            padding: 8px 12px;
            cursor: pointer;
            font-weight: 600;
        }

        .super-action.suspend {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .super-action.activate {
            background: #DCFCE7;
            color: #15803D;
        }

        .super-alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .super-alert.success {
            background: #DCFCE7;
            color: #166534;
        }

        .super-alert.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .super-empty {
            text-align: center;
            padding: 30px;
            color: #718096;
        }

        @media (max-width: 768px) {
            .super-content {
                padding: 20px;
            }

            .super-stats,
            .super-form-grid {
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
            <a href="users.php" class="sidebar-link"><span>♙</span> All Users</a>
            <a href="freelancers.php" class="sidebar-link"><span>♧</span> Freelancers</a>
            <a href="clients.php" class="sidebar-link"><span>♧</span> Clients</a>
            <a href="projects.php" class="sidebar-link"><span>▣</span> Projects</a>
            <a href="payments.php" class="sidebar-link"><span>▤</span> Payments</a>
            <a href="reviews.php" class="sidebar-link"><span>☆</span> Reviews</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>
            <a href="management.php" class="sidebar-link"><span>♙</span> Management</a>
            <a href="administrators.php" class="sidebar-link active"><span>♜</span> Super Admins</a>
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
                <span class="breadcrumb">Administration / Super Admins</span>
                <h1>Super Admin Management</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status"><span></span> System Administrator</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            </div>
        </header>

        <section class="super-content">

            <div class="super-heading">
                <h2>Super Administrators</h2>
                <p>Create and manage users with full platform administration privileges.</p>
            </div>

            <?php if ($message): ?>
                <div class="super-alert <?= e($messageType) ?>">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <section class="super-stats">

                <div class="super-stat">
                    <span>Total Super Admins</span>
                    <strong><?= number_format($totalAdmins) ?></strong>
                </div>

                <div class="super-stat">
                    <span>Active Accounts</span>
                    <strong><?= number_format($activeAdmins) ?></strong>
                </div>

                <div class="super-stat">
                    <span>Suspended Accounts</span>
                    <strong><?= number_format($suspendedAdmins) ?></strong>
                </div>

            </section>

            <section class="super-panel">

                <div class="super-panel-header">
                    <h3>Add Super Admin</h3>
                    <p>Create another account with full system administration privileges.</p>
                </div>

                <form method="POST" class="super-form">

                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="add">

                    <div class="super-form-grid">

                        <div class="super-field">
                            <label for="full_name">Full Name</label>
                            <input type="text" id="full_name" name="full_name" maxlength="100" required>
                        </div>

                        <div class="super-field">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" maxlength="255" required>
                        </div>

                        <div class="super-field">
                            <label for="password">Temporary Password</label>
                            <input type="password" id="password" name="password" minlength="8" required>
                        </div>

                    </div>

                    <div class="super-form-actions">
                        <button type="submit" class="super-add-button">
                            + Create Super Admin
                        </button>
                    </div>

                </form>

            </section>

            <section class="super-panel">

                <div class="super-panel-header">
                    <h3>Registered Super Admins</h3>
                    <p>Manage existing Super Administrator accounts.</p>
                </div>

                <div class="super-table-wrapper">

                    <table class="super-table">

                        <thead>
                            <tr>
                                <th>Administrator</th>
                                <th>Department</th>
                                <th>Assigned Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($administrators)): ?>

                                <tr>
                                    <td colspan="5" class="super-empty">
                                        No Super Admin accounts found.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($administrators as $admin): ?>

                                    <tr>
                                        <td>
                                            <div class="super-person">
                                                <?= e($admin["full_name"]) ?>
                                            </div>
                                            <div class="super-email">
                                                <?= e($admin["email"]) ?>
                                            </div>
                                        </td>

                                        <td><?= e($admin["department"]) ?></td>

                                        <td><?= e(date("d M Y", strtotime($admin["assigned_date"]))) ?></td>

                                        <td>
                                            <span class="super-status <?= e($admin["account_status"]) ?>">
                                                <?= e(ucfirst($admin["account_status"])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if ((int) $admin["user_id"] === $currentUserId): ?>

                                                Current account

                                            <?php else: ?>

                                                <form method="POST" onsubmit="return confirm('Are you sure you want to change this Super Admin account status?');">

                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="status">
                                                    <input type="hidden" name="user_id" value="<?= (int) $admin["user_id"] ?>">
                                                    <input type="hidden" name="new_status" value="<?= $admin["account_status"] === "active" ? "suspended" : "active" ?>">

                                                    <button type="submit" class="super-action <?= $admin["account_status"] === "active" ? "suspend" : "activate" ?>">
                                                        <?= $admin["account_status"] === "active" ? "Suspend" : "Activate" ?>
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
            <span>Super Admin Control</span>
        </footer>

    </main>

</div>

</body>
</html>
