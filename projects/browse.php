
<?php
session_start();

require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "freelancer") {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

$freelancerCheck = $pdo->prepare("SELECT user_id FROM FREELANCER WHERE user_id = ?");
$freelancerCheck->execute([$userId]);

if (!$freelancerCheck->fetch()) {
    header("Location: ../auth/login.php");
    exit;
}

if (!function_exists("e")) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
    }
}

$search = trim($_GET["search"] ?? "");
$skillId = filter_input(INPUT_GET, "skill_id", FILTER_VALIDATE_INT);
$minimumBudget = trim($_GET["minimum_budget"] ?? "");
$maximumBudget = trim($_GET["maximum_budget"] ?? "");

$skillsQuery = $pdo->query("SELECT skill_id, skill_name FROM AI_SKILL ORDER BY skill_name ASC");
$skills = $skillsQuery->fetchAll(PDO::FETCH_ASSOC);

$sql = "
    SELECT
        p.project_id,
        p.project_title,
        p.project_description,
        p.budget_min,
        p.budget_max,
        p.deadline,
        p.created_at,
        u.full_name AS client_name,
        c.organization_name,
        c.country,
        (
            SELECT GROUP_CONCAT(DISTINCT s.skill_name ORDER BY s.skill_name SEPARATOR ', ')
            FROM PROJECT_REQUIREMENT pr
            INNER JOIN AI_SKILL s ON s.skill_id = pr.skill_id
            WHERE pr.project_id = p.project_id
        ) AS required_skills,
        EXISTS (
            SELECT 1
            FROM PROPOSAL proposal
            WHERE proposal.project_id = p.project_id
            AND proposal.user_id = :freelancer_id
        ) AS already_applied
    FROM PROJECT p
    INNER JOIN USER_PROJECT up ON up.project_id = p.project_id
    INNER JOIN USER u ON u.user_id = up.user_id
    LEFT JOIN CLIENT c ON c.user_id = up.user_id
    WHERE p.project_status = 'open'
    AND (p.deadline IS NULL OR p.deadline >= CURDATE())
";

$params = [
    ":freelancer_id" => $userId
];

