
<?php
require_once "../includes/admin_guard.php";

$adminName = $_SESSION["full_name"] ?? "Administrator";

if (!function_exists("e")) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .settings-content {
            padding: 28px;
        }

        .settings-intro {
            margin-bottom: 26px;
        }

        .settings-intro h2 {
            font-size: 21px;
            color: #263445;
            margin-bottom: 7px;
        }

        .settings-intro p {
            color: #718096;
            font-size: 14px;
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 22px;
            align-items: stretch;
        }

        .settings-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 13px;
            padding: 25px;
            box-shadow: 0 3px 12px rgba(3, 4, 94, 0.035);
        }

        .settings-card-header {
            display: flex;
            align-items: center;
            gap: 13px;
            margin-bottom: 23px;
        }

        .settings-icon {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #EAF8FC;
            color: #0077B6;
            font-size: 22px;
        }

        .settings-card-header h3 {
            font-size: 17px;
            color: #263445;
            margin: 0 0 4px;
        }

        .settings-card-header p {
            font-size: 12px;
            color: #718096;
            margin: 0;
        }

        .info-item {
            padding: 15px 0;
            border-bottom: 1px solid #EDF1F5;
        }

        .info-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .info-label {
            display: block;
            color: #718096;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 7px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .info-value {
            display: block;
            color: #263445;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.6;
        }

        .platform-name {
            color: #0077B6;
            font-size: 17px;
            font-weight: 700;
        }

        .version-tag {
            display: inline-block;
            background: #E6F8FC;
            color: #0077B6;
            padding: 5px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .about-logo {
            background: linear-gradient(135deg, #03045E, #0077B6, #00B4D8);
            color: #FFFFFF;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .about-logo h2 {
            font-size: 25px;
            margin: 0 0 7px;
            color: #FFFFFF;
        }

        .about-logo h2 span {
            color: #90E0EF;
        }

        .about-logo p {
            font-size: 12px;
            color: #E0F7FC;
            margin: 0;
        }

        .about-description {
            color: #526174;
            font-size: 14px;
            line-height: 1.8;
            margin-bottom: 20px;
        }

        .about-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding-top: 17px;
            border-top: 1px solid #EDF1F5;
            color: #718096;
            font-size: 12px;
        }

        .project-label {
            display: inline-block;
            background: #F0F4FF;
            color: #023E8A;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
        }

        @media (max-width: 900px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .settings-content {
                padding: 18px;
            }

            .settings-card {
                padding: 19px;
            }

            .about-footer {
                flex-direction: column;
                align-items: flex-start;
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

            <a href="dashboard.php" class="sidebar-link">
                <span>▦</span> Dashboard
            </a>

            <a href="users.php" class="sidebar-link">
                <span>♙</span> All Users
            </a>

            <a href="freelancers.php" class="sidebar-link">
                <span>♧</span> Freelancers
            </a>

            <a href="clients.php" class="sidebar-link">
                <span>♧</span> Clients
            </a>

            <a href="projects.php" class="sidebar-link">
                <span>▣</span> Projects
            </a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">PLATFORM CONTROL</span>

            <a href="management.php" class="sidebar-link">
                <span>♙</span> Management
            </a>

            <a href="administrators.php" class="sidebar-link">
                <span>♜</span> Super Admins
            </a>

            <a href="services.php" class="sidebar-link">
                <span>✧</span> AI Services
            </a>
        </div>

        <div class="sidebar-section">
            <span class="sidebar-label">FINANCIAL CONTROL</span>

            <a href="payments.php" class="sidebar-link">
                <span>▤</span> Payments
            </a>

            <a href="reviews.php" class="sidebar-link">
                <span>☆</span> Reviews
            </a>

            <a href="system_settings.php" class="sidebar-link active">
                <span>⚙</span> System Settings
            </a>
        </div>

        <div class="sidebar-bottom">
            <div class="admin-profile">
                <div class="profile-avatar">
                    <?= strtoupper(substr($adminName, 0, 1)) ?>
                </div>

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
                <span class="breadcrumb">Administration / Platform Control</span>
                <h1>System Settings</h1>
            </div>

            <div class="topbar-right">
                <span class="admin-status">
                    <span></span> System Administrator
                </span>

                <div class="topbar-avatar">
                    <?= strtoupper(substr($adminName, 0, 1)) ?>
                </div>
            </div>
        </header>

        <section class="settings-content">

            <div class="settings-intro">
                <h2>Platform Information</h2>
                <p>View the basic information and details about the FreelancerAI platform.</p>
            </div>

            <div class="settings-grid">

                <div class="settings-card">

                    <div class="settings-card-header">
                        <div class="settings-icon">▤</div>

                        <div>
                            <h3>Platform Information</h3>
                            <p>General platform details</p>
                        </div>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Platform Name</span>
                        <span class="info-value platform-name">FreelancerAI</span>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Platform Version</span>
                        <span class="info-value">
                            <span class="version-tag">Version 1.0.0</span>
                        </span>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Platform Type</span>
                        <span class="info-value">AI-Powered Freelancing Marketplace</span>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Project Category</span>
                        <span class="info-value">Web-Based Application</span>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Project Description</span>
                        <span class="info-value">
                            An online freelancing platform designed to connect clients
                            with skilled freelancers while incorporating AI-powered
                            services to support the freelancing process.
                        </span>
                    </div>

                </div>

                <div class="settings-card">

                    <div class="settings-card-header">
                        <div class="settings-icon">ⓘ</div>

                        <div>
                            <h3>About FreelancerAI</h3>
                            <p>Project overview and application details</p>
                        </div>
                    </div>

                    <div class="about-logo">
                        <h2>Freelancer<span>AI</span></h2>
                        <p>Connecting Talent. Empowering Opportunities.</p>
                    </div>

                    <p class="about-description">
                        FreelancerAI is a web-based freelancing marketplace project
                        developed to provide a platform where clients can discover
                        talented freelancers and manage their projects.
                        The platform brings together project management,
                        freelancer profiles, client accounts, payments, reviews,
                        and AI-related services in one centralized system.
                    </p>

                    <div class="info-item">
                        <span class="info-label">Application Version</span>
                        <span class="info-value">
                            <span class="version-tag">1.0.0</span>
                        </span>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Application Name</span>
                        <span class="info-value">FreelancerAI</span>
                    </div>

                    <div class="info-item">
                        <span class="info-label">Application Purpose</span>
                        <span class="info-value">
                            Freelancing and Project Management
                        </span>
                    </div>

                    <div class="about-footer">
                        <span>FreelancerAI Administration</span>
                        <span class="project-label">University Project</span>
                    </div>

                </div>

            </div>

        </section>

        <footer class="admin-footer">
            <span>FreelancerAI Administration</span>
            <span>Platform Control Centre</span>
        </footer>

    </main>

</div>

</body>
</html>
