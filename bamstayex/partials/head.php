<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="BAMStay: safe, comfortable ladies' dormitory and bedspace rooms. View rooms, ask a question, or request registration.">
    <meta property="og:title" content="BAMStay — More Than a Room, It's Your Home">
    <meta property="og:description" content="Safe, welcoming ladies' dormitory and bedspace accommodation. Browse rooms, ask a question, or request registration.">
    <meta property="og:type" content="website">
    <title>BAMStay — Ladies' Dormitory &amp; Bedspace Accommodation</title>
    <script>
        try {
            const savedTheme = localStorage.getItem("bamstay-theme");
            document.documentElement.dataset.theme = savedTheme === "dark" || savedTheme === "light"
                ? savedTheme
                : "light";
        } catch {
            document.documentElement.dataset.theme = "light";
        }
    </script>
    <link rel="icon" href="favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/current-site.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/current-site.css') ?>">
    <link rel="stylesheet" href="assets/css/site.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/site.css') ?>">
    <link rel="stylesheet" href="assets/css/drift-wall.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/drift-wall.css') ?>">
    <link rel="stylesheet" href="assets/css/jelly-nav.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/jelly-nav.css') ?>">
</head>
<body>
