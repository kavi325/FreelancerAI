
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

if (!in_array($role, ['client', 'freelancer'], true)) {
    http_response_code(403);
    exit('Access denied. A client or freelancer account is required.');
}

$roleCheck = $pdo->prepare(
    "SELECT u.user_id
     FROM `USER` u
     LEFT JOIN CLIENT c ON c.user_id = u.user_id
     LEFT JOIN FREELANCER f ON f.user_id = u.user_id
     WHERE u.user_id = ?
       AND u.account_status = 'active'
       AND " . ($role === 'client' ? "c.user_id IS NOT NULL" : "f.user_id IS NOT NULL") . "
     LIMIT 1"
);

$roleCheck->execute([$userId]);

if (!$roleCheck->fetch()) {
    http_response_code(403);
    exit('Your account is not eligible to view reviews.');
}

$summaryQuery = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_reviews,
        COALESCE(AVG(rating), 0) AS average_rating,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS five_star,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) AS four_star,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) AS three_star,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) AS two_star,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS one_star
     FROM REVIEW
     WHERE reviewed_user_id = ?"
);

$summaryQuery->execute([$userId]);
$summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);

$reviewsQuery = $pdo->prepare(
    "SELECT
        r.review_id,
        r.rating,
        r.review_comment,
        r.review_date,
        r.assignment_id,
        p.project_title,
        reviewer.full_name AS reviewer_name
     FROM REVIEW r
     INNER JOIN `USER` reviewer ON reviewer.user_id = r.reviewer_user_id
     INNER JOIN ASSIGNMENT a ON a.assignment_id = r.assignment_id
     INNER JOIN PROPOSAL pr ON pr.proposal_id = a.proposal_id
     INNER JOIN PROJECT p ON p.project_id = pr.project_id
     WHERE r.reviewed_user_id = ?
     ORDER BY r.review_date DESC, r.review_id DESC"
);

$reviewsQuery->execute([$userId]);
$reviews = $reviewsQuery->fetchAll(PDO::FETCH_ASSOC);

$totalReviews = (int) $summary['total_reviews'];
$averageRating = (float) $summary['average_rating'];

