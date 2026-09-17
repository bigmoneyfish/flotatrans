<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    die("Utilizatorul nu există.");
}

$allowed_roles = ['admin', 'user', 'secretara', 'mecanic', 'sofer'];
$role_labels   = [
    'admin'     => 'Administrator',
    'user'      => 'Utilizator',
    'secretara' => 'Secretară',
    'mecanic'   => 'Mecanic',
    'sofer'     => 'Șofer',
];

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name        = trim($_POST['name'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $role        = trim($_POST['role'] ?? '');
    $active      = intval($_POST['active'] ?? 0);   // cast explicit la int
    $newPassword = trim($_POST['new_password'] ?? '');

    if (!$name)                              $errors[] = "Numele este obligatoriu.";
    if (!$email)                             $errors[] = "Emailul este obligatoriu.";
    if (!$role)                              $errors[] = "Selectează un rol.";
    if ($role && !in_array($role, $allowed_roles)) $errors[] = "Rol invalid.";

    if (empty($errors)) {

        if ($newPassword !== "") {
            $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("
                UPDATE users
                SET name=?, email=?, role=?, active=?, password=?
                WHERE id=?
            ");
            $stmt->bind_param("sssisi", $name, $email, $role, $active, $hashed, $id);
            // ✅ FIX: addLog cu $conn (era apelat fără $conn → eroare fatală → UPDATE nu se executa)
            addLog($conn, "user_edit", "Admin a modificat utilizatorul #$id ($email), rol: $role. Parola resetata.");
        } else {
            $stmt = $conn->prepare("
                UPDATE users
                SET name=?, email=?, role=?, active=?
                WHERE id=?
            ");
            $stmt->bind_param("sssii", $name, $email, $role, $active, $id);
            // ✅ FIX: addLog cu $conn
            addLog($conn, "user_edit", "Admin a modificat utilizatorul #$id ($email), rol: $role.");
        }

        $stmt->execute();

        header("Location: settings.php?success=Utilizator modificat cu succes");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Editează utilizator</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-2xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Editează utilizator</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e): ?>
                • <?= htmlspecialchars($e) ?><br>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="font-semibold">Nume</label>
        <input type="text" name="name"
               value="<?= htmlspecialchars($user['name']) ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Email</label>
        <input type="email" name="email"
               value="<?= htmlspecialchars($user['email']) ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Rol</label>
        <select name="role" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează --</option>
            <?php foreach ($role_labels as $val => $label): ?>
                <option value="<?= $val ?>" <?= $user['role'] === $val ? 'selected' : '' ?>>
                    <?= $label ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label class="font-semibold">Status</label>
        <select name="active" class="w-full p-2 border rounded mb-4">
            <option value="1" <?= $user['active'] ? 'selected' : '' ?>>Activ</option>
            <option value="0" <?= !$user['active'] ? 'selected' : '' ?>>Inactiv</option>
        </select>

        <label class="font-semibold">Parolă nouă (opțional)</label>
        <input type="password" name="new_password"
               placeholder="Lasă gol pentru a păstra parola actuală"
               class="w-full p-2 border rounded mb-6">

        <div class="flex gap-3">
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Salvează modificările
            </button>
            <a href="settings.php" class="bg-gray-400 text-white px-4 py-2 rounded hover:bg-gray-500">
                Anulează
            </a>
        </div>

    </form>

</div>

</body>
</html>
