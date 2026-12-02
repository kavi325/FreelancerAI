
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "freelancer") {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

$stmt = $pdo->prepare("
    SELECT user_id
    FROM FREELANCER
    WHERE user_id = ?
");
$stmt->execute([$userId]);

if (!$stmt->fetch()) {
    header("Location: ../auth/login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {
        $action = $_POST["action"] ?? "";

        if ($action === "add") {
            $skillId = filter_var(
                $_POST["skill_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$skillId || $skillId <= 0) {
                $error = "Please select a valid AI skill.";
            } else {
                $stmt = $pdo->prepare("
                    SELECT skill_id
                    FROM AI_SKILL
                    WHERE skill_id = ?
                ");
                $stmt->execute([$skillId]);

                if (!$stmt->fetch()) {
                    $error = "The selected AI skill does not exist.";
                } else {
                    $stmt = $pdo->prepare("
                        SELECT skill_id
                        FROM FREELANCER_SKILL
                        WHERE user_id = ? AND skill_id = ?
                    ");
                    $stmt->execute([$userId, $skillId]);

                    if ($stmt->fetch()) {
                        $error = "You have already added this skill.";
                    } else {
                        try {
                            $stmt = $pdo->prepare("
                                INSERT INTO FREELANCER_SKILL (user_id, skill_id)
                                VALUES (?, ?)
                            ");
                            $stmt->execute([$userId, $skillId]);

                            header("Location: skills.php?added=1");
                            exit;
                        } catch (PDOException $exception) {
                            $error = "Unable to add this skill. Please try again.";
                        }
                    }
                }
            }
        }

        if ($action === "remove") {
            $skillId = filter_var(
                $_POST["skill_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$skillId || $skillId <= 0) {
                $error = "Invalid skill selected.";
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM FREELANCER_SKILL
                    WHERE user_id = ? AND skill_id = ?
                ");
                $stmt->execute([$userId, $skillId]);

                if ($stmt->rowCount() > 0) {
                    header("Location: skills.php?removed=1");
                    exit;
                }

                $error = "The selected skill could not be found.";
            }
        }
    }
}

if (isset($_GET["added"])) {
    $message = "AI skill added successfully.";
} elseif (isset($_GET["removed"])) {
    $message = "AI skill removed successfully.";
}

$stmt = $pdo->prepare("
    SELECT
        s.skill_id,
        s.skill_name,
        s.skill_description
    FROM FREELANCER_SKILL fs
    INNER JOIN AI_SKILL s ON fs.skill_id = s.skill_id
    WHERE fs.user_id = ?
    ORDER BY s.skill_name ASC
");
$stmt->execute([$userId]);
$mySkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT
        s.skill_id,
        s.skill_name,
        s.skill_description
    FROM AI_SKILL s
    WHERE NOT EXISTS (
        SELECT 1
        FROM FREELANCER_SKILL fs
        WHERE fs.skill_id = s.skill_id
        AND fs.user_id = ?
    )
    ORDER BY s.skill_name ASC
");
$stmt->execute([$userId]);
$availableSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT full_name
    FROM USER
    WHERE user_id = ?
");
$stmt->execute([$userId]);
$freelancer = $stmt->fetch(PDO::FETCH_ASSOC);

$freelancerName = $freelancer["full_name"] ?? "Freelancer";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My AI Skills | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .skills-page {
            padding-top: 35px;
            padding-bottom: 55px;
        }

        .skills-hero {
            background: #CAF0F8;
            border: 1px solid #ADE8F4;
            padding: 45px 50px;
            margin-bottom: 30px;
        }

        .skills-hero .eyebrow {
            color: #0077B6;
            font-weight: 700;
            font-size: 13px;
            letter-spacing: 1px;
        }

        .skills-hero h1 {
            color: #03045E;
            font-size: 36px;
            margin: 15px 0;
        }

        .skills-hero h1 span {
            color: #0077B6;
        }

        .skills-hero p {
            color: #718096;
            margin: 0;
        }

        .skills-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(280px, 0.8fr);
            gap: 25px;
            align-items: start;
        }

        .skills-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 25px;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
        }

        .panel-heading h2 {
            color: #03045E;
            font-size: 21px;
            margin: 0;
        }

        .skill-count {
            background: #EAF8FC;
            color: #0077B6;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .skill-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 17px;
            border: 1px solid #E2E8F0;
            border-radius: 9px;
            margin-bottom: 12px;
            transition: 0.2s ease;
        }

        .skill-card:hover {
            border-color: #48CAE4;
            background: #F8FCFD;
        }

        .skill-info {
            min-width: 0;
        }

        .skill-info h3 {
            color: #023E8A;
            font-size: 15px;
            margin: 0 0 6px;
        }

        .skill-info p {
            color: #718096;
            font-size: 13px;
            line-height: 1.5;
            margin: 0;
        }

        .remove-button {
            background: #FFF1F1;
            border: 1px solid #FECACA;
            color: #B42318;
            padding: 8px 12px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }

        .remove-button:hover {
            background: #FEE2E2;
        }

        .add-form label {
            display: block;
            color: #263445;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 9px;
        }

        .add-form select {
            width: 100%;
            padding: 12px;
            border: 1px solid #CBD5E0;
            border-radius: 8px;
            background: #FFFFFF;
            color: #263445;
            font-size: 14px;
            box-sizing: border-box;
        }

        .add-form button {
            width: 100%;
            margin-top: 15px;
            padding: 13px;
            background: #0077B6;
            color: #FFFFFF;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .add-form button:hover {
            background: #023E8A;
        }

        .add-form button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .form-hint {
            color: #718096;
            font-size: 12px;
            line-height: 1.6;
            margin-top: 12px;
        }

        .notice {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .notice-success {
            background: #E8F8EF;
            border: 1px solid #B7E4C7;
            color: #166534;
        }

        .notice-error {
            background: #FDE2E2;
            border: 1px solid #FECACA;
            color: #B42318;
        }

        .empty-state {
            text-align: center;
            padding: 35px 15px;
            color: #718096;
            border: 1px dashed #CBD5E0;
            border-radius: 9px;
        }

        .empty-state h3 {
            color: #023E8A;
            margin: 0 0 8px;
            font-size: 17px;
        }

        .empty-state p {
            font-size: 13px;
            margin: 0;
        }

        @media (max-width: 800px) {
            .skills-layout {
                grid-template-columns: 1fr;
            }

            .skills-hero {
                padding: 30px 25px;
            }

            .skills-hero h1 {
                font-size: 29px;
            }
        }

        @media (max-width: 500px) {
            .skill-card {
                align-items: flex-start;
                flex-direction: column;
            }

            .remove-button {
                width: 100%;
            }

            .skills-panel {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="profile.php" class="account-link">My Profile</a>
    </div>
</header>

<nav class="navigation" aria-label="Freelancer navigation">
    <div class="container nav-content">
        <a href="dashboard.php">Dashboard</a>
        <a href="profile.php">My Profile</a>
        <a href="skills.php" class="active">My AI Skills</a>
    </div>
</nav>

<main class="container skills-page">

    <section class="skills-hero">
        <span class="eyebrow">FREELANCER PROFILE</span>
        <h1>My AI <span>Skills</span></h1>
        <p>Manage your expertise and showcase the AI skills you offer to potential clients.</p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="notice notice-success">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice notice-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <div class="skills-layout">

        <section class="skills-panel">

            <div class="panel-heading">
                <h2>Your Skills</h2>
                <span class="skill-count"><?= count($mySkills) ?> Skills</span>
            </div>

            <?php if (!empty($mySkills)): ?>

                <?php foreach ($mySkills as $skill): ?>

                    <div class="skill-card">

                        <div class="skill-info">
                            <h3><?= e($skill["skill_name"]) ?></h3>
                            <p><?= e($skill["skill_description"] ?: "AI skill added to your freelancer profile.") ?></p>
                        </div>

                        <form method="POST" action="skills.php" onsubmit="return confirm('Are you sure you want to remove this skill?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="skill_id" value="<?= (int) $skill["skill_id"] ?>">
                            <button type="submit" class="remove-button">Remove</button>
                        </form>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">
                    <h3>No Skills Added Yet</h3>
                    <p>Add your AI skills using the panel to the right and showcase your expertise.</p>
                </div>

            <?php endif; ?>

        </section>

        <aside class="skills-panel">

            <div class="panel-heading">
                <h2>Add a Skill</h2>
            </div>

            <?php if (!empty($availableSkills)): ?>

                <form method="POST" action="skills.php" class="add-form">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                    <input type="hidden" name="action" value="add">

                    <label for="skill_id">Choose an AI Skill</label>

                    <select name="skill_id" id="skill_id" required>
                        <option value="">Select a skill</option>

                        <?php foreach ($availableSkills as $skill): ?>
                            <option value="<?= (int) $skill["skill_id"] ?>">
                                <?= e($skill["skill_name"]) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <button type="submit">+ Add Skill</button>

                    <p class="form-hint">
                        Select a skill that represents your actual knowledge and expertise. You can add multiple skills to your profile.
                    </p>

                </form>

            <?php else: ?>

                <div class="empty-state">
                    <h3>All Skills Added!</h3>
                    <p>You have added every available AI skill to your profile.</p>
                </div>

            <?php endif; ?>

        </aside>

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
