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

if (!$user) die("Utilizatorul nu există.");

$role_labels = [
    'admin'     => 'Administrator',
    'user'      => 'Utilizator',
    'secretara' => 'Secretară',
    'mecanic'   => 'Mecanic',
    'sofer'     => 'Șofer',
];

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name   = trim($_POST['name'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $role   = trim($_POST['role'] ?? '');
    // ✅ FIX: active vine din <select> cu valori 1/0, nu checkbox
    $active = intval($_POST['active'] ?? 0);

    if (!$name)                                    $errors[] = "Numele este obligatoriu.";
    if (!$email)                                   $errors[] = "Emailul este obligatoriu.";
    if (!$role || !array_key_exists($role, $role_labels)) $errors[] = "Selectează un rol valid.";

    if (empty($errors)) {

        $stmt = $conn->prepare("UPDATE users SET name=?, email=?, role=?, active=? WHERE id=?");
        $stmt->bind_param("sssii", $name, $email, $role, $active, $id);
        $stmt->execute();

        addLog($conn, "User modificat", "ID: $id, Nume: $name, Rol: $role, Activ: $active");

        // Resetare parolă opțional
        if (!empty($_POST['password'])) {
            $hash = password_hash($_POST['password'], PASSWORD_BCRYPT);
            $stmtP = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $stmtP->bind_param("si", $hash, $id);
            $stmtP->execute();
            addLog($conn, "Parolă resetată", "ID: $id");
        }

        header("Location: /flotatrans/modules/Admin/users?updated=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editează utilizator</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-lg bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Editează utilizator</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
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
            <?php foreach ($role_labels as $val => $label): ?>
                <option value="<?= $val ?>" <?= $user['role'] === $val ? 'selected' : '' ?>>
                    <?= $label ?>
                </option>
            <?php endforeach; ?>
        </select>

        <!-- ✅ FIX: select în loc de checkbox → trimite mereu valoarea corectă -->
        <label class="font-semibold">Status cont</label>
        <select name="active" class="w-full p-2 border rounded mb-4">
            <option value="1" <?= $user['active'] ? 'selected' : '' ?>>Activ</option>
            <option value="0" <?= !$user['active'] ? 'selected' : '' ?>>Inactiv</option>
        </select>

        <hr class="my-4">

        <label class="font-semibold">Resetare parolă (opțional)</label>
        <input type="password" name="password"
               placeholder="Lasă gol pentru a nu schimba parola"
               class="w-full p-2 border rounded mb-4">

        <div class="flex gap-3">
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Salvează modificările
            </button>
            <a href="/flotatrans/modules/Admin/users"
               class="bg-gray-400 text-white px-4 py-2 rounded hover:bg-gray-500">
                Anulează
            </a>
        </div>

    </form>

</div>
</body>
</html>
