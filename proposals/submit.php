
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "freelancer") {
    header("Location: ../auth/login.php");
    exit;
}

$freelancerId = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$projectId = filter_input(INPUT_GET, "project_id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $projectId = filter_input(INPUT_POST, "project_id", FILTER_VALIDATE_INT);
}

if (!$projectId) {
    header("Location: ../projects/browse.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        p.project_id,
        p.project_title,
        p.project_description,
        p.budget_min,
        p.budget_max,
        p.deadline,
        p.project_status,
        u.full_name AS client_name,
        c.organization_name
    FROM PROJECT p
    INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
    INNER JOIN USER u ON u.user_id = up.user_id
    LEFT JOIN CLIENT c ON c.user_id = u.user_id
    WHERE p.project_id = ?
");
$stmt->execute([$projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project || $project["project_status"] !== "open") {
    header("Location: ../projects/browse.php");
    exit;
}

if ((int) $project["project_id"] <= 0) {
    header("Location: ../projects/browse.php");
    exit;
}

if (isset($project["client_id"]) && (int) $project["client_id"] === $freelancerId) {
    header("Location: ../projects/browse.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT user_id
    FROM FREELANCER
    WHERE user_id = ?
");
$stmt->execute([$freelancerId]);

if (!$stmt->fetch()) {
    header("Location: ../auth/login.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT proposal_id
    FROM PROPOSAL
    WHERE project_id = ? AND user_id = ?
");
$stmt->execute([$projectId, $freelancerId]);
$existingProposal = $stmt->fetch(PDO::FETCH_ASSOC);

$errors = [];
$success = "";

$proposedAmount = "";
$estimatedDuration = "";
$coverLetter = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $proposedAmount = trim($_POST["proposed_amount"] ?? "");
    $estimatedDuration = trim($_POST["estimated_duration"] ?? "");
    $coverLetter = trim($_POST["cover_letter"] ?? "");

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $errors[] = "Invalid request. Please refresh the page and try again.";
    }

    if ($existingProposal) {
        $errors[] = "You have already submitted a proposal for this project.";
    }

    if (!is_numeric($proposedAmount) || (float) $proposedAmount <= 0) {
        $errors[] = "Please enter a valid proposed amount.";
    }

    if (
        is_numeric($proposedAmount) &&
        (float) $proposedAmount < (float) $project["budget_min"]
    ) {
        $errors[] = "Your proposed amount is below the project's minimum budget.";
    }

    if (
        is_numeric($proposedAmount) &&
        (float) $proposedAmount > (float) $project["budget_max"]
    ) {
        $errors[] = "Your proposed amount exceeds the project's maximum budget.";
    }

    if ($estimatedDuration === "") {
        $errors[] = "Please enter your estimated completion duration.";
    } elseif (strlen($estimatedDuration) > 100) {
        $errors[] = "Estimated duration must not exceed 100 characters.";
    }

    if ($coverLetter === "") {
        $errors[] = "Please enter a cover letter.";
    } elseif (strlen($coverLetter) > 5000) {
        $errors[] = "Your cover letter must not exceed 5000 characters.";
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                SELECT project_id
                FROM PROJECT
                WHERE project_id = ?
                AND project_status = 'open'
            ");
            $stmt->execute([$projectId]);

            if (!$stmt->fetch()) {
                throw new Exception("This project is no longer accepting proposals.");
            }

            $stmt = $pdo->prepare("
                INSERT INTO PROPOSAL (
                    project_id,
                    user_id,
                    proposed_amount,
                    estimated_duration,
                    cover_letter,
                    proposal_status,
                    submitted_at
                )
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");

            $stmt->execute([
                $projectId,
                $freelancerId,
                (float) $proposedAmount,
                $estimatedDuration,
                $coverLetter
            ]);

            header("Location: my_proposals.php?success=1");
            exit;

        } catch (PDOException $exception) {
            if ($exception->getCode() === "23000") {
                $errors[] = "You have already submitted a proposal for this project.";
            } else {
                $errors[] = "Something went wrong while submitting your proposal.";
            }
        } catch (Exception $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$stmt = $pdo->prepare("
    SELECT s.skill_name, pr.requirement_description, pr.required_proficiency
    FROM PROJECT_REQUIREMENT pr
    INNER JOIN AI_SKILL s ON s.skill_id = pr.skill_id
    WHERE pr.project_id = ?
");
$stmt->execute([$projectId]);
$requirements = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Proposal | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .proposal-container {
            display: grid;
            grid-template-columns: 1fr 1.3fr;
            gap: 25px;
            align-items: start;
            margin: 30px 0;
        }

        .project-card,
        .proposal-form-card {
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 25px;
        }

        .project-card h2,
        .proposal-form-card h2 {
            color: #023E8A;
            margin-bottom: 18px;
        }

        .project-card p {
            color: #526174;
            line-height: 1.7;
            margin-bottom: 14px;
            overflow-wrap: anywhere;
        }

        .project-card h3 {
            color: #023E8A;
            margin: 22px 0 12px;
        }

        .requirement-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .requirement-list li {
            padding: 10px 12px;
            background: #F5F8FA;
            border-radius: 7px;
            margin-bottom: 8px;
            color: #526174;
        }

        .proposal-form-card label {
            display: block;
            font-weight: 600;
            color: #263445;
            margin-bottom: 8px;
        }

        .proposal-form-card input,
        .proposal-form-card textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #CBD5E0;
            border-radius: 8px;
            font-family: inherit;
            font-size: 14px;
            margin-bottom: 20px;
            box-sizing: border-box;
        }

        .proposal-form-card input:focus,
        .proposal-form-card textarea:focus {
            outline: none;
            border-color: #0077B6;
            box-shadow: 0 0 0 3px rgba(0, 119, 182, 0.1);
        }

        .proposal-form-card textarea {
            min-height: 170px;
            resize: vertical;
        }

        .budget-information {
            background: #F0F9FF;
            border: 1px solid #BAE6FD;
            border-radius: 8px;
            padding: 13px;
            margin-bottom: 22px;
            color: #075985;
            font-size: 14px;
        }

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin: 20px 0;
        }

        .message-error {
            background: #FDE2E2;
            color: #B42318;
        }

        .already-submitted {
            background: #FFF4D6;
            color: #946200;
            padding: 18px;
            border-radius: 8px;
            margin-top: 20px;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }

        .form-actions a {
            color: #0077B6;
            text-decoration: none;
            font-weight: 600;
        }

        @media (max-width: 800px) {
            .proposal-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="../freelancer/profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation" aria-label="Freelancer navigation">
    <div class="container nav-content">
        <a href="../freelancer/dashboard.php">Dashboard</a>
        <a href="../projects/browse.php">Browse Projects</a>
        <a href="my_proposals.php">My Proposals</a>
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="../freelancer/profile.php">My Profile</a>
    </div>
</nav>

<main class="container">

    <section class="hero">
        <div>
            <span class="eyebrow">PROJECT APPLICATION</span>
            <h1>Submit Your <span>Proposal</span></h1>
            <p>Present your offer and explain why you are the right professional for this project.</p>
        </div>
    </section>

    <?php foreach ($errors as $error): ?>
        <div class="message message-error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <?php if ($existingProposal): ?>

        <div class="already-submitted">
            <h3>Proposal Already Submitted</h3>
            <p>You have already applied for this project. You can view its current status in your proposals section.</p>
            <a href="my_proposals.php">View My Proposals</a>
        </div>

    <?php else: ?>

        <div class="proposal-container">

            <section class="project-card">
                <h2><?= e($project["project_title"]) ?></h2>

                <p><?= nl2br(e($project["project_description"])) ?></p>

                <h3>Project Information</h3>

                <p>
                    <strong>Client:</strong>
                    <?= e($project["organization_name"] ?: $project["client_name"]) ?>
                </p>

                <p>
                    <strong>Budget:</strong>
                    <?= number_format((float) $project["budget_min"], 2) ?>
                    -
                    <?= number_format((float) $project["budget_max"], 2) ?>
                </p>

                <p>
                    <strong>Deadline:</strong>
                    <?= e($project["deadline"] ?: "Not specified") ?>
                </p>

                <h3>Required Skills</h3>

                <?php if (empty($requirements)): ?>
                    <p>No specific skills have been listed for this project.</p>
                <?php else: ?>
                    <ul class="requirement-list">
                        <?php foreach ($requirements as $requirement): ?>
                            <li>
                                <strong><?= e($requirement["skill_name"]) ?></strong>

                                <?php if ($requirement["required_proficiency"]): ?>
                                    - <?= e($requirement["required_proficiency"]) ?>
                                <?php endif; ?>

                                <?php if ($requirement["requirement_description"]): ?>
                                    <br>
                                    <?= e($requirement["requirement_description"]) ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="proposal-form-card">

                <h2>Your Proposal</h2>

                <div class="budget-information">
                    Project budget:
                    <strong>
                        <?= number_format((float) $project["budget_min"], 2) ?>
                        -
                        <?= number_format((float) $project["budget_max"], 2) ?>
                    </strong>
                    <br>
                    Enter an amount within this range.
                </div>

                <form method="POST" action="submit.php?project_id=<?= (int) $projectId ?>">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                    <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">

                    <label for="proposed_amount">Your Proposed Amount</label>
                    <input
                        type="number"
                        id="proposed_amount"
                        name="proposed_amount"
                        min="<?= e($project["budget_min"]) ?>"
                        max="<?= e($project["budget_max"]) ?>"
                        step="0.01"
                        value="<?= e($proposedAmount) ?>"
                        placeholder="Enter your proposed amount"
                        required
                    >

                    <label for="estimated_duration">Estimated Completion Duration</label>
                    <input
                        type="text"
                        id="estimated_duration"
                        name="estimated_duration"
                        maxlength="100"
                        value="<?= e($estimatedDuration) ?>"
                        placeholder="Example: 2 weeks"
                        required
                    >

                    <label for="cover_letter">Cover Letter</label>
                    <textarea
                        id="cover_letter"
                        name="cover_letter"
                        maxlength="5000"
                        placeholder="Introduce yourself, explain your experience and describe how you plan to complete this project..."
                        required
                    ><?= e($coverLetter) ?></textarea>

                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            Submit Proposal
                        </button>

                        <a href="../projects/browse.php">Cancel</a>
                    </div>

                </form>

            </section>

        </div>

    <?php endif; ?>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

</body>
</html>
