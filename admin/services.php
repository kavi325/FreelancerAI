
<?php
require_once "../includes/admin_guard.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = "";
$messageType = "success";
$editService = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $message = "Invalid security token. Refresh the page and try again.";
        $messageType = "error";
    } else {
        $action = $_POST["action"] ?? "";

        try {
            if ($action === "add" || $action === "edit") {
                $serviceName = trim($_POST["service_name"] ?? "");
                $description = trim($_POST["service_description"] ?? "");

                if ($serviceName === "") {
                    throw new Exception("Please enter a service name.");
                }

                if ($action === "add") {
                    $stmt = $pdo->prepare("
                        INSERT INTO AI_SERVICE (service_name, service_description)
                        VALUES (?, ?)
                    ");
                    $stmt->execute([$serviceName, $description]);

                    $message = "AI service added successfully.";
                } else {
                    $serviceId = filter_var($_POST["service_id"] ?? "", FILTER_VALIDATE_INT);

                    if (!$serviceId) {
                        throw new Exception("Invalid service selected.");
                    }

                    $stmt = $pdo->prepare("
                        UPDATE AI_SERVICE
                        SET service_name = ?, service_description = ?
                        WHERE service_id = ?
                    ");
                    $stmt->execute([$serviceName, $description, $serviceId]);

                    $message = "AI service updated successfully.";
                }
            } elseif ($action === "delete") {
                $serviceId = filter_var($_POST["service_id"] ?? "", FILTER_VALIDATE_INT);

                if (!$serviceId) {
                    throw new Exception("Invalid service selected.");
                }

                $stmt = $pdo->prepare("
                    DELETE FROM AI_SERVICE
                    WHERE service_id = ?
                ");
                $stmt->execute([$serviceId]);

                $message = $stmt->rowCount()
                    ? "AI service deleted successfully."
                    : "Service was not found.";
            }
        } catch (PDOException $ex) {
            $message = "Database operation failed. The service may already exist or be linked to other records.";
            $messageType = "error";
        } catch (Exception $ex) {
            $message = $ex->getMessage();
            $messageType = "error";
        }
    }
}

if (isset($_GET["edit"])) {
    $editId = filter_var($_GET["edit"], FILTER_VALIDATE_INT);

    if ($editId) {
        $stmt = $pdo->prepare("
            SELECT service_id, service_name, service_description
            FROM AI_SERVICE
            WHERE service_id = ?
        ");
        $stmt->execute([$editId]);
        $editService = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $pdo->prepare("
        SELECT service_id, service_name, service_description
        FROM AI_SERVICE
        WHERE service_name LIKE ? OR service_description LIKE ?
        ORDER BY service_id DESC
    ");
    $term = "%" . $search . "%";
    $stmt->execute([$term, $term]);
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->query("
        SELECT service_id, service_name, service_description
        FROM AI_SERVICE
        ORDER BY service_id DESC
    ");
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$totalServices = (int) $pdo->query("
    SELECT COUNT(*) FROM AI_SERVICE
")->fetchColumn();

$adminName = $_SESSION["full_name"] ?? "System Administrator";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Services | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .service-content {
            padding: 28px 34px;
        }

        .service-heading {
            margin-bottom: 25px;
        }

        .service-heading h2 {
            color: #03045E;
            font-size: 27px;
            margin-bottom: 7px;
        }

        .service-heading p {
            color: #718096;
            font-size: 14px;
        }

        .service-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .service-stat span {
            color: #718096;
            font-size: 14px;
        }

        .service-stat strong {
            display: block;
            color: #03045E;
            font-size: 30px;
            margin-top: 8px;
        }

        .service-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            margin-bottom: 25px;
            overflow: hidden;
        }

        .service-panel-header {
            padding: 20px 23px;
            border-bottom: 1px solid #E2E8F0;
        }

        .service-panel-header h3 {
            color: #03045E;
            font-size: 19px;
        }

        .service-panel-header p {
            color: #718096;
            font-size: 13px;
            margin-top: 6px;
        }

        .service-form {
            padding: 24px;
        }

        .service-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 18px;
        }

        .service-field label {
            color: #263445;
            font-size: 13px;
            font-weight: 600;
        }

        .service-field input,
        .service-field textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 11px 13px;
            border: 1px solid #DCE4EC;
            border-radius: 7px;
            font: inherit;
            font-size: 14px;
            outline: none;
        }

        .service-field textarea {
            min-height: 100px;
            resize: vertical;
        }

        .service-field input:focus,
        .service-field textarea:focus {
            border-color: #0077B6;
            box-shadow: 0 0 0 3px rgba(0, 119, 182, 0.1);
        }

        .service-button {
            border: none;
            border-radius: 7px;
            padding: 10px 18px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
            font-size: 13px;
        }

        .service-button.primary {
            background: #0077B6;
            color: #FFFFFF;
        }

        .service-button.secondary {
            background: #E2E8F0;
            color: #263445;
            margin-left: 8px;
        }

        .service-search {
            padding: 18px 22px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .service-search input {
            flex: 1;
            min-width: 180px;
            padding: 10px 13px;
            border: 1px solid #DCE4EC;
            border-radius: 7px;
            font-size: 14px;
        }

        .service-table-wrapper {
            overflow-x: auto;
        }

        .service-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .service-table th {
            background: #F5F8FA;
            color: #718096;
            text-align: left;
            padding: 15px 17px;
            font-size: 12px;
            text-transform: uppercase;
        }

        .service-table td {
            padding: 17px;
            border-top: 1px solid #E2E8F0;
            color: #263445;
            font-size: 14px;
        }

        .service-name {
            color: #03045E;
            font-weight: 600;
        }

        .service-description {
            color: #718096;
            max-width: 400px;
            line-height: 1.5;
        }

        .service-actions {
            display: flex;
            gap: 8px;
        }

        .service-edit {
            background: #E0F2FE;
            color: #0369A1;
        }

        .service-delete {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .service-alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .service-alert.success {
            background: #DCFCE7;
            color: #166534;
        }

        .service-alert.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .service-empty {
            text-align: center;
            padding: 30px;
            color: #718096;
        }

        @media (max-width: 768px) {
            .service-content {
                padding: 20px;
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
            <a href="dashboard.php" class="sidebar-link">▦ Dashboard</a>
            <a href="users.php" class="sidebar-link">♙ All Users</a>
            <a href="freelancers.php" class="sidebar-link">♧ Freelancers</a>
            <a href="clients.php" class="sidebar-link">♧ Clients</a>
            <a href="projects.php" class="sidebar-link">▣ Projects</a>
            <a href="payments.php" class="sidebar-link">▤ Payments</a>
            <a href="reviews.php" class="sidebar-link">☆ Reviews</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>
            <a href="management.php" class="sidebar-link">♙ Management</a>
            <a href="administrators.php" class="sidebar-link">♜ Super Admins</a>
            <a href="services.php" class="sidebar-link active">✧ AI Services</a>
            <a href="system_settings.php" class="sidebar-link">⚙ System Settings</a>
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
                <span class="breadcrumb">Administration / Platform Control</span>
                <h1>AI Services</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status"><span></span> System Administrator</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            </div>
        </header>

        <section class="service-content">

            <div class="service-heading">
                <h2>AI Service Management</h2>
                <p>Manage the AI services available on the FreelancerAI platform.</p>
            </div>

            <?php if ($message): ?>
                <div class="service-alert <?= e($messageType) ?>">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <div class="service-stat">
                <span>Total Registered AI Services</span>
                <strong><?= number_format($totalServices) ?></strong>
            </div>

            <section class="service-panel">

                <div class="service-panel-header">
                    <h3><?= $editService ? "Edit AI Service" : "Add New AI Service" ?></h3>
                    <p>Enter the service name and a short description.</p>
                </div>

                <form method="POST" class="service-form">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                    <input type="hidden" name="action" value="<?= $editService ? "edit" : "add" ?>">

                    <?php if ($editService): ?>
                        <input type="hidden" name="service_id" value="<?= (int) $editService["service_id"] ?>">
                    <?php endif; ?>

                    <div class="service-field">
                        <label for="service_name">Service Name</label>
                        <input
                            type="text"
                            id="service_name"
                            name="service_name"
                            maxlength="255"
                            placeholder="Example: AI Content Generation"
                            value="<?= e($editService["service_name"] ?? "") ?>"
                            required
                        >
                    </div>

                    <div class="service-field">
                        <label for="service_description">Service Description</label>
                        <textarea
                            id="service_description"
                            name="service_description"
                            placeholder="Describe what this AI service does..."
                        ><?= e($editService["service_description"] ?? "") ?></textarea>
                    </div>

                    <button type="submit" class="service-button primary">
                        <?= $editService ? "Save Changes" : "+ Add AI Service" ?>
                    </button>

                    <?php if ($editService): ?>
                        <a href="services.php" class="service-button secondary">Cancel</a>
                    <?php endif; ?>

                </form>

            </section>

            <section class="service-panel">

                <div class="service-panel-header">
                    <h3>Registered AI Services</h3>
                    <p>View, search, edit and manage existing services.</p>
                </div>

                <form method="GET" class="service-search">
                    <input
                        type="text"
                        name="search"
                        placeholder="Search by service name or description..."
                        value="<?= e($search) ?>"
                    >
                    <button type="submit" class="service-button primary">Search</button>
                    <a href="services.php" class="service-button secondary">Reset</a>
                </form>

                <div class="service-table-wrapper">

                    <table class="service-table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Service Name</th>
                                <th>Description</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($services)): ?>

                                <tr>
                                    <td colspan="4" class="service-empty">
                                        No AI services found.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($services as $service): ?>

                                    <tr>
                                        <td>#<?= (int) $service["service_id"] ?></td>

                                        <td>
                                            <div class="service-name">
                                                <?= e($service["service_name"]) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="service-description">
                                                <?= e($service["service_description"]) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="service-actions">

                                                <a
                                                    href="services.php?edit=<?= (int) $service["service_id"] ?>"
                                                    class="service-button service-edit"
                                                >
                                                    Edit
                                                </a>

                                                <form method="POST" onsubmit="return confirm('Are you sure you want to delete this AI service?');">

                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="service_id" value="<?= (int) $service["service_id"] ?>">

                                                    <button type="submit" class="service-button service-delete">
                                                        Delete
                                                    </button>

                                                </form>

                                            </div>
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
            <span>AI Service Management</span>
        </footer>

    </main>

</div>

</body>
</html>
