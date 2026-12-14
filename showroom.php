<?php
session_start();
require "db.php";
require "config.php";

$message = "";
$showLoginForm = isset($_GET["admin_login"]);

// Handle inline admin login from showroom.php
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["showroom_login_password"])) {
    if (hash_equals($adminPassword, $_POST["showroom_login_password"])) {
        $_SESSION["is_admin"] = true;
        header("Location: showroom.php");
        exit;
    } else {
        $message = "Incorrect admin password.";
        $showLoginForm = true;
    }
}

// Handle lock / log out from showroom.php
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["lock_admin"])) {
    unset($_SESSION["is_admin"]);
    header("Location: showroom.php");
    exit;
}

$isAdmin = !empty($_SESSION["is_admin"]);

// Handle toggling status or deleting directly from showroom.php when unlocked
if ($isAdmin && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"], $_POST["id"])) {
    $buildId = (int) $_POST["id"];
    $action = $_POST["action"];

    if ($buildId > 0 && $action === "toggle_status") {
        $stmt = mysqli_prepare($conn, "SELECT status FROM builds WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $buildId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $build = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($build) {
            $nextStatus = ($build["status"] === "Ready to Sell") ? "Sold" : "Ready to Sell";
            $updateStmt = mysqli_prepare($conn, "UPDATE builds SET status = ? WHERE id = ?");
            mysqli_stmt_bind_param($updateStmt, "si", $nextStatus, $buildId);

            if (mysqli_stmt_execute($updateStmt)) {
                $message = "Build marked as " . $nextStatus . ".";
            } else {
                $message = "Database error updating status: " . mysqli_error($conn);
            }
            mysqli_stmt_close($updateStmt);
        }
    } elseif ($buildId > 0 && $action === "delete_build") {
        $stmt = mysqli_prepare($conn, "SELECT image_path FROM builds WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $buildId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $build = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        $deleteStmt = mysqli_prepare($conn, "DELETE FROM builds WHERE id = ?");
        mysqli_stmt_bind_param($deleteStmt, "i", $buildId);

        if (mysqli_stmt_execute($deleteStmt)) {
            if (!empty($build["image_path"])) {
                $resolvedUploadDir = realpath(__DIR__ . "/uploads");
                $resolvedFile = realpath(__DIR__ . "/" . $build["image_path"]);
                if (
                    $resolvedUploadDir &&
                    $resolvedFile &&
                    strpos($resolvedFile, $resolvedUploadDir . DIRECTORY_SEPARATOR) === 0 &&
                    is_file($resolvedFile)
                ) {
                    unlink($resolvedFile);
                }
            }
            $message = "Build listing deleted.";
        } else {
            $message = "Database error deleting build: " . mysqli_error($conn);
        }
        mysqli_stmt_close($deleteStmt);
    }

    header("Location: showroom.php?msg=" . urlencode($message));
    exit;
}

// Handle uploading a new build directly from showroom.php when unlocked
if ($isAdmin && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["upload_build"])) {
    $title = trim($_POST["title"] ?? "");
    $specs = trim($_POST["specs"] ?? "");
    $price = (int) ($_POST["price"] ?? 0);
    $status = ($_POST["status"] ?? "") === "Sold" ? "Sold" : "Ready to Sell";

    if ($title === "" || $specs === "") {
        $message = "Please enter both a build title and specs.";
    } elseif (!empty($_FILES["photo"]["name"]) && $_FILES["photo"]["error"] === UPLOAD_ERR_OK) {
        $allowedExt = ["jpg", "jpeg", "png", "webp"];
        $ext = strtolower(pathinfo($_FILES["photo"]["name"], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExt, true)) {
            $message = "Please upload a JPG, PNG, or WEBP image.";
        } else {
            if (!is_dir("uploads")) {
                mkdir("uploads", 0755, true);
            }
            $fileName = uniqid("build_", true) . "." . $ext;
            $targetPath = "uploads/" . $fileName;

            if (move_uploaded_file($_FILES["photo"]["tmp_name"], $targetPath)) {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO builds (title, specs, price, status, image_path) VALUES (?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt, "ssiss", $title, $specs, $price, $status, $targetPath);

                if (mysqli_stmt_execute($stmt)) {
                    $message = "Build added to the showroom!";
                } else {
                    $message = "Database error: " . mysqli_error($conn);
                }
                mysqli_stmt_close($stmt);
            } else {
                $message = "Failed to move uploaded image.";
            }
        }
    } else {
        $message = "Please choose a valid image file.";
    }

    header("Location: showroom.php?msg=" . urlencode($message));
    exit;
}

