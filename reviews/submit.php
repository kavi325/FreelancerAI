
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
    exit('Access denied.');
}

if (empty($_SESSION['review_csrf'])) {
    $_SESSION['review_csrf'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
    $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
    $comment = trim($_POST['review_comment'] ?? '');

    if (!hash_equals($_SESSION['review_csrf'], $token)) {
        $message = 'Invalid request. Please refresh the page.';
        $messageType = 'error';
    } elseif (!$assignmentId || $assignmentId < 1) {
        $message = 'Please select a valid project.';
        $messageType = 'error';
    } elseif (!$rating || $rating < 1 || $rating > 5) {
        $message = 'Please select a rating between 1 and 5.';
        $messageType = 'error';
    } elseif (strlen($comment) > 5000) {
        $message = 'Your review is too long.';
        $messageType = 'error';
    } else {
        $query = $pdo->prepare(
            "SELECT
                a.assignment_id,
                pr.user_id AS freelancer_id,
                up.user_id AS client_id
             FROM ASSIGNMENT a
             INNER JOIN PROPOSAL pr ON pr.proposal_id = a.proposal_id
             INNER JOIN USER_PROJECT up ON up.project_id = pr.project_id
             WHERE a.assignment_id = ?
               AND a.assignment_status = 'completed'
               AND (pr.user_id = ? OR up.user_id = ?)
             LIMIT 1"
        );

        $query->execute([$assignmentId, $userId, $userId]);
        $assignment = $query->fetch(PDO::FETCH_ASSOC);

        if (!$assignment) {
            $message = 'You cannot review this assignment.';
            $messageType = 'error';
        } else {
            $reviewedUserId = $role === 'client'
                ? (int)$assignment['freelancer_id']
                : (int)$assignment['client_id'];

            $duplicate = $pdo->prepare(
                "SELECT review_id
                 FROM REVIEW
                 WHERE assignment_id = ?
                   AND reviewer_user_id = ?
                 LIMIT 1"
            );

            $duplicate->execute([$assignmentId, $userId]);

            if ($duplicate->fetch()) {
                $message = 'You have already reviewed this assignment.';
                $messageType = 'error';
            } else {
                try {
                    $insert = $pdo->prepare(
                        "INSERT INTO REVIEW
                            (assignment_id, reviewer_user_id, reviewed_user_id, rating, review_comment)
                         VALUES (?, ?, ?, ?, ?)"
                    );

                    $insert->execute([
                        $assignmentId,
                        $userId,
                        $reviewedUserId,
                        $rating,
                        $comment !== '' ? $comment : null
                    ]);

                    $_SESSION['review_csrf'] = bin2hex(random_bytes(32));

                    $message = 'Your review was submitted successfully!';
                    $messageType = 'success';
                } catch (PDOException $exception) {
                    $message = 'Unable to submit your review. Please try again.';
                    $messageType = 'error';
                }
            }
        }
    }
}

if ($role === 'client') {
    $assignmentsQuery = $pdo->prepare(
        "SELECT
            a.assignment_id,
            p.project_title,
            u.full_name AS reviewed_name
         FROM ASSIGNMENT a
         INNER JOIN PROPOSAL pr ON pr.proposal_id = a.proposal_id
         INNER JOIN PROJECT p ON p.project_id = pr.project_id
         INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
         INNER JOIN `USER` u ON u.user_id = pr.user_id
         WHERE up.user_id = ?
           AND a.assignment_status = 'completed'
           AND NOT EXISTS (
               SELECT 1 FROM REVIEW r
               WHERE r.assignment_id = a.assignment_id
                 AND r.reviewer_user_id = ?
           )
         ORDER BY a.completion_date DESC"
    );
} else {
    $assignmentsQuery = $pdo->prepare(
        "SELECT
            a.assignment_id,
            p.project_title,
            u.full_name AS reviewed_name
         FROM ASSIGNMENT a
         INNER JOIN PROPOSAL pr ON pr.proposal_id = a.proposal_id
         INNER JOIN PROJECT p ON p.project_id = pr.project_id
         INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
         INNER JOIN `USER` u ON u.user_id = up.user_id
         WHERE pr.user_id = ?
           AND a.assignment_status = 'completed'
           AND NOT EXISTS (
               SELECT 1 FROM REVIEW r
               WHERE r.assignment_id = a.assignment_id
                 AND r.reviewer_user_id = ?
           )
         ORDER BY a.completion_date DESC"
    );
}

$assignmentsQuery->execute([$userId, $userId]);
$assignments = $assignmentsQuery->fetchAll(PDO::FETCH_ASSOC);

$dashboardUrl = $role === 'client'
    ? '../client/dashboard.php'
    : '../freelancer/dashboard.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Review | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .review-page {
            min-height: 80vh;
            padding: 55px 20px;
            background: #F5F8FA;
        }

        .review-container {
            max-width: 760px;
            margin: auto;
        }

        .review-heading {
            margin-bottom: 25px;
        }

        .review-heading h1 {
            font-size: 29px;
            color: #03045E;
            margin-bottom: 9px;
        }

        .review-heading p {
            color: #718096;
            font-size: 14px;
            line-height: 1.6;
        }

        .review-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 15px;
            padding: 32px;
            box-shadow: 0 5px 20px rgba(3, 4, 94, 0.05);
        }

        .review-card h2 {
            font-size: 19px;
            color: #263445;
            margin-bottom: 7px;
        }

        .review-subtitle {
            color: #718096;
            font-size: 13px;
            margin-bottom: 26px;
        }

        .review-alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 22px;
            font-size: 13px;
        }

        .review-alert.success {
            background: #E8F8EF;
            color: #187A43;
        }

        .review-alert.error {
            background: #FFF0F0;
            color: #C0392B;
        }

        .review-field {
            margin-bottom: 22px;
        }

        .review-field label {
            display: block;
            color: #263445;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .review-field select,
        .review-field textarea {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #DCE4EC;
            border-radius: 8px;
            background: #FFFFFF;
            color: #263445;
            font-size: 14px;
            font-family: inherit;
        }

        .review-field textarea {
            min-height: 145px;
            resize: vertical;
        }

        .rating-options {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
            gap: 8px;
        }

        .rating-options input {
            display: none;
        }

        .rating-options label {
            font-size: 35px;
            color: #D6DEE7;
            cursor: pointer;
            margin: 0;
        }

        .rating-options label:hover,
        .rating-options label:hover ~ label,
        .rating-options input:checked ~ label {
            color: #F5B301;
        }

        .rating-hint {
            color: #718096;
            font-size: 12px;
            margin-top: 8px;
        }

        .review-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-top: 27px;
        }

        .review-submit {
            border: none;
            border-radius: 8px;
            padding: 13px 24px;
            background: #0077B6;
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .review-submit:hover {
            background: #023E8A;
        }

        .review-back {
            color: #0077B6;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .empty-assignments {
            text-align: center;
            padding: 35px 15px;
            background: #F5FAFC;
            border-radius: 10px;
        }

        .empty-assignments h3 {
            color: #263445;
            font-size: 17px;
            margin-bottom: 8px;
        }

        .empty-assignments p {
            color: #718096;
            font-size: 13px;
            line-height: 1.6;
        }

        .review-note {
            margin-top: 20px;
            color: #718096;
            font-size: 12px;
            line-height: 1.6;
        }

        @media (max-width: 600px) {
            .review-card {
                padding: 22px;
            }

            .review-actions {
                flex-direction: column-reverse;
                align-items: stretch;
            }

            .review-submit {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<main class="review-page">
    <div class="review-container">

        <div class="review-heading">
            <h1>Share Your Experience</h1>
            <p>
                Your feedback helps build trust and improve the FreelancerAI community.
            </p>
        </div>

        <div class="review-card">

            <h2>Submit a Review</h2>
            <p class="review-subtitle">
                Rate your experience and leave optional feedback.
            </p>

            <?php if ($message !== ''): ?>
                <div class="review-alert <?= e($messageType) ?>">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <?php if (empty($assignments)): ?>

                <div class="empty-assignments">
                    <div style="font-size:38px;margin-bottom:12px;">☆</div>
                    <h3>No Assignments Available</h3>
                    <p>
                        You currently have no completed assignments waiting for a review.
                    </p>
                </div>

            <?php else: ?>

                <form method="POST" action="submit.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['review_csrf']) ?>"
                    >

                    <div class="review-field">
                        <label for="assignment_id">Select Completed Project</label>

                        <select id="assignment_id" name="assignment_id" required>
                            <option value="">Choose a project</option>

                            <?php foreach ($assignments as $assignment): ?>
                                <option value="<?= (int)$assignment['assignment_id'] ?>">
                                    <?= e($assignment['project_title']) ?>
                                    — <?= e($assignment['reviewed_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="review-field">
                        <label>How would you rate your experience?</label>

                        <div class="rating-options">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <input
                                    type="radio"
                                    id="rating-<?= $i ?>"
                                    name="rating"
                                    value="<?= $i ?>"
                                    required
                                >
                                <label for="rating-<?= $i ?>" title="<?= $i ?> stars">★</label>
                            <?php endfor; ?>
                        </div>

                        <p class="rating-hint">
                            1 = Poor &nbsp; | &nbsp; 5 = Excellent
                        </p>
                    </div>

                    <div class="review-field">
                        <label for="review_comment">Your Feedback (Optional)</label>

                        <textarea
                            id="review_comment"
                            name="review_comment"
                            maxlength="5000"
                            placeholder="Share your experience working together..."
                        ></textarea>
                    </div>

                    <div class="review-actions">
                        <a href="<?= e($dashboardUrl) ?>" class="review-back">
                            ← Back to Dashboard
                        </a>

                        <button type="submit" class="review-submit">
                            Submit Review →
                        </button>
                    </div>

                </form>

            <?php endif; ?>

            <p class="review-note">
                Reviews are associated with completed assignments.
                You can submit only one review per assignment as a reviewer.
            </p>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