if ($search !== "") {
    $sql .= "
        AND (
            p.project_title LIKE :search_title
            OR p.project_description LIKE :search_description
            OR u.full_name LIKE :search_client
            OR c.organization_name LIKE :search_organization
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[":search_title"] = $searchValue;
    $params[":search_description"] = $searchValue;
    $params[":search_client"] = $searchValue;
    $params[":search_organization"] = $searchValue;
}

if ($skillId && $skillId > 0) {
    $sql .= "
        AND EXISTS (
            SELECT 1
            FROM PROJECT_REQUIREMENT pr_filter
            WHERE pr_filter.project_id = p.project_id
            AND pr_filter.skill_id = :skill_id
        )
    ";

    $params[":skill_id"] = $skillId;
}

if ($minimumBudget !== "" && is_numeric($minimumBudget) && (float) $minimumBudget >= 0) {
    $sql .= " AND p.budget_max >= :minimum_budget";
    $params[":minimum_budget"] = (float) $minimumBudget;
}

if ($maximumBudget !== "" && is_numeric($maximumBudget) && (float) $maximumBudget >= 0) {
    $sql .= " AND p.budget_min <= :maximum_budget";
    $params[":maximum_budget"] = (float) $maximumBudget;
}

$sql .= " ORDER BY p.created_at DESC";

$projectsQuery = $pdo->prepare($sql);
$projectsQuery->execute($params);
$projects = $projectsQuery->fetchAll(PDO::FETCH_ASSOC);

$freelancerName = $_SESSION["full_name"] ?? "Freelancer";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Projects | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .browse-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 45px 24px 70px;
        }

        .browse-heading {
            margin-bottom: 30px;
        }

        .browse-heading h1 {
            color: #03045E;
            font-size: 30px;
            margin-bottom: 8px;
        }

        .browse-heading p {
            color: #718096;
            font-size: 15px;
        }

        .browse-layout {
            display: grid;
            grid-template-columns: 260px minmax(0, 1fr);
            gap: 25px;
            align-items: start;
        }

        .filter-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 22px;
        }

        .filter-panel h2 {
            color: #03045E;
            font-size: 18px;
            margin-bottom: 22px;
        }

        .filter-group {
            margin-bottom: 18px;
        }

        .filter-group label {
            display: block;
            color: #263445;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #DCE4EC;
            border-radius: 8px;
            background: #FFFFFF;
            color: #263445;
            font-size: 13px;
            outline: none;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            border-color: #0096C7;
        }

        .filter-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 22px;
        }

        .filter-button {
            display: block;
            width: 100%;
            border: none;
            border-radius: 8px;
            padding: 12px;
            background: #0077B6;
            color: #FFFFFF;
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            cursor: pointer;
            text-decoration: none;
        }

        .filter-button:hover {
            background: #023E8A;
        }

        .clear-button {
            display: block;
            padding: 10px;
            color: #718096;
            font-size: 13px;
            text-align: center;
            text-decoration: none;
        }

        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 18px;
        }

        .results-header h2 {
            color: #03045E;
            font-size: 19px;
        }

        .results-count {
            color: #718096;
            font-size: 13px;
        }

        .project-list {
            display: flex;
            flex-direction: column;
            gap: 17px;
        }

        .project-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 23px;
            transition: border-color 0.2s, transform 0.2s;
        }

        .project-card:hover {
            border-color: #90E0EF;
            transform: translateY(-2px);
        }

        .project-card-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
        }

        .project-card h3 {
            color: #03045E;
            font-size: 18px;
            margin-bottom: 7px;
        }

        .client-info {
            color: #718096;
            font-size: 13px;
        }

        .project-budget {
            color: #0077B6;
            font-size: 16px;
            font-weight: 700;
            white-space: nowrap;
        }

        .project-description {
            color: #526174;
            font-size: 14px;
            line-height: 1.7;
            margin: 18px 0;
            overflow-wrap: anywhere;
        }

        .skill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 18px;
        }

        .skill-tag {
            background: #EAF8FC;
            color: #0077B6;
            border-radius: 20px;
            padding: 6px 11px;
            font-size: 12px;
            font-weight: 600;
        }

        .no-skills {
            color: #A0AEC0;
            font-size: 12px;
        }

        .project-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            color: #718096;
            font-size: 12px;
            padding-top: 15px;
            border-top: 1px solid #EDF1F5;
        }

        .project-card-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 18px;
        }

        .project-action {
            display: inline-block;
            padding: 10px 17px;
            border-radius: 8px;
            background: #0077B6;
            color: #FFFFFF;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .project-action:hover {
            background: #023E8A;
        }

        .applied-label {
            display: inline-block;
            padding: 9px 14px;
            border-radius: 8px;
            background: #E6F7EE;
            color: #218653;
            font-size: 12px;
            font-weight: 700;
        }

        .empty-state {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 55px 20px;
            text-align: center;
        }

        .empty-state h3 {
            color: #03045E;
            margin-bottom: 9px;
        }

        .empty-state p {
            color: #718096;
            font-size: 14px;
        }

        @media (max-width: 800px) {
            .browse-layout {
                grid-template-columns: 1fr;
            }

            .browse-container {
                padding: 30px 16px 50px;
            }
        }

        @media (max-width: 520px) {
            .project-card-top,
            .project-card-bottom {
                flex-direction: column;
                align-items: flex-start;
            }

            .project-budget {
                white-space: normal;
            }

            .project-action {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . "/../includes/navbar.php"; ?>

<main class="browse-container">

    <div class="browse-heading">
        <h1>Explore Projects</h1>
        <p>Discover opportunities and find projects that match your skills.</p>
    </div>

    <div class="browse-layout">

        <aside class="filter-panel">
            <h2>Search & Filters</h2>

            <form method="GET" action="browse.php">

                <div class="filter-group">
                    <label for="search">Search projects</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        placeholder="Project title or client..."
                        value="<?= e($search) ?>"
                    >
                </div>

                <div class="filter-group">
                    <label for="skill_id">Required skill</label>
                    <select id="skill_id" name="skill_id">
                        <option value="">All Skills</option>
                        <?php foreach ($skills as $skill): ?>
                            <option
                                value="<?= (int) $skill["skill_id"] ?>"
                                <?= ($skillId && $skillId == $skill["skill_id"]) ? "selected" : "" ?>
                            >
                                <?= e($skill["skill_name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="minimum_budget">Minimum budget</label>
                    <input
                        type="number"
                        id="minimum_budget"
                        name="minimum_budget"
                        min="0"
                        step="0.01"
                        placeholder="Minimum amount"
                        value="<?= e($minimumBudget) ?>"
                    >
                </div>

                <div class="filter-group">
                    <label for="maximum_budget">Maximum budget</label>
                    <input
                        type="number"
                        id="maximum_budget"
                        name="maximum_budget"
                        min="0"
                        step="0.01"
                        placeholder="Maximum amount"
                        value="<?= e($maximumBudget) ?>"
                    >
                </div>

                <div class="filter-actions">
                    <button type="submit" class="filter-button">Apply Filters</button>
                    <a href="browse.php" class="clear-button">Clear Filters</a>
                </div>

            </form>
        </aside>

        <section class="results-section">

            <div class="results-header">
                <h2>Available Projects</h2>
                <span class="results-count">
                    <?= count($projects) ?> project<?= count($projects) === 1 ? "" : "s" ?> found
                </span>
            </div>

            <?php if (empty($projects)): ?>

                <div class="empty-state">
                    <h3>No Projects Found</h3>
                    <p>Try changing your search terms or filters to discover more opportunities.</p>
                </div>

            <?php else: ?>

                <div class="project-list">

                    <?php foreach ($projects as $project): ?>

                        <article class="project-card">

                            <div class="project-card-top">
                                <div>
                                    <h3><?= e($project["project_title"]) ?></h3>

                                    <div class="client-info">
                                        Posted by <?= e($project["organization_name"] ?: $project["client_name"]) ?>
                                        <?php if (!empty($project["country"])): ?>
                                            · <?= e($project["country"]) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="project-budget">
                                    <?= number_format((float) $project["budget_min"], 2) ?>
                                    –
                                    <?= number_format((float) $project["budget_max"], 2) ?>
                                </div>
                            </div>

                            <p class="project-description">
                                <?= e(mb_strimwidth($project["project_description"], 0, 260, "...")) ?>
                            </p>

                            <div class="skill-list">
                                <?php if (!empty($project["required_skills"])): ?>
                                    <?php foreach (explode(",", $project["required_skills"]) as $skill): ?>
                                        <span class="skill-tag"><?= e(trim($skill)) ?></span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="no-skills">No specific skills listed</span>
                                <?php endif; ?>
                            </div>

                            <div class="project-meta">
                                <span>
                                    Deadline:
                                    <?= $project["deadline"] ? e(date("d M Y", strtotime($project["deadline"]))) : "Not specified" ?>
                                </span>

                                <span>
                                    Posted:
                                    <?= e(date("d M Y", strtotime($project["created_at"]))) ?>
                                </span>
                            </div>

                            <div class="project-card-bottom">

                                <?php if ((int) $project["already_applied"] === 1): ?>
                                    <span class="applied-label">✓ Already Applied</span>
                                <?php else: ?>
                                    <a
                                        href="../proposals/submit.php?project_id=<?= (int) $project["project_id"] ?>"
                                        class="project-action"
                                    >
                                        Submit Proposal
                                    </a>
                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    </div>

</main>

<?php include __DIR__ . "/../includes/footer.php"; ?>

</body>
</html>
