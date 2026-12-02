
<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "freelancer") {
    header("Location: ../auth/login.php");
    exit;
}

$freelancerId = (int) $_SESSION["user_id"];
$assignmentId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $assignmentId = filter_input(INPUT_POST, "assignment_id", FILTER_VALIDATE_INT);
}

if (!$assignmentId || $assignmentId < 1) {
    exit("Invalid assignment.");
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$stmt = $pdo->prepare("
    SELECT
        a.assignment_id,
        a.agreed_amount,
        a.assignment_status,
        a.start_date,
        p.project_id,
        p.project_title,
        pr.user_id AS freelancer_id,
        u.full_name AS client_name
    FROM ASSIGNMENT a
    INNER JOIN PROPOSAL pr ON a.proposal_id = pr.proposal_id
    INNER JOIN PROJECT p ON pr.project_id = p.project_id
    INNER JOIN USER_PROJECT up ON p.project_id = up.project_id
    INNER JOIN `USER` u ON up.user_id = u.user_id
    WHERE a.assignment_id = ?
      AND pr.user_id = ?
    LIMIT 1
");
$stmt->execute([$assignmentId, $freelancerId]);
$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    exit("Assignment not found.");
}

$error = "";
$success = isset($_GET["success"]) ? "Your completed work has been submitted successfully." : "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrfToken = $_POST["csrf_token"] ?? "";
    $sessionToken = $_SESSION["csrf_token"] ?? "";

    if (!$sessionToken || !hash_equals($sessionToken, $csrfToken)) {
        $error = "Invalid request. Please refresh the page and try again.";
    } elseif ($assignment["assignment_status"] !== "in_progress") {
        $error = "This assignment cannot be submitted again.";
    } else {
        $githubLink = trim($_POST["github_link"] ?? "");
        $deliveryMessage = trim($_POST["delivery_message"] ?? "");

        if ($githubLink !== "") {
            $githubHost = strtolower(parse_url($githubLink, PHP_URL_HOST) ?? "");

            if (
                !filter_var($githubLink, FILTER_VALIDATE_URL) ||
                !in_array($githubHost, ["github.com", "www.github.com"], true)
            ) {
                $error = "Please enter a valid GitHub repository link.";
            }
        }

        if (!$error && $githubLink === "" && empty($_FILES["delivery_files"]["name"][0])) {
            $error = "Please upload at least one file or provide a GitHub repository link.";
        }

        if (!$error && strlen($deliveryMessage) > 3000) {
            $error = "The delivery message must not exceed 3000 characters.";
        }

        $uploadDirectory = __DIR__ . "/../uploads/deliveries/" . $assignmentId;

        if (!$error && !is_dir($uploadDirectory)) {
            if (!mkdir($uploadDirectory, 0755, true)) {
                $error = "Unable to create the delivery folder. Check folder permissions.";
            }
        }

        if (!$error) {
            $allowedExtensions = [
                "pdf", "doc", "docx", "txt", "zip",
                "png", "jpg", "jpeg", "csv", "xlsx",
                "pptx", "ppt", "rar"
            ];

            $fileCount = count($_FILES["delivery_files"]["name"] ?? []);

            if ($fileCount > 10) {
                $error = "You can upload a maximum of 10 files.";
            }

            if (!$error && $fileCount > 0) {
                for ($i = 0; $i < $fileCount; $i++) {
                    if ($_FILES["delivery_files"]["error"][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($_FILES["delivery_files"]["error"][$i] !== UPLOAD_ERR_OK) {
                        $error = "One or more files could not be uploaded.";
                        break;
                    }

                    $originalName = $_FILES["delivery_files"]["name"][$i];
                    $temporaryPath = $_FILES["delivery_files"]["tmp_name"][$i];
                    $fileSize = $_FILES["delivery_files"]["size"][$i];
                    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

                    if (!in_array($extension, $allowedExtensions, true)) {
                        $error = "One or more files have an unsupported file type.";
                        break;
                    }

                    if ($fileSize > 15 * 1024 * 1024) {
                        $error = "Each file must be smaller than 15 MB.";
                        break;
                    }

                    if (!is_uploaded_file($temporaryPath)) {
                        $error = "Invalid file upload.";
                        break;
                    }
                }
            }
        }

        if (!$error) {
            $uploadedFiles = [];

            if ($fileCount > 0) {
                for ($i = 0; $i < $fileCount; $i++) {
                    if ($_FILES["delivery_files"]["error"][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    $originalName = basename($_FILES["delivery_files"]["name"][$i]);
                    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                    $storedName = bin2hex(random_bytes(8)) . "." . $extension;
                    $destination = $uploadDirectory . "/" . $storedName;

                    if (!move_uploaded_file($_FILES["delivery_files"]["tmp_name"][$i], $destination)) {
                        $error = "Unable to save one or more uploaded files.";
                        break;
                    }

                    $uploadedFiles[] = [
                        "stored" => $storedName,
                        "original" => $originalName
                    ];
                }
            }

            if (!$error) {
                file_put_contents($uploadDirectory . "/github_link.txt", $githubLink);
                file_put_contents($uploadDirectory . "/delivery_message.txt", $deliveryMessage);

                $fileList = [];

                foreach ($uploadedFiles as $file) {
                    $fileList[] = $file["stored"] . "|" . $file["original"];
                }

                file_put_contents($uploadDirectory . "/files.txt", implode(PHP_EOL, $fileList));

                try {
                    $pdo->beginTransaction();

                    $updateAssignment = $pdo->prepare("
                        UPDATE ASSIGNMENT
                        SET assignment_status = 'completed',
                            completion_date = CURDATE()
                        WHERE assignment_id = ?
                          AND assignment_status = 'in_progress'
                    ");
                    $updateAssignment->execute([$assignmentId]);

                    if ($updateAssignment->rowCount() !== 1) {
                        throw new Exception("This assignment has already been submitted.");
                    }

                    $updateProject = $pdo->prepare("
                        UPDATE PROJECT
                        SET project_status = 'completed'
                        WHERE project_id = ?
                    ");
                    $updateProject->execute([$assignment["project_id"]]);

                    $pdo->commit();

                    header("Location: submit_work.php?id=" . $assignmentId . "&success=1");
                    exit;
                } catch (Exception $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $error = "Unable to submit your work. Please try again.";
                }
            }
        }
    }
}

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];
$isCompleted = $assignment["assignment_status"] === "completed";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Work | FreelancerAI</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .submission-section {
            max-width: 850px;
            margin: 35px auto 70px;
        }

        .submission-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 30px;
            margin-top: 24px;
        }

        .submission-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-top: 20px;
        }

        .detail-box {
            background: #f5f8fa;
            border-radius: 10px;
            padding: 16px;
        }

        .detail-box small {
            display: block;
            color: #718096;
            margin-bottom: 7px;
        }

        .detail-box strong {
            color: #03045e;
        }

        .upload-area {
            border: 2px dashed #48cae4;
            border-radius: 12px;
            padding: 35px 20px;
            text-align: center;
            background: #f5fcfe;
            cursor: pointer;
            margin-top: 12px;
        }

        .upload-area.dragging {
            background: #e6f8fc;
            border-color: #0077b6;
        }

        .upload-area strong {
            display: block;
            color: #023e8a;
            margin-bottom: 8px;
        }

        .upload-area span {
            color: #718096;
            font-size: 14px;
        }

        .upload-area input {
            display: none;
        }

        .file-list {
            margin-top: 12px;
            color: #263445;
            font-size: 14px;
        }

        .submission-field {
            margin-top: 22px;
        }

        .submission-field label {
            display: block;
            font-weight: 600;
            color: #263445;
            margin-bottom: 9px;
        }

        .submission-field input,
        .submission-field textarea {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #dce4ec;
            border-radius: 8px;
            font: inherit;
        }

        .submission-field textarea {
            min-height: 120px;
            resize: vertical;
        }

        .submit-work-button {
            width: 100%;
            border: 0;
            border-radius: 8px;
            padding: 15px;
            margin-top: 25px;
            background: #0077b6;
            color: white;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }

        .submit-work-button:hover {
            background: #023e8a;
        }

        .notice {
            padding: 14px 16px;
            border-radius: 8px;
            margin-top: 20px;
        }

        .notice.error {
            background: #fff0f0;
            color: #a12626;
        }

        .notice.success {
            background: #eaf8ef;
            color: #176b38;
        }

        .completed-panel {
            background: #eaf8ef;
            border: 1px solid #b9e5c8;
            border-radius: 12px;
            padding: 24px;
            margin-top: 24px;
            color: #176b38;
        }

        @media (max-width: 600px) {
            .submission-card {
                padding: 20px;
            }

            .submission-details {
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
        <a href="../proposals/my_proposals.php">My Proposals</a>
        <a href="my_assignments.php" class="active">Assignments</a>
        <a href="../freelancer/profile.php">My Profile</a>
    </div>
</nav>

<main class="container submission-section">

    <section class="hero">
        <div>
            <span class="eyebrow">PROJECT DELIVERY</span>
            <h1>Submit Your <span>Work</span></h1>
            <p>Upload your completed project files or provide your GitHub repository link.</p>
        </div>
    </section>

    <section class="submission-card">

        <h2><?= e($assignment["project_title"]) ?></h2>
        <p>Client: <?= e($assignment["client_name"]) ?></p>

        <div class="submission-details">
            <div class="detail-box">
                <small>Agreed Amount</small>
                <strong>Rs. <?= number_format((float) $assignment["agreed_amount"], 2) ?></strong>
            </div>

            <div class="detail-box">
                <small>Assignment Status</small>
                <strong><?= e(ucwords(str_replace("_", " ", $assignment["assignment_status"]))) ?></strong>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="notice success"><?= e($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="notice error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($isCompleted): ?>

            <div class="completed-panel">
                <h3>Work Submitted Successfully</h3>
                <p>Your assignment has been marked as completed. The client can now review your delivery and proceed with payment.</p>
            </div>

        <?php else: ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="assignment_id" value="<?= (int) $assignmentId ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="submission-field">
                    <label>Project Files</label>

                    <label class="upload-area" id="uploadArea">
                        <input type="file" name="delivery_files[]" id="deliveryFiles" multiple>
                        <strong>Drag and drop your files here</strong>
                        <span>Or click to browse your computer</span>
                        <span>Maximum 10 files, 15 MB each</span>
                    </label>

                    <div class="file-list" id="fileList"></div>
                </div>

                <div class="submission-field">
                    <label for="githubLink">GitHub Repository Link</label>
                    <input
                        type="url"
                        id="githubLink"
                        name="github_link"
                        placeholder="https://github.com/username/project"
                    >
                </div>

                <div class="submission-field">
                    <label for="deliveryMessage">Delivery Message</label>
                    <textarea
                        id="deliveryMessage"
                        name="delivery_message"
                        maxlength="3000"
                        placeholder="Briefly describe your completed work..."
                    ></textarea>
                </div>

                <button type="submit" class="submit-work-button">
                    Submit Completed Work
                </button>
            </form>

        <?php endif; ?>

    </section>

</main>

<footer>
    <div class="container footer-content">
        <p>&copy; 2026 FreelancerAI. All rights reserved.</p>
        <p>Your Skills. Your Intelligence. Your Opportunities.</p>
    </div>
</footer>

<script>
const uploadArea = document.getElementById("uploadArea");
const fileInput = document.getElementById("deliveryFiles");
const fileList = document.getElementById("fileList");

if (uploadArea && fileInput) {
    uploadArea.addEventListener("dragover", function(event) {
        event.preventDefault();
        uploadArea.classList.add("dragging");
    });

    uploadArea.addEventListener("dragleave", function() {
        uploadArea.classList.remove("dragging");
    });

    uploadArea.addEventListener("drop", function(event) {
        event.preventDefault();
        uploadArea.classList.remove("dragging");
        fileInput.files = event.dataTransfer.files;
        displayFiles();
    });

    fileInput.addEventListener("change", displayFiles);

    function displayFiles() {
        fileList.innerHTML = "";

        Array.from(fileInput.files).forEach(function(file) {
            const item = document.createElement("div");
            item.textContent = "✓ " + file.name;
            fileList.appendChild(item);
        });
    }
}
</script>

</body>
</html>
