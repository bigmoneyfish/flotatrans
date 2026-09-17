<?php
require "../app/config.php";
require "../app/auth.php";

requireRole('admin'); // doar admin intră aici
?>

<h1>Zona Administrator</h1>
<a href="dashboard.php">Înapoi</a>