if (isset($_GET["msg"]) && $message === "") {
    $message = trim((string) $_GET["msg"]);
}

$readyResult = mysqli_query($conn, "SELECT * FROM builds WHERE status = 'Ready to Sell' ORDER BY created_at DESC");
$soldResult = mysqli_query($conn, "SELECT * FROM builds WHERE status = 'Sold' ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Showroom | Leo's Computers</title>
    <link rel="stylesheet" href="style.css?v=17">
    <link rel="icon" type="image/png" href="site_img/favicon.png?v=1">
</head>
<body>
    <header class="site-header">
        <a href="index.html" class="brand-link">
            <img src="site_img/banner.jpg" alt="Leo's Computers banner" class="brand-logo">
            <span class="brand-name">Leo's Computers</span>
        </a>

        <nav class="site-nav" aria-label="Main navigation">
            <a href="index.html">Home</a>
            <a href="showroom.php">Showroom</a>
            <a href="about-me.html">About Me</a>
        </nav>
    </header>

    <div class="showroom-header">
        <h1>Showroom</h1>

        <div class="admin-toolbar">
            <?php if (!$isAdmin): ?>
                <a href="showroom.php?admin_login=1" class="back-link">Admin Login</a>
            <?php else: ?>
                <button type="button" id="toggle-upload-btn" class="secondary-btn">Upload Build</button>
                <form method="POST" class="inline-form">
                    <button type="submit" name="lock_admin" value="1">Lock Admin</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <p class="status-banner"><strong><?php echo htmlspecialchars($message); ?></strong></p>
    <?php endif; ?>

    <?php if (!$isAdmin && $showLoginForm): ?>
        <form method="POST" class="admin-panel">
            <div class="form-group">
                <label for="showroom_login_password">Admin Password</label>
                <input id="showroom_login_password" type="password" name="showroom_login_password" required autofocus>
            </div>
            <button type="submit">Unlock Controls</button>
            <a href="showroom.php" class="back-link">Cancel</a>
        </form>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
        <div id="upload-panel" class="admin-panel" hidden>
            <h2>Upload Showroom Build</h2>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="title">Build Title</label>
                    <input id="title" type="text" name="title" required>
                </div>

                <div class="form-group">
                    <label for="specs">Key Specs</label>
                    <input id="specs" type="text" name="specs" placeholder="e.g., Ryzen 5, 16GB RAM, RTX 4060, 1TB NVMe" required>
                </div>

                <div class="form-group">
                    <label for="price">Price ($)</label>
                    <input id="price" type="number" name="price" min="0" required>
                </div>

                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="Ready to Sell">Ready to Sell</option>
                        <option value="Sold">Sold</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="photo">Build Photo</label>
                    <input id="photo" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" required>
                </div>

                <button type="submit" name="upload_build" value="1">Save Build</button>
            </form>
        </div>
    <?php endif; ?>

    <h2>Ready-to-Sell Builds</h2>
    <div class="build-grid">
        <?php while ($row = mysqli_fetch_assoc($readyResult)): ?>
            <div class="build-card">
                <img src="<?php echo htmlspecialchars($row["image_path"]); ?>" alt="<?php echo htmlspecialchars($row["title"]); ?>">
                <h3><?php echo htmlspecialchars($row["title"]); ?></h3>
                <p><?php echo htmlspecialchars($row["specs"]); ?></p>
                <p><strong>$<?php echo htmlspecialchars((string) $row["price"]); ?></strong></p>

                <?php if ($isAdmin): ?>
                    <div class="card-actions">
                        <form method="POST" class="inline-form">
                            <input type="hidden" name="id" value="<?php echo (int) $row["id"]; ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <button type="submit">Mark as Sold</button>
                        </form>

                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this PC build listing?');">
                            <input type="hidden" name="id" value="<?php echo (int) $row["id"]; ?>">
                            <input type="hidden" name="action" value="delete_build">
                            <button type="submit">Delete</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    </div>

    <h2>Sold Builds</h2>
    <div class="build-grid">
        <?php while ($row = mysqli_fetch_assoc($soldResult)): ?>
            <div class="build-card">
                <img src="<?php echo htmlspecialchars($row["image_path"]); ?>" alt="<?php echo htmlspecialchars($row["title"]); ?>">
                <h3><?php echo htmlspecialchars($row["title"]); ?></h3>
                <p><?php echo htmlspecialchars($row["specs"]); ?></p>
                <p><strong>$<?php echo htmlspecialchars((string) $row["price"]); ?></strong></p>

                <?php if ($isAdmin): ?>
                    <div class="card-actions">
                        <form method="POST" class="inline-form">
                            <input type="hidden" name="id" value="<?php echo (int) $row["id"]; ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <button type="submit">Mark Ready to Sell</button>
                        </form>

                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this PC build listing?');">
                            <input type="hidden" name="id" value="<?php echo (int) $row["id"]; ?>">
                            <input type="hidden" name="action" value="delete_build">
                            <button type="submit">Delete</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    </div>

    <div id="image-lightbox" class="lightbox" role="dialog" aria-modal="true" aria-label="Expanded build image" hidden>
        <div class="lightbox-backdrop" data-close-lightbox></div>
        <figure class="lightbox-content">
            <button type="button" class="lightbox-close" data-close-lightbox aria-label="Close expanded image">&times;</button>
            <img id="lightbox-img" src="" alt="">
            <figcaption id="lightbox-caption"></figcaption>
        </figure>
    </div>

    <?php if ($isAdmin): ?>
        <script>
            const toggleUploadBtn = document.getElementById("toggle-upload-btn");
            const uploadPanel = document.getElementById("upload-panel");
            if (toggleUploadBtn && uploadPanel) {
                toggleUploadBtn.addEventListener("click", () => {
                    uploadPanel.hidden = !uploadPanel.hidden;
                });
            }
        </script>
    <?php endif; ?>

    <script>
        const lightbox = document.getElementById("image-lightbox");
        const lightboxImg = document.getElementById("lightbox-img");
        const lightboxCaption = document.getElementById("lightbox-caption");

        function openLightbox(imgEl) {
            if (!lightbox || !lightboxImg) return;
            const card = imgEl.closest(".build-card");
            const titleText = card ? card.querySelector("h3, h2")?.textContent?.trim() : "";

            lightboxImg.src = imgEl.currentSrc || imgEl.src;
            lightboxImg.alt = imgEl.alt || titleText || "Expanded PC build photo";
            if (lightboxCaption) {
                lightboxCaption.textContent = titleText || imgEl.alt || "";
            }
            lightbox.hidden = false;
        }

        function closeLightbox() {
            if (!lightbox || !lightboxImg) return;
            lightbox.hidden = true;
            lightboxImg.src = "";
        }

        document.addEventListener("click", (event) => {
            const clickedCardImg = event.target.closest(".build-card img");
            if (clickedCardImg) {
                openLightbox(clickedCardImg);
                return;
            }

            if (event.target.closest("[data-close-lightbox]")) {
                closeLightbox();
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && lightbox && !lightbox.hidden) {
                closeLightbox();
            }
        });
    </script>
</body>
</html>