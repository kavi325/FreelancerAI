
<?php
$baseUrl = "/FreelancerAI";

$currentPage = basename($_SERVER["PHP_SELF"]);
?>

<div class="top-bar">
    <div class="container top-bar-content">
        <div>
            <a href="<?= $baseUrl ?>/about.php">About Us</a>
            <a href="<?= $baseUrl ?>/auth/login.php">Explore Projects</a>
            <a href="<?= $baseUrl ?>/auth/register.php">Become a Freelancer</a>
        </div>

        <a href="<?= $baseUrl ?>/auth/login.php">Login / Register</a>
    </div>
</div>

<header class="header">
    <div class="container header-content">

        <a href="<?= $baseUrl ?>/index.php" class="logo">
            Freelancer<span>AI</span>
        </a>

        <form class="search-box" action="<?= $baseUrl ?>/projects/browse.php" method="GET">
            <input
                type="text"
                name="search"
                placeholder="Search projects, skills or services..."
                value="<?= htmlspecialchars($_GET["search"] ?? "", ENT_QUOTES, "UTF-8") ?>"
            >

            <button type="submit">⌕</button>
        </form>

        <a href="<?= $baseUrl ?>/auth/login.php" class="account-link">
            My Account
        </a>

    </div>
</header>

<nav class="navigation">
    <div class="container nav-content">

        <a href="<?= $baseUrl ?>/index.php"
           class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">
            Home
        </a>

        <a href="<?= $baseUrl ?>/auth/login.php">
            Browse Projects
        </a>

        <a href="<?= $baseUrl ?>/auth/register.php">
            Find Work
        </a>

        <a href="<?= $baseUrl ?>/auth/register.php">
            Hire Talent
        </a>

        <a href="<?= $baseUrl ?>/auth/login.php">
            Login
        </a>

    </div>
</nav>
