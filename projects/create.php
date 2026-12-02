
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "client") {
    header("Location: ../auth/login.php");
    exit;
}

$clientId = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$projectTitle = "";
$projectDescription = "";
$additionalRequirements = "";
$budgetMin = "";
$budgetMax = "";
$deadline = "";
$selectedSkills = [];

$stmt = $pdo->prepare("
    SELECT user_id
    FROM CLIENT
    WHERE user_id = ?
");
$stmt->execute([$clientId]);

if (!$stmt->fetch()) {
    header("Location: ../auth/login.php");
    exit;
}

$stmt = $pdo->query("
    SELECT skill_id, skill_name
    FROM AI_SKILL
    ORDER BY skill_name ASC
");

$skills = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $projectTitle = trim($_POST["project_title"] ?? "");
    $projectDescription = trim($_POST["project_description"] ?? "");
    $additionalRequirements = trim($_POST["additional_requirements"] ?? "");
    $budgetMin = trim($_POST["budget_min"] ?? "");
    $budgetMax = trim($_POST["budget_max"] ?? "");
    $deadline = trim($_POST["deadline"] ?? "");
    $selectedSkills = $_POST["required_skills"] ?? [];

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $errors[] = "Invalid request. Please refresh the page and try again.";
    }

    if ($projectTitle === "") {
        $errors[] = "Please enter a project title.";
    } elseif (strlen($projectTitle) > 200) {
        $errors[] = "Project title cannot exceed 200 characters.";
    }

    if ($projectDescription === "") {
        $errors[] = "Please enter a project description.";
    }

    if ($budgetMin === "" || !is_numeric($budgetMin) || (float) $budgetMin < 0) {
        $errors[] = "Please enter a valid minimum budget.";
    }

    if ($budgetMax === "" || !is_numeric($budgetMax) || (float) $budgetMax <= 0) {
        $errors[] = "Please enter a valid maximum budget.";
    }

    if (
        is_numeric($budgetMin) &&
        is_numeric($budgetMax) &&
        (float) $budgetMax < (float) $budgetMin
    ) {
        $errors[] = "Maximum budget must be greater than or equal to minimum budget.";
    }

    $dateObject = DateTime::createFromFormat("!Y-m-d", $deadline);
    $today = new DateTime("today");

    if (
        !$dateObject ||
        $dateObject->format("Y-m-d") !== $deadline ||
        $dateObject < $today
    ) {
        $errors[] = "Please select a valid project deadline.";
    }

    if (!is_array($selectedSkills) || empty($selectedSkills)) {
        $errors[] = "Please select at least one required AI skill.";
        $selectedSkills = [];
    }

    $selectedSkills = array_values(array_unique(array_filter(
        $selectedSkills,
        fn($id) => filter_var($id, FILTER_VALIDATE_INT) !== false && (int) $id > 0
    )));

    $selectedSkills = array_map("intval", $selectedSkills);

    if (empty($selectedSkills) && !in_array("Please select at least one required AI skill.", $errors, true)) {
        $errors[] = "Please select valid AI skills.";
    }

    if (empty($skills)) {
        $errors[] = "No AI skills are currently available. Please contact the administrator.";
    }

    if (empty($errors)) {
        $placeholders = implode(",", array_fill(0, count($selectedSkills), "?"));

        $stmt = $pdo->prepare("
            SELECT skill_id
            FROM AI_SKILL
            WHERE skill_id IN ($placeholders)
        ");

        $stmt->execute($selectedSkills);
        $validSkills = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (count($validSkills) !== count($selectedSkills)) {
            $errors[] = "One or more selected skills are invalid.";
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $fullDescription = $projectDescription;

            if ($additionalRequirements !== "") {
                $fullDescription .= "\n\nAdditional Requirements:\n" . $additionalRequirements;
            }

            $stmt = $pdo->prepare("
                INSERT INTO PROJECT (
                    project_title,
                    project_description,
                    budget_min,
                    budget_max,
                    project_status,
                    deadline,
                    created_at
                )
                VALUES (?, ?, ?, ?, 'open', ?, NOW())
            ");

            $stmt->execute([
                $projectTitle,
                $fullDescription,
                (float) $budgetMin,
                (float) $budgetMax,
                $deadline
            ]);

            $projectId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare("
                INSERT INTO USER_PROJECT (project_id, user_id)
                VALUES (?, ?)
            ");

            $stmt->execute([$projectId, $clientId]);

            $stmt = $pdo->prepare("
                INSERT INTO PROJECT_REQUIREMENT (
                    project_id,
                    skill_id,
                    requirement_description,
                    required_proficiency
                )
                VALUES (?, ?, ?, ?)
            ");

            foreach ($selectedSkills as $skillId) {
                $stmt->execute([
                    $projectId,
                    $skillId,
                    $additionalRequirements !== "" ? $additionalRequirements : null,
                    "intermediate"
                ]);
            }

            $pdo->commit();

            header("Location: my_projects.php?created=1");
            exit;

        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = "Unable to create the project. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Project | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .project-form {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 28px;
        }

        .project-form .form-group {
            margin-bottom: 22px;
        }

        .project-form input,
        .project-form textarea {
            width: 100%;
            box-sizing: border-box;
        }

        .budget-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-hint {
            color: #718096;
            font-size: 13px;
            margin-top: 8px;
        }

        .form-message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .form-error {
            background: #FDE2E2;
            color: #B42318;
        }

        .project-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }

        .skills-container {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 12px;
        }

        .skill-option {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 13px 15px;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 9px;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .skill-option:hover {
            border-color: #48CAE4;
            background: #F5FCFE;
        }

        .skill-option:has(input:checked) {
            border-color: #0077B6;
            background: #EAF8FC;
        }

        .skill-option input {
            width: 17px;
            height: 17px;
            margin: 0;
            flex-shrink: 0;
            accent-color: #0077B6;
            cursor: pointer;
        }

        .skill-option span {
            color: #263445;
            font-size: 14px;
            font-weight: 500;
        }

        .skill-selection-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 8px;
        }

        .skill-selection-count {
            color: #0077B6;
            font-size: 13px;
            font-weight: 600;
        }

        .no-skills-message {
            padding: 16px;
            background: #FFF7E6;
            border: 1px solid #F5D58B;
            border-radius: 8px;
            color: #805B12;
            font-size: 14px;
            margin-top: 10px;
        }

        @media (max-width: 650px) {
            .budget-grid,
            .skills-container {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .project-form {
                padding: 18px;
            }

            .skills-container {
                gap: 10px;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="../client/profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation" aria-label="Client navigation">
    <div class="container nav-content">
        <a href="../client/dashboard.php">Dashboard</a>
        <a href="my_projects.php">My Projects</a>
        <a href="create.php" class="active">Create Project</a>
        <a href="../proposals/manage.php">Proposals</a>
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="../client/profile.php">My Profile</a>
    </div>
</nav>

<main class="container project-page">

    <section class="hero">
        <div>
            <span class="eyebrow">NEW PROJECT</span>
            <h1>Create Your <span>Project</span></h1>
            <p>Describe your project and find the right AI freelancer for your needs.</p>
        </div>
    </section>

    <section class="institution-section project-section">

        <div class="section-heading">
            <div>
                <h2>Project Information</h2>
                <p>Complete the details below to publish your project.</p>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="form-message form-error">
                <strong>Please correct the following:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="create.php" method="POST" class="project-form">

            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

            <div class="form-group">
                <label for="project_title">Project Title</label>
                <input
                    type="text"
                    id="project_title"
                    name="project_title"
                    placeholder="Enter a clear project title"
                    maxlength="200"
                    value="<?= e($projectTitle) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="project_description">Project Description</label>
                <textarea
                    id="project_description"
                    name="project_description"
                    rows="6"
                    placeholder="Describe your project, objectives and expected outcomes..."
                    required
                ><?= e($projectDescription) ?></textarea>
            </div>

            <div class="budget-grid">
                <div class="form-group">
                    <label for="budget_min">Minimum Budget</label>
                    <input
                        type="number"
                        id="budget_min"
                        name="budget_min"
                        min="0"
                        step="0.01"
                        placeholder="Minimum budget"
                        value="<?= e($budgetMin) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="budget_max">Maximum Budget</label>
                    <input
                        type="number"
                        id="budget_max"
                        name="budget_max"
                        min="0.01"
                        step="0.01"
                        placeholder="Maximum budget"
                        value="<?= e($budgetMax) ?>"
                        required
                    >
                </div>
            </div>

            <div class="form-group">
                <label for="deadline">Project Deadline</label>
                <input
                    type="date"
                    id="deadline"
                    name="deadline"
                    min="<?= date('Y-m-d') ?>"
                    value="<?= e($deadline) ?>"
                    required
                >
            </div>

            <div class="form-group">

                <label>Required AI Skills</label>

                <?php if (!empty($skills)): ?>

                    <div class="skill-selection-heading">
                        <span class="form-hint">Select one or more skills required for this project.</span>
                        <span class="skill-selection-count" id="skillCount">0 selected</span>
                    </div>

                    <div class="skills-container">

                        <?php foreach ($skills as $skill): ?>

                            <label class="skill-option">
                                <input
                                    type="checkbox"
                                    name="required_skills[]"
                                    value="<?= (int) $skill["skill_id"] ?>"
                                    <?= in_array((int) $skill["skill_id"], $selectedSkills, true) ? "checked" : "" ?>
                                >
                                <span><?= e($skill["skill_name"]) ?></span>
                            </label>

                        <?php endforeach; ?>

                    </div>

                    <p class="form-hint">You can select multiple skills by ticking the boxes.</p>

                <?php else: ?>

                    <div class="no-skills-message">
                        No AI skills are currently available. Please contact the administrator to add skills before creating a project.
                    </div>

                <?php endif; ?>

            </div>

            <div class="form-group">
                <label for="additional_requirements">Additional Requirements</label>
                <textarea
                    id="additional_requirements"
                    name="additional_requirements"
                    rows="4"
                    placeholder="Enter any additional instructions or expectations..."
                ><?= e($additionalRequirements) ?></textarea>
            </div>

            <div class="project-actions">
                <button type="submit" class="btn-primary" <?= empty($skills) ? "disabled" : "" ?>>Publish Project</button>
                <a href="my_projects.php" class="btn-secondary">Cancel</a>
            </div>

        </form>

    </section>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

<script>
const skillCheckboxes = document.querySelectorAll('input[name="required_skills[]"]');
const skillCount = document.getElementById("skillCount");

function updateSkillCount() {
    const selectedCount = document.querySelectorAll('input[name="required_skills[]"]:checked').length;

    if (skillCount) {
        skillCount.textContent = selectedCount + " selected";
    }
}

skillCheckboxes.forEach(function (checkbox) {
    checkbox.addEventListener("change", updateSkillCount);
});

updateSkillCount();
</script>

</body>
</html>
