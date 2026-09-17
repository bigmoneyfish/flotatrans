<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name   = trim($_POST['name'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $role   = trim($_POST['role'] ?? '');
    $pass   = trim($_POST['password'] ?? '');
    $active = intval($_POST['active'] ?? 1);

    $allowed_roles = ['admin', 'user', 'secretara', 'mecanic', 'sofer'];

    if (!$name)                              $errors[] = "Numele este obligatoriu.";
    if (!$email)                             $errors[] = "Emailul este obligatoriu.";
    if (!$pass)                              $errors[] = "Parola este obligatorie.";
    if (!in_array($role, $allowed_roles))    $errors[] = "Selectează un rol valid.";

    if (empty($errors)) {

        // Verificăm email duplicat
        $chk = $conn->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
        $chk->bind_param("s", $email);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $errors[] = "Există deja un utilizator cu acest email.";
        }
    }

    if (empty($errors)) {

        $hash = password_hash($pass, PASSWORD_BCRYPT);

        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role, active) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssi", $name, $email, $hash, $role, $active);
        $stmt->execute();

        addLog($conn, "User creat", "Nume: $name, Rol: $role");

        header("Location: /flotatrans/modules/Admin/users?added=1");
        exit();
    }
}

$role_options = [
    'admin'     => 'Administrator',
    'user'      => 'Utilizator',
    'secretara' => 'Secretară',
    'mecanic'   => 'Mecanic',
    'sofer'     => 'Șofer',
];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă utilizator</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-lg bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă utilizator</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="font-semibold">Nume complet</label>
        <input type="text" name="name"
               value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Email</label>
        <input type="email" name="email"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Parolă</label>
        <input type="password" name="password" class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Rol</label>
        <select name="role" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează --</option>
            <?php foreach ($role_options as $val => $label): ?>
                <option value="<?= $val ?>" <?= (($_POST['role'] ?? '') === $val) ? 'selected' : '' ?>>
                    <?= $label ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label class="font-semibold">Status</label>
        <select name="active" class="w-full p-2 border rounded mb-6">
            <option value="1">Activ</option>
            <option value="0">Inactiv</option>
        </select>

        <div class="flex gap-3">
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Creează utilizator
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
