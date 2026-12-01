
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["user_id"], $_POST["action"])) {
    $userId = (int) $_POST["user_id"];
    $action = $_POST["action"];

    if ($userId > 0 && in_array($action, ["activate", "deactivate"], true)) {
        $newStatus = $action === "activate" ? "active" : "inactive";

        try {
            $check = $pdo->prepare("
                SELECT u.user_id
                FROM `USER` u
                INNER JOIN CLIENT c ON c.user_id = u.user_id
                WHERE u.user_id = ?
            ");
            $check->execute([$userId]);

            if ($check->fetch()) {
                $update = $pdo->prepare("
                    UPDATE `USER`
                    SET account_status = ?
                    WHERE user_id = ?
                ");
                $update->execute([$newStatus, $userId]);

                $message = "Client account updated successfully.";
                $messageType = "success";
            }
        } catch (PDOException $e) {
            $message = "Unable to update the client account.";
            $messageType = "error";
        }
    }
}

$totalClients = 0;
$activeClients = 0;
$inactiveClients = 0;
$clients = [];

try {
    $totalClients = (int) $pdo->query("
        SELECT COUNT(*)
        FROM CLIENT
    ")->fetchColumn();

    $activeClients = (int) $pdo->query("
        SELECT COUNT(*)
        FROM CLIENT c
        INNER JOIN `USER` u ON u.user_id = c.user_id
        WHERE u.account_status = 'active'
    ")->fetchColumn();

    $inactiveClients = $totalClients - $activeClients;

    $stmt = $pdo->query("
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.account_status,
            u.created_at,
            c.organization_name,
            c.country
        FROM CLIENT c
        INNER JOIN `USER` u ON u.user_id = c.user_id
        ORDER BY u.created_at DESC
    ");

    $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Unable to load client information. Please check the database.";
    $messageType = "error";
}

function escapeClient($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Clients | FreelancerAI Administration</title>

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .clients-content {
            padding: 28px 34px;
        }

        .clients-heading {
            margin-bottom: 25px;
        }

        .clients-heading h1 {
            color: #03045E;
            font-size: 28px;
            margin-bottom: 8px;
        }

        .clients-heading p {
            color: #718096;
            font-size: 14px;
        }

        .client-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .client-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 22px;
        }

        .client-stat span {
            color: #718096;
            font-size: 14px;
        }

        .client-stat h2 {
            color: #03045E;
            font-size: 30px;
            margin-top: 10px;
        }

        .clients-table-container {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            overflow-x: auto;
        }

        .clients-table-header {
            padding: 22px;
            border-bottom: 1px solid #E2E8F0;
        }

        .clients-table-header h2 {
            color: #03045E;
            font-size: 19px;
        }

        .clients-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        .clients-table th {
            background: #F5F8FA;
            color: #718096;
            text-align: left;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 17px 20px;
        }

        .clients-table td {
            padding: 18px 20px;
            border-top: 1px solid #E2E8F0;
            color: #263445;
            font-size: 14px;
        }

        .client-name {
            font-weight: 600;
            color: #03045E;
        }

        .client-email {
            color: #718096;
            margin-top: 5px;
            font-size: 13px;
        }

        .client-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .client-status.status-active {
            background: #DCFCE7;
            color: #15803D;
        }

        .client-status.status-inactive {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .client-action {
            border: none;
            border-radius: 6px;
            padding: 8px 13px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
        }

        .activate-button {
            background: #DCFCE7;
            color: #15803D;
        }

        .deactivate-button {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .client-action:hover {
            opacity: 0.8;
        }

        .client-message {
            padding: 13px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .client-message.success {
            background: #DCFCE7;
            color: #166534;
        }

        .client-message.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .empty-clients {
            padding: 35px;
            text-align: center;
            color: #718096;
        }

        @media (max-width: 768px) {
            .clients-content {
                padding: 20px;
            }

            .client-stats {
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

            <a href="dashboard.php" class="sidebar-link">
                <span>▦</span>Dashboard
            </a>

            <a href="users.php" class="sidebar-link">
                <span>♟</span>All Users
            </a>

            <a href="freelancers.php" class="sidebar-link">
                <span>♧</span>Freelancers
            </a>

            <a href="clients.php" class="sidebar-link active">
                <span>♧</span>Clients
            </a>

            <a href="projects.php" class="sidebar-link">
                <span>▣</span>Projects
            </a>

        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>

            <a href="management.php" class="sidebar-link">
                <span>♙</span>Management
            </a>

            <a href="administrators.php" class="sidebar-link">
                <span>♜</span>Super Admins
            </a>

            <a href="services.php" class="sidebar-link">
                <span>✧</span>AI Services
            </a>


            
            <a href="payments.php" class="sidebar-link">
                <span>▤</span>Payments
            </a>

            <a href="reviews.php" class="sidebar-link">
                <span>☆</span>Reviews
            </a>

            <a href="system_settings.php" class="sidebar-link">
                <span>⚙</span>System Settings
            </a>
        </div>

    </aside>

    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <div class="breadcrumb">
                    Administration / Client Management
                </div>

                <h1>Clients</h1>
            </div>

            <div class="topbar-right">

                <div class="admin-status">
                    <span></span>
                    System Administrator
                </div>

                <div class="topbar-avatar">S</div>

            </div>

        </header>

        <section class="clients-content">

            <div class="clients-heading">
                <h1>Client Management</h1>
                <p>View and manage registered FreelancerAI clients.</p>
            </div>

            <?php if ($message): ?>
                <div class="client-message <?= escapeClient($messageType) ?>">
                    <?= escapeClient($message) ?>
                </div>
            <?php endif; ?>

            <div class="client-stats">

                <div class="client-stat">
                    <span>Total Clients</span>
                    <h2><?= $totalClients ?></h2>
                </div>

                <div class="client-stat">
                    <span>Active Clients</span>
                    <h2><?= $activeClients ?></h2>
                </div>

                <div class="client-stat">
                    <span>Inactive Clients</span>
                    <h2><?= $inactiveClients ?></h2>
                </div>

            </div>

            <div class="clients-table-container">

                <div class="clients-table-header">
                    <h2>Registered Clients</h2>
                </div>

                <table class="clients-table">

                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>Organization</th>
                            <th>Country</th>
                            <th>Registered</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($clients) > 0): ?>

                            <?php foreach ($clients as $client): ?>

                                <tr>

                                    <td>
                                        <div class="client-name">
                                            <?= escapeClient($client["full_name"]) ?>
                                        </div>

                                        <div class="client-email">
                                            <?= escapeClient($client["email"]) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= escapeClient($client["organization_name"] ?: "Individual") ?>
                                    </td>

                                    <td>
                                        <?= escapeClient($client["country"] ?: "Not specified") ?>
                                    </td>

                                    <td>
                                        <?= $client["created_at"] ? date("d M Y", strtotime($client["created_at"])) : "N/A" ?>
                                    </td>

                                    <td>
                                        <?php if ($client["account_status"] === "active"): ?>
                                            <span class="client-status status-active">
                                                Active
                                            </span>
                                        <?php else: ?>
                                            <span class="client-status status-inactive">
                                                Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <form method="POST" onsubmit="return confirm('Are you sure you want to change this client account status?');">

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?= (int) $client["user_id"] ?>"
                                            >

                                            <?php if ($client["account_status"] === "active"): ?>

                                                <button
                                                    type="submit"
                                                    name="action"
                                                    value="deactivate"
                                                    class="client-action deactivate-button"
                                                >
                                                    Deactivate
                                                </button>

                                            <?php else: ?>

                                                <button
                                                    type="submit"
                                                    name="action"
                                                    value="activate"
                                                    class="client-action activate-button"
                                                >
                                                    Activate
                                                </button>

                                            <?php endif; ?>

                                        </form>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="empty-clients">
                                    No registered clients found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>Client Management</span>
        </footer>

    </main>

</div>

</body>
</html>
