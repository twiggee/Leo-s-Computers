<?php
require "db.php";

$statusHeading = "";
$statusDetail = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = $_POST["name"] ?? "";
    $email = $_POST["email"] ?? "";
    $postal_zip = $_POST["postal_zip"] ?? "";
    $requirements = $_POST["requirements"] ?? "";

    if ($name === "" || $email === "" || $postal_zip === "" || $requirements === "") {
            $statusHeading = "Error: Please fill out all fields before submitting.";
            $statusDetail = "No build request was saved.";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO build_requests (name, email, postal_zip, requirements) VALUES (?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param($stmt, "ssss", $name, $email, $postal_zip, $requirements);

            if (mysqli_stmt_execute($stmt)) {
                $statusHeading = "Thanks! Your build request was saved.";
                $statusDetail = "I'll review your requirements and reach out soon.";
            } else {
                $statusHeading = "Error saving request";
                $statusDetail = mysqli_error($conn);
            }

            mysqli_stmt_close($stmt);
        }

        mysqli_close($conn);
    } else {
        header("Location: index.html");
        exit;
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Submitted | Leo's Computers</title>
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

    <h2><?php echo htmlspecialchars($statusHeading); ?></h2>
    <p><?php echo htmlspecialchars($statusDetail); ?></p>
    <p><a href="index.html" class="back-link">Back to Home</a></p>
</body>
</html>