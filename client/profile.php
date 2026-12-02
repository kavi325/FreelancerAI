
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "client") {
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

$errors = [];
$message = "";

$stmt = $pdo->prepare("
    SELECT
        u.full_name,
        u.email,
        u.created_at,
        c.organization_name,
        c.client_type,
        c.organization_type,
        c.business_description,
        c.country
    FROM `USER` u
    INNER JOIN CLIENT c ON u.user_id = c.user_id
    WHERE u.user_id = ?
");

$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    header("Location: ../auth/login.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT phone_number
    FROM USER_PHONE
    WHERE user_id = ?
    ORDER BY phone_number ASC
");

$stmt->execute([$userId]);
$phoneNumbers = $stmt->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $errors[] = "Invalid request. Please refresh the page and try again.";
    }

    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $clientType = $_POST["client_type"] ?? "";
    $organizationName = trim($_POST["organization_name"] ?? "");
    $organizationType = trim($_POST["organization_type"] ?? "");
    $businessDescription = trim($_POST["business_description"] ?? "");
    $country = trim($_POST["country"] ?? "");

    $phoneInput = trim($_POST["phone_numbers"] ?? "");
    $phoneNumbersInput = preg_split('/[\r\n,]+/', $phoneInput);
    $phoneNumbersInput = array_values(array_unique(array_filter(
        array_map("trim", $phoneNumbersInput),
        fn($phone) => $phone !== ""
    )));

    if ($fullName === "" || strlen($fullName) > 100) {
        $errors[] = "Please enter a valid full name (maximum 100 characters).";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $errors[] = "Please enter a valid email address.";
    }

    if (!in_array($clientType, ["individual", "organization"], true)) {
        $errors[] = "Please select a valid client type.";
    }

    if ($clientType === "organization" && $organizationName === "") {
        $errors[] = "Organization name is required for organization accounts.";
    }

    if (strlen($organizationName) > 150) {
        $errors[] = "Organization name cannot exceed 150 characters.";
    }

    if (strlen($organizationType) > 100) {
        $errors[] = "Organization type cannot exceed 100 characters.";
    }

    if ($country === "" || strlen($country) > 100) {
        $errors[] = "Please enter a valid country.";
    }

    foreach ($phoneNumbersInput as $phone) {
        if (strlen($phone) > 20 || !preg_match('/^[0-9+\-\s()]+$/', $phone)) {
            $errors[] = "One or more phone numbers are invalid. Use numbers and standard phone symbols only.";
            break;
        }
    }

    if (empty($errors)) {

        $stmt = $pdo->prepare("
            SELECT user_id
            FROM `USER`
            WHERE email = ? AND user_id != ?
        ");

        $stmt->execute([$email, $userId]);

        if ($stmt->fetch()) {
            $errors[] = "This email address is already registered to another account.";
        }
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE `USER`
                SET full_name = ?, email = ?
                WHERE user_id = ?
            ");

            $stmt->execute([
                $fullName,
                $email,
                $userId
            ]);

            $stmt = $pdo->prepare("
                UPDATE CLIENT
                SET
                    organization_name = ?,
                    client_type = ?,
                    organization_type = ?,
                    business_description = ?,
                    country = ?
                WHERE user_id = ?
            ");

            $stmt->execute([
                $organizationName !== "" ? $organizationName : null,
                $clientType,
                $organizationType !== "" ? $organizationType : null,
                $businessDescription !== "" ? $businessDescription : null,
                $country,
                $userId
            ]);

            $stmt = $pdo->prepare("
                DELETE FROM USER_PHONE
                WHERE user_id = ?
            ");

            $stmt->execute([$userId]);

            if (!empty($phoneNumbersInput)) {

                $stmt = $pdo->prepare("
                    INSERT INTO USER_PHONE (user_id, phone_number)
                    VALUES (?, ?)
                ");

                foreach ($phoneNumbersInput as $phone) {
                    $stmt->execute([$userId, $phone]);
                }
            }

            $pdo->commit();

            header("Location: profile.php?updated=1");
            exit;

        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = "Unable to update your profile. Please check your information and try again.";
        }
    }

    $profile["full_name"] = $fullName;
    $profile["email"] = $email;
    $profile["client_type"] = $clientType;
    $profile["organization_name"] = $organizationName;
    $profile["organization_type"] = $organizationType;
    $profile["business_description"] = $businessDescription;
    $profile["country"] = $country;
    $phoneNumbers = $phoneNumbersInput;
}

if (isset($_GET["updated"])) {
    $message = "Your profile has been updated successfully.";
}

$phoneText = implode("\n", $phoneNumbers);
$initial = strtoupper(substr($profile["full_name"], 0, 1));

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Profile | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .profile-page {
            padding-top: 35px;
            padding-bottom: 55px;
        }

        .profile-hero {
            background: #CAF0F8;
            border: 1px solid #ADE8F4;
            padding: 40px 45px;
            margin-bottom: 30px;
        }

        .profile-hero .eyebrow {
            color: #0077B6;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .profile-hero h1 {
            color: #03045E;
            font-size: 36px;
            margin: 14px 0;
        }

        .profile-hero h1 span {
            color: #0077B6;
        }

        .profile-hero p {
            color: #718096;
            margin: 0;
        }

        .profile-layout {
            display: grid;
            grid-template-columns: 280px minmax(0, 1fr);
            gap: 25px;
            align-items: start;
        }

        .profile-summary,
        .profile-form-panel {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
        }

        .profile-summary {
            padding: 28px 20px;
            text-align: center;
        }

        .profile-avatar {
            width: 85px;
            height: 85px;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #0077B6;
            color: #FFFFFF;
            font-size: 34px;
            font-weight: 700;
        }

        .profile-summary h2 {
            color: #03045E;
            font-size: 19px;
            margin: 0 0 7px;
        }

        .profile-summary p {
            color: #718096;
            font-size: 13px;
            margin: 0 0 16px;
            overflow-wrap: anywhere;
        }

        .account-badge {
            display: inline-block;
            background: #EAF8FC;
            color: #0077B6;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .profile-summary .joined {
            border-top: 1px solid #E2E8F0;
            margin-top: 22px;
            padding-top: 17px;
            color: #718096;
            font-size: 12px;
        }

        .profile-form-panel {
            padding: 28px;
        }

        .form-heading {
            margin-bottom: 25px;
        }

        .form-heading h2 {
            color: #03045E;
            font-size: 21px;
            margin: 0 0 7px;
        }

        .form-heading p {
            color: #718096;
            font-size: 13px;
            margin: 0;
        }

        .form-section-title {
            color: #023E8A;
            font-size: 16px;
            font-weight: 700;
            padding-bottom: 12px;
            margin: 25px 0 18px;
            border-bottom: 1px solid #E2E8F0;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group {
            margin-bottom: 19px;
        }

        .form-group label {
            display: block;
            color: #263445;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 12px 13px;
            border: 1px solid #CBD5E0;
            border-radius: 8px;
            background: #FFFFFF;
            color: #263445;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #0077B6;
            box-shadow: 0 0 0 3px rgba(0, 119, 182, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            line-height: 1.6;
        }

        .form-hint {
            color: #718096;
            font-size: 12px;
            margin-top: 7px;
            line-height: 1.5;
        }

        .profile-alert {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: #E8F8EF;
            border: 1px solid #B7E4C7;
            color: #166534;
        }

        .alert-error {
            background: #FDE2E2;
            border: 1px solid #FECACA;
            color: #B42318;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .save-button {
            padding: 13px 22px;
            background: #0077B6;
            border: none;
            border-radius: 8px;
            color: #FFFFFF;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .save-button:hover {
            background: #023E8A;
        }

        .cancel-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 13px 22px;
            background: #F1F5F9;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
            color: #475569;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .cancel-button:hover {
            background: #E2E8F0;
        }

        @media (max-width: 850px) {
            .profile-layout {
                grid-template-columns: 1fr;
            }

            .profile-summary {
                display: flex;
                align-items: center;
                text-align: left;
                gap: 18px;
                flex-wrap: wrap;
            }

            .profile-avatar {
                margin: 0;
                flex-shrink: 0;
            }

            .profile-summary .joined {
                width: 100%;
            }
        }

        @media (max-width: 600px) {
            .profile-hero {
                padding: 28px 22px;
            }

            .profile-hero h1 {
                font-size: 29px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .profile-form-panel {
                padding: 20px;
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

<nav class="navigation" aria-label="Client navigation">
    <div class="container nav-content">
        <a href="dashboard.php">Dashboard</a>
        <a href="../projects/my_projects.php">My Projects</a>
        <a href="../projects/create.php">Create Project</a>
        <a href="../proposals/manage.php">Proposals</a>
        <a href="../assignments/my_assignments.php">Assignments</a>
        <a href="profile.php" class="active">My Profile</a>
    </div>
</nav>

<main class="container profile-page">

    <section class="profile-hero">
        <span class="eyebrow">ACCOUNT SETTINGS</span>
        <h1>Client <span>Profile</span></h1>
        <p>Manage your personal information and organization details.</p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="profile-alert alert-success">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="profile-alert alert-error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="profile-layout">

        <aside class="profile-summary">

            <div class="profile-avatar">
                <?= e($initial) ?>
            </div>

            <div>
                <h2><?= e($profile["full_name"]) ?></h2>
                <p><?= e($profile["email"]) ?></p>
                <span class="account-badge">
                    <?= e($profile["client_type"]) ?> Client
                </span>
            </div>

            <div class="joined">
                Member since <?= date("F Y", strtotime($profile["created_at"])) ?>
            </div>

        </aside>

        <section class="profile-form-panel">

            <div class="form-heading">
                <h2>Edit Profile Information</h2>
                <p>Update your details and keep your account information accurate.</p>
            </div>

            <form action="profile.php" method="POST">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

                <h3 class="form-section-title">Personal Information</h3>

                <div class="form-grid">

                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            maxlength="100"
                            value="<?= e($profile["full_name"]) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="255"
                            value="<?= e($profile["email"]) ?>"
                            required
                        >
                    </div>

                </div>

                <div class="form-group">
                    <label for="phone_numbers">Phone Number(s)</label>
                    <textarea
                        id="phone_numbers"
                        name="phone_numbers"
                        rows="3"
                        placeholder="Enter phone numbers, one per line"
                    ><?= e($phoneText) ?></textarea>
                    <p class="form-hint">You can enter multiple phone numbers, one per line.</p>
                </div>

                <h3 class="form-section-title">Client Information</h3>

                <div class="form-grid">

                    <div class="form-group">
                        <label for="client_type">Client Type</label>
                        <select id="client_type" name="client_type" required>
                            <option value="individual" <?= $profile["client_type"] === "individual" ? "selected" : "" ?>>Individual</option>
                            <option value="organization" <?= $profile["client_type"] === "organization" ? "selected" : "" ?>>Organization</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="country">Country</label>
                        <input
                            type="text"
                            id="country"
                            name="country"
                            maxlength="100"
                            value="<?= e($profile["country"]) ?>"
                            required
                        >
                    </div>

                </div>

                <div id="organizationFields">

                    <div class="form-grid">

                        <div class="form-group">
                            <label for="organization_name">Organization Name</label>
                            <input
                                type="text"
                                id="organization_name"
                                name="organization_name"
                                maxlength="150"
                                value="<?= e($profile["organization_name"]) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="organization_type">Organization Type</label>
                            <input
                                type="text"
                                id="organization_type"
                                name="organization_type"
                                maxlength="100"
                                placeholder="e.g. Technology, Education, Healthcare"
                                value="<?= e($profile["organization_type"]) ?>"
                            >
                        </div>

                    </div>

                </div>

                <div class="form-group">
                    <label for="business_description">Business / Client Description</label>
                    <textarea
                        id="business_description"
                        name="business_description"
                        rows="5"
                        placeholder="Tell freelancers about yourself, your organization or the type of projects you usually publish..."
                    ><?= e($profile["business_description"]) ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="save-button">Save Changes</button>
                    <a href="dashboard.php" class="cancel-button">Cancel</a>
                </div>

            </form>

        </section>

    </div>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

<script>
const clientType = document.getElementById("client_type");
const organizationFields = document.getElementById("organizationFields");
const organizationName = document.getElementById("organization_name");

function updateOrganizationFields() {
    const isOrganization = clientType.value === "organization";

    organizationFields.style.display = isOrganization ? "block" : "none";
    organizationName.required = isOrganization;
}

clientType.addEventListener("change", updateOrganizationFields);
updateOrganizationFields();
</script>

</body>
</html>
