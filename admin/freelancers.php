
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
$databaseError = "";
$freelancers = [];
$availabilityOptions = [];

$search = trim($_GET["search"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");
$availabilityFilter = trim($_GET["availability"] ?? "");

$page = max(1, (int) ($_GET["page"] ?? 1));
$perPage = 10;
$totalPages = 1;
$filteredFreelancers = 0;
$totalFreelancers = 0;
$activeFreelancers = 0;
$availableFreelancers = 0;

function e($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

function freelancerPageUrl($pageNumber) {
    $query = $_GET;
    $query["page"] = $pageNumber;
    return "freelancers.php?" . http_build_query($query);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrfToken, $submittedToken)) {
        $message = "Invalid security token. Please refresh the page and try again.";
        $messageType = "error";
    } else {
        $userId = filter_var($_POST["user_id"] ?? null, FILTER_VALIDATE_INT);
        $newStatus = $_POST["new_status"] ?? "";

        if (!$userId || !in_array($newStatus, ["active", "inactive"], true)) {
            $message = "Invalid account update request.";
            $messageType = "error";
        } else {
            try {
                $updateStmt = $pdo->prepare("
                    UPDATE `USER`
                    SET account_status = :status
                    WHERE user_id = :user_id
                    AND EXISTS (
                        SELECT 1
                        FROM FREELANCER f
                        WHERE f.user_id = `USER`.user_id
                    )
                ");

                $updateStmt->execute([
                    ":status" => $newStatus,
                    ":user_id" => $userId
                ]);

                if ($updateStmt->rowCount() > 0) {
                    $message = "Freelancer account status updated successfully.";
                } else {
                    $message = "No account changes were made. The account may already have this status.";
                }
            } catch (PDOException $e) {
                $message = "Unable to update the freelancer account.";
                $messageType = "error";
            }
        }
    }
}

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(
        u.full_name LIKE :search_name
        OR u.email LIKE :search_email
        OR f.professional_title LIKE :search_title
        OR f.country LIKE :search_country
    )";

    $searchValue = "%" . $search . "%";
    $params[":search_name"] = $searchValue;
    $params[":search_email"] = $searchValue;
    $params[":search_title"] = $searchValue;
    $params[":search_country"] = $searchValue;
}

if (in_array($statusFilter, ["active", "inactive"], true)) {
    $where[] = "u.account_status = :account_status";
    $params[":account_status"] = $statusFilter;
}

if ($availabilityFilter !== "") {
    $where[] = "f.availability_status = :availability";
    $params[":availability"] = $availabilityFilter;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

try {
    $totalFreelancers = (int) $pdo->query("
        SELECT COUNT(*) FROM FREELANCER
    ")->fetchColumn();

    $activeFreelancers = (int) $pdo->query("
        SELECT COUNT(*)
        FROM FREELANCER f
        INNER JOIN `USER` u ON u.user_id = f.user_id
        WHERE u.account_status = 'active'
    ")->fetchColumn();

    $availableFreelancers = (int) $pdo->query("
        SELECT COUNT(*)
        FROM FREELANCER
        WHERE LOWER(availability_status) = 'available'
    ")->fetchColumn();

    $availabilityStmt = $pdo->query("
        SELECT DISTINCT availability_status
        FROM FREELANCER
        WHERE availability_status IS NOT NULL
        AND availability_status <> ''
        ORDER BY availability_status
    ");

    $availabilityOptions = $availabilityStmt->fetchAll(PDO::FETCH_COLUMN);

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM FREELANCER f
        INNER JOIN `USER` u ON u.user_id = f.user_id
        $whereSql
    ");

    $countStmt->execute($params);
    $filteredFreelancers = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($filteredFreelancers / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $freelancersStmt = $pdo->prepare("
        SELECT
            f.user_id,
            u.full_name,
            u.email,
            u.account_status,
            u.created_at,
            f.professional_title,
            f.biography,
            f.experience_years,
            f.hourly_rate,
            f.country,
            f.availability_status,
            (
                SELECT GROUP_CONCAT(
                    s.skill_name
                    ORDER BY s.skill_name
                    SEPARATOR ', '
                )
                FROM FREELANCER_SKILL fs
                INNER JOIN AI_SKILL s ON s.skill_id = fs.skill_id
                WHERE fs.user_id = f.user_id
            ) AS skills
        FROM FREELANCER f
        INNER JOIN `USER` u ON u.user_id = f.user_id
        $whereSql
        ORDER BY u.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");

    $freelancersStmt->execute($params);
    $freelancers = $freelancersStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $databaseError = "Unable to load freelancer information. Please check the database connection and table structure.";
    $freelancers = [];
    $totalFreelancers = 0;
    $activeFreelancers = 0;
    $availableFreelancers = 0;
    $filteredFreelancers = 0;
    $totalPages = 1;
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Freelancers | FreelancerAI Administration</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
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
            <a href="freelancers.php" class="sidebar-link active"><span>♧</span> Freelancers</a>
            <a href="clients.php" class="sidebar-link"><span>♧</span> Clients</a>
            <a href="projects.php" class="sidebar-link"><span>▣</span> Projects</a>
            <a href="proposals.php" class="sidebar-link"><span>▤</span> Proposals</a>
            <a href="assignments.php" class="sidebar-link"><span>▧</span> Assignments</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>
            <a href="management.php" class="sidebar-link"><span>♙</span> Management</a>
            <a href="administrators.php" class="sidebar-link"><span>♜</span> Super Admins</a>
            <a href="services.php" class="sidebar-link"><span>✧</span> AI Services</a>
            <a href="skills.php" class="sidebar-link"><span>◇</span> AI Skills</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">FINANCIAL CONTROL</span>
            <a href="payments.php" class="sidebar-link"><span>▤</span> Payments</a>
            <a href="reviews.php" class="sidebar-link"><span>☆</span> Reviews</a>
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
                <span class="breadcrumb">Administration / Freelancer Management</span>
                <h1>Freelancers</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status"><span></span> System Administrator</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            </div>
        </header>

        <section class="users-welcome">
            <div>
                <span class="welcome-tag">PROFESSIONAL NETWORK CONTROL</span>
                <h2>Freelancer Management</h2>
                <p>Review freelancer profiles, professional skills and account availability across FreelancerAI.</p>
            </div>
            <div class="users-welcome-icon">♧</div>
        </section>

        <?php if ($message !== ""): ?>
            <div class="users-alert <?= $messageType === "error" ? "users-alert-error" : "users-alert-success" ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($databaseError !== ""): ?>
            <div class="database-warning"><?= e($databaseError) ?></div>
        <?php endif; ?>

        <section class="users-stats">
            <div class="users-stat-card">
                <span>Total Freelancers</span>
                <strong><?= number_format($totalFreelancers) ?></strong>
                <small>Registered professional profiles</small>
            </div>

            <div class="users-stat-card">
                <span>Active Accounts</span>
                <strong class="users-stat-green"><?= number_format($activeFreelancers) ?></strong>
                <small>Freelancers with active accounts</small>
            </div>

            <div class="users-stat-card">
                <span>Available Freelancers</span>
                <strong><?= number_format($availableFreelancers) ?></strong>
                <small>Profiles marked as available</small>
            </div>
        </section>

        <section class="dashboard-section">

            <div class="section-heading">
                <div>
                    <h2>Registered Freelancers</h2>
                    <p>Search, review and manage professional accounts.</p>
                </div>
                <span class="users-result-count"><?= number_format($filteredFreelancers) ?> results</span>
            </div>

            <form method="GET" action="freelancers.php" class="users-filter-form">

                <div class="users-search">
                    <label for="search">Search freelancers</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        placeholder="Name, email, title or country"
                        value="<?= e($search) ?>"
                    >
                </div>

                <div class="users-filter">
                    <label for="status">Account status</label>
                    <select id="status" name="status">
                        <option value="">All statuses</option>
                        <option value="active" <?= $statusFilter === "active" ? "selected" : "" ?>>Active</option>
                        <option value="inactive" <?= $statusFilter === "inactive" ? "selected" : "" ?>>Inactive</option>
                    </select>
                </div>

                <div class="users-filter">
                    <label for="availability">Availability</label>
                    <select id="availability" name="availability">
                        <option value="">All availability</option>
                        <?php foreach ($availabilityOptions as $option): ?>
                            <option value="<?= e($option) ?>" <?= $availabilityFilter === $option ? "selected" : "" ?>>
                                <?= e(ucfirst($option)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="users-filter-actions">
                    <button type="submit" class="users-button">Apply Filters</button>
                    <a href="freelancers.php" class="users-reset-button">Reset</a>
                </div>

            </form>

            <div class="users-table-container">
                <table class="users-table">
                    <thead>
                        <tr>
                            <th>FREELANCER</th>
                            <th>PROFESSIONAL DETAILS</th>
                            <th>SKILLS</th>
                            <th>HOURLY RATE</th>
                            <th>AVAILABILITY</th>
                            <th>ACCOUNT</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($freelancers)): ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    No freelancers found matching your search.
                                </td>
                            </tr>
                        <?php else: ?>

                            <?php foreach ($freelancers as $freelancer): ?>
                                <tr>
                                    <td>
                                        <div class="freelancer-name">
                                            <strong><?= e($freelancer["full_name"]) ?></strong>
                                            <small><?= e($freelancer["email"]) ?></small>
                                            <small>ID: <?= e($freelancer["user_id"]) ?></small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="freelancer-details">
                                            <strong><?= e($freelancer["professional_title"]) ?></strong>
                                            <small><?= e($freelancer["country"]) ?></small>
                                            <small><?= e(number_format((float) $freelancer["experience_years"], 1)) ?> years experience</small>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="freelancer-skills">
                                            <?= e($freelancer["skills"] ?: "No skills added") ?>
                                        </span>
                                    </td>

                                    <td>
                                        <strong>Rs. <?= number_format((float) $freelancer["hourly_rate"], 2) ?></strong>
                                    </td>

                                    <td>
                                        <span class="freelancer-availability">
                                            <?= e(ucfirst($freelancer["availability_status"])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= $freelancer["account_status"] === "active" ? "status-active" : "status-inactive" ?>">
                                            <?= e(ucfirst($freelancer["account_status"])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            class="freelancer-view-button"
                                            href="freelancers.php?view=<?= e($freelancer["user_id"]) ?><?= $search !== "" ? "&search=" . urlencode($search) : "" ?>"
                                        >View</a>

                                        <?php if ($freelancer["account_status"] === "active"): ?>
                                            <form method="POST" action="freelancers.php" onsubmit="return confirm('Deactivate this freelancer account?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="user_id" value="<?= e($freelancer["user_id"]) ?>">
                                                <input type="hidden" name="new_status" value="inactive">
                                                <button type="submit" class="users-action-button deactivate-button">Deactivate</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" action="freelancers.php" onsubmit="return confirm('Activate this freelancer account?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="user_id" value="<?= e($freelancer["user_id"]) ?>">
                                                <input type="hidden" name="new_status" value="active">
                                                <button type="submit" class="users-action-button activate-button">Activate</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>
            </div>

            <div class="users-pagination">
                <span>Page <?= $page ?> of <?= $totalPages ?></span>

                <div>
                    <?php if ($page > 1): ?>
                        <a href="<?= e(freelancerPageUrl($page - 1)) ?>">← Previous</a>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e(freelancerPageUrl($page + 1)) ?>">Next →</a>
                    <?php endif; ?>
                </div>
            </div>

        </section>

        <?php
        $selectedFreelancer = null;

        if (isset($_GET["view"]) && ctype_digit((string) $_GET["view"])) {
            foreach ($freelancers as $item) {
                if ((int) $item["user_id"] === (int) $_GET["view"]) {
                    $selectedFreelancer = $item;
                    break;
                }
            }

            if (!$selectedFreelancer) {
                $viewStmt = $pdo->prepare("
                    SELECT
                        f.user_id,
                        u.full_name,
                        u.email,
                        u.account_status,
                        f.professional_title,
                        f.biography,
                        f.experience_years,
                        f.hourly_rate,
                        f.country,
                        f.availability_status,
                        (
                            SELECT GROUP_CONCAT(s.skill_name SEPARATOR ', ')
                            FROM FREELANCER_SKILL fs
                            INNER JOIN AI_SKILL s ON s.skill_id = fs.skill_id
                            WHERE fs.user_id = f.user_id
                        ) AS skills
                    FROM FREELANCER f
                    INNER JOIN `USER` u ON u.user_id = f.user_id
                    WHERE f.user_id = :user_id
                ");

                $viewStmt->execute([":user_id" => (int) $_GET["view"]]);
                $selectedFreelancer = $viewStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        }
        ?>

        <?php if ($selectedFreelancer): ?>
            <section class="freelancer-profile-panel" id="freelancer-profile">
                <div class="section-heading">
                    <div>
                        <h2>Freelancer Profile</h2>
                        <p>Professional information and profile details.</p>
                    </div>
                    <a href="freelancers.php" class="users-reset-button">Close</a>
                </div>

                <div class="freelancer-profile-grid">
                    <div>
                        <span>Full Name</span>
                        <strong><?= e($selectedFreelancer["full_name"]) ?></strong>
                    </div>

                    <div>
                        <span>Email Address</span>
                        <strong><?= e($selectedFreelancer["email"]) ?></strong>
                    </div>

                    <div>
                        <span>Professional Title</span>
                        <strong><?= e($selectedFreelancer["professional_title"]) ?></strong>
                    </div>

                    <div>
                        <span>Country</span>
                        <strong><?= e($selectedFreelancer["country"]) ?></strong>
                    </div>

                    <div>
                        <span>Experience</span>
                        <strong><?= e($selectedFreelancer["experience_years"]) ?> years</strong>
                    </div>

                    <div>
                        <span>Hourly Rate</span>
                        <strong>Rs. <?= number_format((float) $selectedFreelancer["hourly_rate"], 2) ?></strong>
                    </div>

                    <div>
                        <span>Availability</span>
                        <strong><?= e($selectedFreelancer["availability_status"]) ?></strong>
                    </div>

                    <div>
                        <span>Account Status</span>
                        <strong><?= e($selectedFreelancer["account_status"]) ?></strong>
                    </div>

                    <div class="freelancer-profile-full">
                        <span>Skills</span>
                        <strong><?= e($selectedFreelancer["skills"] ?: "No skills added") ?></strong>
                    </div>

                    <div class="freelancer-profile-full">
                        <span>Biography</span>
                        <p><?= nl2br(e($selectedFreelancer["biography"] ?: "No biography provided.")) ?></p>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>Freelancer Management</span>
        </footer>

    </main>
</div>

</body>
</html>
