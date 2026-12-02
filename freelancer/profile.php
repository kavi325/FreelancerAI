

<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "freelancer") {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $fullName = trim($_POST["full_name"] ?? "");
    $country = trim($_POST["country"] ?? "");
    $title = trim($_POST["professional_title"] ?? "");
    $biography = trim($_POST["biography"] ?? "");
    $experience = $_POST["experience_years"] ?? 0;
    $rate = $_POST["hourly_rate"] ?? 0;
    $availability = $_POST["availability_status"] ?? "available";

    if (
        $fullName === "" ||
        $country === "" ||
        $title === "" ||
        $biography === "" ||
        !is_numeric($experience) ||
        !is_numeric($rate) ||
        (float)$experience < 0 ||
        (float)$experience > 999.9 ||
        (float)$rate < 0 ||
        !in_array($availability, ["available", "busy", "unavailable"], true)
    ) {
        $message = "Please enter valid profile information.";
        $messageType = "error";
    } else {
        try {
            $pdo->beginTransaction();

            $userStmt = $pdo->prepare(
                "UPDATE USER SET full_name = ? WHERE user_id = ?"
            );
            $userStmt->execute([$fullName, $userId]);

            $profileStmt = $pdo->prepare(
                "UPDATE FREELANCER
                 SET professional_title = ?,
                     biography = ?,
                     experience_years = ?,
                     hourly_rate = ?,
                     country = ?,
                     availability_status = ?
                 WHERE user_id = ?"
            );

            $profileStmt->execute([
                $title,
                $biography,
                $experience,
                $rate,
                $country,
                $availability,
                $userId
            ]);

            $pdo->commit();

            $message = "Your profile has been updated successfully!";
            $messageType = "success";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = "Unable to update your profile. Please try again.";
            $messageType = "error";
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT u.full_name, u.email, f.professional_title,
            f.biography, f.experience_years, f.hourly_rate,
            f.country, f.availability_status
     FROM USER u
     INNER JOIN FREELANCER f ON u.user_id = f.user_id
     WHERE u.user_id = ?"
);

$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    exit("Freelancer profile not found.");
}

$fullName = $profile["full_name"];
$initial = strtoupper(substr($fullName, 0, 1));
$availability = $profile["availability_status"] ?? "available";

$availabilityLabels = [
    "available" => "Available for Work",
    "busy" => "Currently Busy",
    "unavailable" => "Not Available"
];

$availabilityLabel = $availabilityLabels[$availability] ?? "Availability Not Set";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | FreelancerAI</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #F5F8FA;
            color: #263445;
        }

        .profile-page {
            max-width: 1180px;
            margin: auto;
            padding: 38px 25px 65px;
        }

        .profile-hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(120deg, #03045E, #023E8A 55%, #0077B6);
            color: white;
            border-radius: 18px;
            padding: 38px 42px;
            margin-bottom: 28px;
        }

        .profile-hero::after {
            content: "";
            position: absolute;
            width: 280px;
            height: 280px;
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 50%;
            right: 65px;
            top: -145px;
        }

        .profile-hero-content {
            position: relative;
            z-index: 1;
        }

        .hero-eyebrow {
            display: inline-block;
            background: rgba(255,255,255,.14);
            border: 1px solid rgba(255,255,255,.17);
            border-radius: 30px;
            padding: 7px 13px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 15px;
        }

        .profile-hero h1 {
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -.8px;
            margin-bottom: 10px;
        }

        .profile-hero h1 span {
            color: #48CAE4;
        }

        .profile-hero p {
            color: #DCEBFF;
            font-size: 13px;
            line-height: 1.7;
            max-width: 550px;
        }

        .profile-layout {
            display: grid;
            grid-template-columns: 290px minmax(0, 1fr);
            gap: 24px;
            align-items: start;
        }

        .profile-sidebar,
        .profile-form-card {
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(20, 60, 90, .035);
        }

        .profile-sidebar {
            padding: 27px 23px;
            text-align: center;
            position: sticky;
            top: 25px;
        }

        .profile-avatar {
            width: 88px;
            height: 88px;
            margin: 0 auto 16px;
            border-radius: 25px;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, #0077B6, #48CAE4);
            color: white;
            font-size: 35px;
            font-weight: 800;
            box-shadow: 0 8px 20px rgba(0,119,182,.2);
        }

        .profile-sidebar h2 {
            font-size: 17px;
            color: #03045E;
            margin-bottom: 6px;
            overflow-wrap: anywhere;
        }

        .profile-title {
            color: #718096;
            font-size: 12px;
            line-height: 1.6;
            margin-bottom: 17px;
        }

        .availability-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 13px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 700;
        }

        .availability-badge::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
        }

        .availability-available {
            background: #E7F8EF;
            color: #16834F;
        }

        .availability-busy {
            background: #FFF4E5;
            color: #B76B0B;
        }

        .availability-unavailable {
            background: #FDECEC;
            color: #C03939;
        }

        .sidebar-divider {
            height: 1px;
            background: #EDF1F5;
            margin: 24px 0;
        }

        .profile-sidebar-info {
            text-align: left;
        }

        .info-row {
            margin-bottom: 18px;
        }

        .info-row:last-child {
            margin-bottom: 0;
        }

        .info-label {
            display: block;
            color: #91A0AF;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .6px;
            margin-bottom: 6px;
        }

        .info-value {
            color: #35465A;
            font-size: 12px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .profile-form-card {
            padding: 30px;
        }

        .form-heading {
            padding-bottom: 22px;
            border-bottom: 1px solid #EDF1F5;
            margin-bottom: 25px;
        }

        .form-heading h2 {
            color: #03045E;
            font-size: 19px;
            margin-bottom: 7px;
        }

        .form-heading p {
            color: #718096;
            font-size: 12px;
            line-height: 1.6;
        }

        .profile-message {
            padding: 13px 16px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 22px;
            line-height: 1.5;
        }

        .profile-message.success {
            background: #E7F8EF;
            color: #16834F;
            border: 1px solid #C6EBD5;
        }

        .profile-message.error {
            background: #FDECEC;
            color: #C03939;
            border: 1px solid #F5CCCC;
        }

        .form-section-title {
            color: #023E8A;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .7px;
            margin: 27px 0 17px;
        }

        .form-section-title:first-of-type {
            margin-top: 0;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 19px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 0;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: #35465A;
            font-size: 11px;
            font-weight: 700;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            border: 1px solid #DCE5EC;
            background: #FBFCFD;
            border-radius: 9px;
            padding: 12px 14px;
            font-family: inherit;
            font-size: 12px;
            color: #263445;
            outline: none;
            transition: .2s ease;
        }

        .form-group input,
        .form-group select {
            height: 45px;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 130px;
            line-height: 1.7;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            background: #fff;
            border-color: #48CAE4;
            box-shadow: 0 0 0 3px rgba(72,202,228,.13);
        }

        .form-group input:disabled {
            background: #F0F4F7;
            color: #8291A1;
            cursor: not-allowed;
        }

        .field-hint {
            font-size: 10px;
            color: #91A0AF;
            line-height: 1.5;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 12px;
            border-top: 1px solid #EDF1F5;
            padding-top: 24px;
            margin-top: 28px;
        }

        .btn-save,
        .btn-cancel {
            min-height: 43px;
            padding: 0 21px;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s ease;
            text-decoration: none;
        }

        .btn-save {
            border: none;
            color: white;
            background: linear-gradient(110deg, #023E8A, #0077B6);
        }

        .btn-save:hover {
            background: #03045E;
            transform: translateY(-1px);
        }

        .btn-cancel {
            color: #526477;
            background: #F1F5F8;
            border: 1px solid #E2E8F0;
        }

        .btn-cancel:hover {
            background: #E6EDF2;
        }

        @media (max-width: 850px) {
            .profile-layout {
                grid-template-columns: 1fr;
            }

            .profile-sidebar {
                position: static;
            }
        }

        @media (max-width: 600px) {
            .profile-page {
                padding: 25px 15px 45px;
            }

            .profile-hero {
                padding: 29px 24px;
            }

            .profile-hero h1 {
                font-size: 25px;
            }

            .profile-form-card {
                padding: 22px 18px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .form-actions {
                flex-direction: column-reverse;
                align-items: stretch;
            }

            .btn-save,
            .btn-cancel {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="container header-content">
        <a href="../index.php" class="logo">Freelancer<span>AI</span></a>
        <a href="profile.php" class="account-link">My Account</a>
    </div>
</header>

<nav class="navigation">
    <div class="container nav-content">
        <a href="dashboard.php">Dashboard</a>
        <a href="profile.php" class="active">My Profile</a>
        <a href="skills.php">My Skills</a>
        <a href="../projects/browse.php">Browse Projects</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>

<main class="profile-page">

    <section class="profile-hero">
        <div class="profile-hero-content">
            <span class="hero-eyebrow">FREELANCER PROFILE</span>
            <h1>Manage Your <span>Professional Profile</span></h1>
            <p>
                Your profile is your professional identity on FreelancerAI.
                Keep your information updated so clients can understand your experience and expertise.
            </p>
        </div>
    </section>

    <div class="profile-layout">

        <aside class="profile-sidebar">

            <div class="profile-avatar"><?= htmlspecialchars($initial) ?></div>

            <h2><?= htmlspecialchars($fullName) ?></h2>

            <p class="profile-title">
                <?= htmlspecialchars($profile["professional_title"] ?: "Professional Freelancer") ?>
            </p>

            <span class="availability-badge availability-<?= htmlspecialchars($availability) ?>">
                <?= htmlspecialchars($availabilityLabel) ?>
            </span>

            <div class="sidebar-divider"></div>

            <div class="profile-sidebar-info">

                <div class="info-row">
                    <span class="info-label">Email Address</span>
                    <span class="info-value"><?= htmlspecialchars($profile["email"]) ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Country</span>
                    <span class="info-value"><?= htmlspecialchars($profile["country"] ?: "Not specified") ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Experience</span>
                    <span class="info-value">
                        <?= htmlspecialchars($profile["experience_years"] ?? "0") ?> years
                    </span>
                </div>

                <div class="info-row">
                    <span class="info-label">Hourly Rate</span>
                    <span class="info-value">
                        Rs. <?= number_format((float)($profile["hourly_rate"] ?? 0), 2) ?> / hour
                    </span>
                </div>

            </div>

        </aside>

        <section class="profile-form-card">

            <div class="form-heading">
                <h2>Personal Information</h2>
                <p>Update your personal details and professional information below.</p>
            </div>

            <?php if ($message !== ""): ?>
                <div class="profile-message <?= htmlspecialchars($messageType) ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="profile.php">

                <h3 class="form-section-title">Basic Information</h3>

                <div class="form-grid">

                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            value="<?= htmlspecialchars($profile["full_name"]) ?>"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            value="<?= htmlspecialchars($profile["email"]) ?>"
                            disabled
                        >
                        <span class="field-hint">Your registered email address cannot be changed here.</span>
                    </div>

                    <div class="form-group">
                        <label for="country">Country</label>
                        <input
                            type="text"
                            id="country"
                            name="country"
                            value="<?= htmlspecialchars($profile["country"] ?? "") ?>"
                            maxlength="100"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="availability_status">Availability Status</label>
                        <select id="availability_status" name="availability_status" required>
                            <option value="available" <?= $availability === "available" ? "selected" : "" ?>>
                                Available for Work
                            </option>
                            <option value="busy" <?= $availability === "busy" ? "selected" : "" ?>>
                                Currently Busy
                            </option>
                            <option value="unavailable" <?= $availability === "unavailable" ? "selected" : "" ?>>
                                Not Available
                            </option>
                        </select>
                    </div>

                </div>

                <h3 class="form-section-title">Professional Information</h3>

                <div class="form-grid">

                    <div class="form-group full-width">
                        <label for="professional_title">Professional Title</label>
                        <input
                            type="text"
                            id="professional_title"
                            name="professional_title"
                            value="<?= htmlspecialchars($profile["professional_title"] ?? "") ?>"
                            placeholder="e.g. Machine Learning Engineer"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="form-group full-width">
                        <label for="biography">Professional Biography</label>
                        <textarea
                            id="biography"
                            name="biography"
                            rows="6"
                            maxlength="5000"
                            placeholder="Tell clients about your experience, expertise and the services you provide..."
                            required
                        ><?= htmlspecialchars($profile["biography"] ?? "") ?></textarea>
                        <span class="field-hint">Write a short introduction that helps clients understand what you do.</span>
                    </div>

                    <div class="form-group">
                        <label for="experience_years">Years of Experience</label>
                        <input
                            type="number"
                            id="experience_years"
                            name="experience_years"
                            min="0"
                            max="999.9"
                            step="0.1"
                            value="<?= htmlspecialchars($profile["experience_years"] ?? "0") ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="hourly_rate">Hourly Rate (Rs.)</label>
                        <input
                            type="number"
                            id="hourly_rate"
                            name="hourly_rate"
                            min="0"
                            step="0.01"
                            value="<?= htmlspecialchars($profile["hourly_rate"] ?? "0") ?>"
                            required
                        >
                        <span class="field-hint">Your expected payment per working hour.</span>
                    </div>

                </div>

                <div class="form-actions">
                    <a href="dashboard.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-save">Save Changes&nbsp; →</button>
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

</body>
</html>
