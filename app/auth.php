<?php
if (!isset($_SESSION)) session_start();

/* ==========================
   AUTH CHECKS
   ========================== */

function isLogged()
{
    return isset($_SESSION['user']);
}

function requireLogin()
{
    if (!isLogged()) {
        header("Location: /flotatrans/login");
        exit();
    }
}

/* ==========================
   USER + ROLES
   ========================== */

function currentUser()
{
    return $_SESSION['user'] ?? null;
}

function isAdmin()
{
    return isset($_SESSION['user'])
        && isset($_SESSION['user']['role'])
        && strtolower(trim($_SESSION['user']['role'])) === "admin";
}

function requireRole($role)
{
    if (!isLogged() || !isset($_SESSION['user']['role'])) {
        header("Location: /flotatrans/public/no_access.php");
        exit();
    }

    if (strtolower(trim($_SESSION['user']['role'])) !== strtolower(trim($role))) {
        header("Location: /flotatrans/public/no_access.php");
        exit();
    }
}

function requireAdmin()
{
    if (!isAdmin()) {
        header("Location: /flotatrans/public/no_access.php");
        exit();
    }
}