$ratingDistribution = [
    5 => (int) $summary['five_star'],
    4 => (int) $summary['four_star'],
    3 => (int) $summary['three_star'],
    2 => (int) $summary['two_star'],
    1 => (int) $summary['one_star']
];

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$dashboardUrl = $role === 'client'
    ? '../client/dashboard.php'
    : '../freelancer/dashboard.php';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reviews | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .reviews-page {
            min-height: 80vh;
            background: #F5F8FA;
            padding: 45px 20px 60px;
        }

        .reviews-container {
            max-width: 1100px;
            margin: 0 auto;
        }

        .reviews-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 27px;
        }

        .reviews-heading h1 {
            color: #03045E;
            font-size: 29px;
            margin-bottom: 8px;
        }

        .reviews-heading p {
            color: #718096;
            font-size: 14px;
            line-height: 1.6;
        }

        .reviews-back {
            display: inline-block;
            padding: 11px 17px;
            background: #FFFFFF;
            border: 1px solid #DCE4EC;
            border-radius: 8px;
            color: #0077B6;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        .reviews-back:hover {
            background: #EAF8FC;
        }

        .review-summary {
            display: grid;
            grid-template-columns: 1.2fr 1fr 1fr;
            gap: 18px;
            margin-bottom: 30px;
        }

        .summary-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 23px;
            box-shadow: 0 3px 12px rgba(3, 4, 94, 0.035);
        }

        .summary-label {
            color: #718096;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 13px;
        }

        .average-rating {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .average-number {
            font-size: 38px;
            font-weight: 700;
            color: #03045E;
            line-height: 1;
        }

        .average-stars {
            color: #F5B301;
            font-size: 19px;
            letter-spacing: 1px;
        }

        .average-caption {
            color: #718096;
            font-size: 12px;
            margin-top: 8px;
        }

        .summary-number {
            color: #03045E;
            font-size: 32px;
            font-weight: 700;
        }

        .summary-description {
            color: #718096;
            font-size: 12px;
            margin-top: 6px;
        }

        .rating-distribution {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 25px;
            margin-bottom: 30px;
        }

        .rating-distribution h2 {
            color: #263445;
            font-size: 17px;
            margin-bottom: 22px;
        }

        .rating-row {
            display: grid;
            grid-template-columns: 45px 1fr 35px;
            align-items: center;
            gap: 12px;
            margin-bottom: 13px;
        }

        .rating-row:last-child {
            margin-bottom: 0;
        }

        .rating-label {
            color: #526174;
            font-size: 13px;
            font-weight: 600;
        }

        .rating-track {
            height: 9px;
            background: #EDF1F5;
            border-radius: 20px;
            overflow: hidden;
        }

        .rating-fill {
            height: 100%;
            background: linear-gradient(90deg, #00B4D8, #48CAE4);
            border-radius: 20px;
        }

        .rating-count {
            text-align: right;
            color: #718096;
            font-size: 12px;
        }

        .reviews-list-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 17px;
        }

        .reviews-list-heading h2 {
            color: #263445;
            font-size: 19px;
        }

        .reviews-count {
            color: #718096;
            font-size: 12px;
        }

        .review-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .review-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 23px;
            box-shadow: 0 3px 12px rgba(3, 4, 94, 0.025);
        }

        .review-card-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 17px;
        }

        .reviewer-details {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .reviewer-avatar {
            width: 43px;
            height: 43px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #E6F8FC;
            color: #0077B6;
            font-size: 17px;
            font-weight: 700;
            flex-shrink: 0;
        }

        .reviewer-name {
            color: #263445;
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .review-date {
            color: #8A96A5;
            font-size: 11px;
        }

        .review-rating {
            color: #F5B301;
            font-size: 17px;
            letter-spacing: 1px;
            white-space: nowrap;
        }

        .review-project {
            display: inline-block;
            background: #F0F7FA;
            color: #0077B6;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 13px;
        }

        .review-comment {
            color: #526174;
            font-size: 13px;
            line-height: 1.8;
            overflow-wrap: anywhere;
            white-space: pre-line;
        }

        .no-comment {
            color: #9AA5B1;
            font-size: 12px;
            font-style: italic;
        }

        .empty-reviews {
            text-align: center;
            padding: 55px 20px;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
        }

        .empty-icon {
            font-size: 42px;
            margin-bottom: 15px;
        }

        .empty-reviews h3 {
            color: #263445;
            font-size: 19px;
            margin-bottom: 9px;
        }

        .empty-reviews p {
            color: #718096;
            font-size: 13px;
            line-height: 1.7;
            max-width: 430px;
            margin: 0 auto;
        }

        @media (max-width: 800px) {
            .review-summary {
                grid-template-columns: 1fr 1fr;
            }

            .summary-card:first-child {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 600px) {
            .reviews-page {
                padding: 30px 15px 45px;
            }

            .reviews-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .review-summary {
                grid-template-columns: 1fr;
            }

            .summary-card:first-child {
                grid-column: auto;
            }

            .review-card {
                padding: 18px;
            }

            .review-card-top {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<main class="reviews-page">
    <div class="reviews-container">

        <div class="reviews-heading">
            <div>
                <h1>My Reviews</h1>
                <p>See what people you've worked with think about their experience.</p>
            </div>

            <a href="<?= e($dashboardUrl) ?>" class="reviews-back">
                ← Back to Dashboard
            </a>
        </div>

        <section class="review-summary">

            <div class="summary-card">
                <div class="summary-label">Average Rating</div>

                <div class="average-rating">
                    <span class="average-number">
                        <?= number_format($averageRating, 1) ?>
                    </span>

                    <div>
                        <div class="average-stars">
                            <?php
                            $roundedRating = (int) round($averageRating);

                            for ($i = 1; $i <= 5; $i++) {
                                echo $i <= $roundedRating ? '★' : '☆';
                            }
                            ?>
                        </div>

                        <div class="average-caption">Out of 5 stars</div>
                    </div>
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">Total Reviews</div>
                <div class="summary-number"><?= $totalReviews ?></div>
                <div class="summary-description">Reviews received</div>
            </div>

            <div class="summary-card">
                <div class="summary-label">Five-Star Reviews</div>
                <div class="summary-number"><?= $ratingDistribution[5] ?></div>
                <div class="summary-description">Excellent experiences</div>
            </div>

        </section>

        <section class="rating-distribution">

            <h2>Rating Distribution</h2>

            <?php foreach ($ratingDistribution as $rating => $count): ?>

                <?php
                $percentage = $totalReviews > 0
                    ? ($count / $totalReviews) * 100
                    : 0;
                ?>

                <div class="rating-row">
                    <span class="rating-label"><?= $rating ?> ★</span>

                    <div class="rating-track">
                        <div
                            class="rating-fill"
                            style="width: <?= number_format($percentage, 2, '.', '') ?>%;"
                        ></div>
                    </div>

                    <span class="rating-count"><?= $count ?></span>
                </div>

            <?php endforeach; ?>

        </section>

        <section>

            <div class="reviews-list-heading">
                <h2>Received Reviews</h2>
                <span class="reviews-count">
                    <?= $totalReviews ?> <?= $totalReviews === 1 ? 'review' : 'reviews' ?>
                </span>
            </div>

            <?php if (empty($reviews)): ?>

                <div class="empty-reviews">
                    <div class="empty-icon">☆</div>

                    <h3>No Reviews Yet</h3>

                    <p>
                        You haven't received any reviews yet.
                        Once someone you've worked with submits feedback,
                        it will appear here.
                    </p>
                </div>

            <?php else: ?>

                <div class="review-list">

                    <?php foreach ($reviews as $review): ?>

                        <article class="review-card">

                            <div class="review-card-top">

                                <div class="reviewer-details">

                                    <div class="reviewer-avatar">
                                        <?= e(strtoupper(substr($review['reviewer_name'], 0, 1))) ?>
                                    </div>

                                    <div>
                                        <div class="reviewer-name">
                                            <?= e($review['reviewer_name']) ?>
                                        </div>

                                        <div class="review-date">
                                            <?= e(date('F j, Y', strtotime($review['review_date']))) ?>
                                        </div>
                                    </div>

                                </div>

                                <div class="review-rating" aria-label="<?= (int) $review['rating'] ?> out of 5 stars">
                                    <?php
                                    for ($i = 1; $i <= 5; $i++) {
                                        echo $i <= (int) $review['rating'] ? '★' : '☆';
                                    }
                                    ?>
                                </div>

                            </div>

                            <div class="review-project">
                                Project: <?= e($review['project_title']) ?>
                            </div>

                            <?php if (!empty($review['review_comment'])): ?>

                                <p class="review-comment">
                                    <?= e($review['review_comment']) ?>
                                </p>

                            <?php else: ?>

                                <p class="no-comment">
                                    No written feedback was provided.
                                </p>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
