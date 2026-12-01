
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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $message = "Invalid security token. Please refresh the page.";
        $messageType = "error";
    } elseif (($_POST["action"] ?? "") === "delete") {
        $reviewId = filter_var($_POST["review_id"] ?? "", FILTER_VALIDATE_INT);

        if (!$reviewId) {
            $message = "Invalid review selected.";
            $messageType = "error";
        } else {
            try {
                $stmt = $pdo->prepare("
                    DELETE FROM REVIEW
                    WHERE review_id = ?
                ");

                $stmt->execute([$reviewId]);

                $message = $stmt->rowCount() > 0
                    ? "Review deleted successfully."
                    : "Review was not found.";

            } catch (PDOException $ex) {
                $message = "Unable to delete this review.";
                $messageType = "error";
            }
        }
    }
}

$search = trim($_GET["search"] ?? "");
$ratingFilter = $_GET["rating"] ?? "";

$totalReviews = 0;
$averageRating = 0;
$fiveStarReviews = 0;
$reviews = [];

try {
    $totalReviews = (int) $pdo->query("
        SELECT COUNT(*) FROM REVIEW
    ")->fetchColumn();

    $averageRating = (float) $pdo->query("
        SELECT COALESCE(AVG(rating), 0)
        FROM REVIEW
    ")->fetchColumn();

    $fiveStarReviews = (int) $pdo->query("
        SELECT COUNT(*)
        FROM REVIEW
        WHERE rating = 5
    ")->fetchColumn();

    $sql = "
        SELECT
            r.review_id,
            r.assignment_id,
            r.rating,
            r.review_comment,
            r.review_date,
            reviewer.full_name AS reviewer_name,
            reviewed.full_name AS reviewed_name
        FROM REVIEW r
        INNER JOIN `USER` reviewer
            ON reviewer.user_id = r.reviewer_user_id
        INNER JOIN `USER` reviewed
            ON reviewed.user_id = r.reviewed_user_id
        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== "") {
        $sql .= "
            AND (
                reviewer.full_name LIKE ?
                OR reviewed.full_name LIKE ?
                OR r.review_comment LIKE ?
            )
        ";

        $term = "%" . $search . "%";
        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
    }

    if ($ratingFilter !== "" && in_array($ratingFilter, ["1", "2", "3", "4", "5"], true)) {
        $sql .= " AND r.rating = ?";
        $params[] = (int) $ratingFilter;
    }

    $sql .= " ORDER BY r.review_date DESC, r.review_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    $message = "Unable to load reviews. Check the REVIEW table and database structure.";
    $messageType = "error";
}

$adminName = $_SESSION["full_name"] ?? "System Administrator";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reviews | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .review-content {
            padding: 28px 34px;
        }

        .review-heading {
            margin-bottom: 25px;
        }

        .review-heading h2 {
            color: #03045E;
            font-size: 27px;
            margin-bottom: 7px;
        }

        .review-heading p {
            color: #718096;
            font-size: 14px;
        }

        .review-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }

        .review-stat {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 22px;
        }

        .review-stat span {
            color: #718096;
            font-size: 14px;
        }

        .review-stat strong {
            display: block;
            color: #03045E;
            font-size: 30px;
            margin-top: 10px;
        }

        .review-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            overflow: hidden;
        }

        .review-panel-header {
            padding: 20px 23px;
            border-bottom: 1px solid #E2E8F0;
        }

        .review-panel-header h3 {
            color: #03045E;
            font-size: 19px;
        }

        .review-panel-header p {
            color: #718096;
            font-size: 13px;
            margin-top: 6px;
        }

        .review-search {
            padding: 18px 22px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .review-search input,
        .review-search select {
            padding: 10px 13px;
            border: 1px solid #DCE4EC;
            border-radius: 7px;
            font-size: 14px;
        }

        .review-search input {
            flex: 1;
            min-width: 180px;
        }

        .review-button {
            border: none;
            border-radius: 7px;
            padding: 10px 16px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }

        .review-button.primary {
            background: #0077B6;
            color: #FFFFFF;
        }

        .review-button.reset {
            background: #E2E8F0;
            color: #263445;
            text-decoration: none;
        }

        .review-table-wrapper {
            overflow-x: auto;
        }

        .review-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        .review-table th {
            background: #F5F8FA;
            color: #718096;
            text-align: left;
            padding: 16px;
            font-size: 12px;
            text-transform: uppercase;
        }

        .review-table td {
            padding: 17px 16px;
            border-top: 1px solid #E2E8F0;
            color: #263445;
            font-size: 14px;
            vertical-align: top;
        }

        .review-person {
            color: #03045E;
            font-weight: 600;
        }

        .review-stars {
            color: #E6A700;
            letter-spacing: 2px;
            white-space: nowrap;
        }

        .review-comment {
            max-width: 300px;
            color: #718096;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .review-delete {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .review-alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .review-alert.success {
            background: #DCFCE7;
            color: #166534;
        }

        .review-alert.error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .review-empty {
            text-align: center;
            padding: 30px;
            color: #718096;
        }

        @media (max-width: 768px) {
            .review-content {
                padding: 20px;
            }

            .review-stats {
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
            <a href="dashboard.php" class="sidebar-link">▦ Dashboard</a>
            <a href="users.php" class="sidebar-link">♙ All Users</a>
            <a href="freelancers.php" class="sidebar-link">♧ Freelancers</a>
            <a href="clients.php" class="sidebar-link">♧ Clients</a>
            <a href="projects.php" class="sidebar-link">▣ Projects</a>
            <a href="payments.php" class="sidebar-link">▤ Payments</a>
            <a href="reviews.php" class="sidebar-link active">☆ Reviews</a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>
            <a href="management.php" class="sidebar-link">♙ Management</a>
            <a href="administrators.php" class="sidebar-link">♜ Super Admins</a>
            <a href="services.php" class="sidebar-link">✧ AI Services</a>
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
                <span class="breadcrumb">Administration / Reviews</span>
                <h1>Reviews</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status"><span></span> System Administrator</span>
                <div class="topbar-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            </div>
        </header>

        <section class="review-content">

            <div class="review-heading">
                <h2>Review Management</h2>
                <p>Monitor customer feedback and ratings across the platform.</p>
            </div>

            <?php if ($message): ?>
                <div class="review-alert <?= e($messageType) ?>">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <div class="review-stats">

                <div class="review-stat">
                    <span>Total Reviews</span>
                    <strong><?= number_format($totalReviews) ?></strong>
                </div>

                <div class="review-stat">
                    <span>Average Rating</span>
                    <strong><?= number_format($averageRating, 1) ?> / 5</strong>
                </div>

                <div class="review-stat">
                    <span>Five-Star Reviews</span>
                    <strong><?= number_format($fiveStarReviews) ?></strong>
                </div>

            </div>

            <section class="review-panel">

                <div class="review-panel-header">
                    <h3>Platform Reviews</h3>
                    <p>Review feedback submitted by clients and freelancers.</p>
                </div>

                <form method="GET" class="review-search">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search people or review comments..."
                        value="<?= e($search) ?>"
                    >

                    <select name="rating">
                        <option value="">All Ratings</option>
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?= $i ?>" <?= $ratingFilter === (string) $i ? "selected" : "" ?>>
                                <?= $i ?> Star<?= $i > 1 ? "s" : "" ?>
                            </option>
                        <?php endfor; ?>
                    </select>

                    <button type="submit" class="review-button primary">Search</button>
                    <a href="reviews.php" class="review-button reset">Reset</a>

                </form>

                <div class="review-table-wrapper">

                    <table class="review-table">

                        <thead>
                            <tr>
                                <th>Review ID</th>
                                <th>Reviewer</th>
                                <th>Reviewed User</th>
                                <th>Assignment</th>
                                <th>Rating</th>
                                <th>Comment</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($reviews)): ?>

                                <tr>
                                    <td colspan="8" class="review-empty">
                                        No reviews found.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($reviews as $review): ?>

                                    <tr>

                                        <td>#<?= (int) $review["review_id"] ?></td>

                                        <td>
                                            <div class="review-person">
                                                <?= e($review["reviewer_name"]) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="review-person">
                                                <?= e($review["reviewed_name"]) ?>
                                            </div>
                                        </td>

                                        <td>#<?= (int) $review["assignment_id"] ?></td>

                                        <td>
                                            <div class="review-stars">
                                                <?= str_repeat("★", (int) $review["rating"]) ?><?= str_repeat("☆", max(0, 5 - (int) $review["rating"])) ?>
                                            </div>
                                            <?= (int) $review["rating"] ?>/5
                                        </td>

                                        <td>
                                            <div class="review-comment">
                                                <?= e($review["review_comment"] ?: "No comment provided") ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= e(date("d M Y", strtotime($review["review_date"]))) ?>
                                        </td>

                                        <td>
                                            <form method="POST" onsubmit="return confirm('Are you sure you want to permanently delete this review?');">

                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="review_id" value="<?= (int) $review["review_id"] ?>">

                                                <button type="submit" class="review-button review-delete">
                                                    Delete
                                                </button>

                                            </form>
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
            <span>Review Management</span>
        </footer>

    </main>

</div>

</body>
</html>
