<?php
require "../../app/config.php";
require "../../app/auth.php";
requireRole("admin");
require "../../app/db.php";
require_once "../../app/logs.php";

$errors = [];
$generatedPassword = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $name     = trim($_POST["name"]);
    $email    = trim($_POST["email"]);
    $role     = trim($_POST["role"]);
    $active   = intval($_POST["active"] ?? 1);
    $password = trim($_POST["password"]);

    if (!$name)  $errors[] = "Numele este obligatoriu.";
    if (!$email) $errors[] = "Emailul este obligatoriu.";
    if (!$role)  $errors[] = "Rolul este obligatoriu.";

    $allowed_roles = ['admin', 'user', 'secretara', 'mecanic', 'sofer'];
    if ($role && !in_array($role, $allowed_roles)) $errors[] = "Rol invalid.";

    if ($password === "") {
        $password = substr(
            str_shuffle("ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789"),
            0,
            10
        );
        $generatedPassword = $password;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if (empty($errors)) {
        $chk = $conn->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
        $chk->bind_param("s", $email);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $errors[] = "Există deja un utilizator cu acest email.";
        }
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role, active) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssi", $name, $email, $hash, $role, $active);
        $stmt->execute();

        addLog($conn, "user_add", "Adminul a creat utilizatorul '$name' ($email), rol: $role.");

        header("Location: /flotatrans/modules/Admin/settings?success=Utilizator creat");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Adaugă utilizator</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-2xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă utilizator</h1>

    <?php if (!empty($errors)): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e): ?>
                • <?= htmlspecialchars($e) ?><br>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($generatedPassword): ?>
        <div class="bg-green-100 text-green-700 p-3 rounded mb-4">
            Parolă generată automat: <b><?= htmlspecialchars($generatedPassword) ?></b>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="block mb-2 font-semibold">Nume</label>
        <input type="text" name="name"
               value="<?= isset($_POST['name']) ? htmlspecialchars($_POST['name']) : '' ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="block mb-2 font-semibold">Email</label>
        <input type="email" name="email"
               value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="block mb-2 font-semibold">Rol utilizator</label>
        <select name="role" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează --</option>
            <option value="admin"     <?= (isset($_POST['role']) && $_POST['role']==='admin')     ? 'selected' : '' ?>>Administrator</option>
            <option value="user"      <?= (isset($_POST['role']) && $_POST['role']==='user')      ? 'selected' : '' ?>>Utilizator</option>
            <option value="secretara" <?= (isset($_POST['role']) && $_POST['role']==='secretara') ? 'selected' : '' ?>>Secretară</option>
            <option value="mecanic"   <?= (isset($_POST['role']) && $_POST['role']==='mecanic')   ? 'selected' : '' ?>>Mecanic</option>
            <option value="sofer"     <?= (isset($_POST['role']) && $_POST['role']==='sofer')     ? 'selected' : '' ?>>Șofer</option>
        </select>

        <label class="block mb-2 font-semibold">Status</label>
        <select name="active" class="w-full p-2 border rounded mb-4">
            <option value="1" <?= (!isset($_POST['active']) || $_POST['active'] == 1) ? 'selected' : '' ?>>Activ</option>
            <option value="0" <?= (isset($_POST['active']) && $_POST['active'] == 0) ? 'selected' : '' ?>>Inactiv</option>
        </select>

        <label class="block mb-2 font-semibold">
            Parolă (lasă gol pentru generare automată)
        </label>
        <input type="password" name="password" class="w-full p-2 border rounded mb-6">

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Creează utilizator
        </button>

    </form>

</div>

</body>
</html>
