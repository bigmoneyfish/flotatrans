<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$users = $conn->query("SELECT * FROM users ORDER BY id DESC");

$success = $_GET['success'] ?? null;
$error   = $_GET['error'] ?? null;

$role_labels = [
    'admin'     => 'Administrator',
    'user'      => 'Utilizator',
    'secretara' => 'Secretară',
    'mecanic'   => 'Mecanic',
    'sofer'     => 'Șofer',
];

$role_colors = [
    'admin'     => 'bg-purple-100 text-purple-800',
    'user'      => 'bg-blue-100 text-blue-800',
    'secretara' => 'bg-pink-100 text-pink-800',
    'mecanic'   => 'bg-orange-100 text-orange-800',
    'sofer'     => 'bg-green-100 text-green-800',
];
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Setări Administrare</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-5xl">

    <h1 class="text-3xl font-bold mb-6">Setări Administrator</h1>

    <?php if ($success): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-6">
            ✔ <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-6">
            ⚠ <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- CARD UTILIZATORI -->
    <div class="bg-white p-6 rounded-lg shadow mb-10">

        <div class="flex justify-between mb-4">
            <h2 class="text-xl font-semibold">Utilizatori</h2>
            <a href="user_add"
               class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
               + Adaugă utilizator
            </a>
        </div>

        <table class="w-full text-left text-sm">
            <thead class="bg-gray-200 text-gray-700 text-xs uppercase">
                <tr>
                    <th class="p-3">Nume</th>
                    <th class="p-3">Email</th>
                    <th class="p-3">Rol</th>
                    <th class="p-3">Status</th>
                    <th class="p-3 text-center w-52">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($u = $users->fetch_assoc()): 
                $r = $u['role'];
                $label = $role_labels[$r] ?? ucfirst($r);
                $badge = $role_colors[$r] ?? 'bg-gray-100 text-gray-800';
            ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3 font-medium"><?= htmlspecialchars($u['name']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($u['email']) ?></td>

                    <td class="p-3">
                        <span class="px-2 py-1 rounded-full text-xs font-semibold <?= $badge ?>">
                            <?= $label ?>
                        </span>
                    </td>

                    <td class="p-3">
                        <?php if ($u['active']): ?>
                            <span class="px-3 py-1 bg-green-200 text-green-900 rounded-full text-xs">Activ</span>
                        <?php else: ?>
                            <span class="px-3 py-1 bg-red-200 text-red-900 rounded-full text-xs">Inactiv</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3 text-center whitespace-nowrap">

                        <a href="user_edit?id=<?= $u['id'] ?>"
                           class="text-blue-600 hover:underline mr-2">Editează</a>

                        <?php if ($u['active']): ?>
                            <a href="user_toggle?id=<?= $u['id'] ?>&active=0"
                               onclick="return confirm('Dezactivezi acest cont?');"
                               class="text-yellow-700 hover:underline mr-2">Dezactivează</a>
                        <?php else: ?>
                            <a href="user_toggle?id=<?= $u['id'] ?>&active=1"
                               class="text-green-700 hover:underline mr-2">Activează</a>
                        <?php endif; ?>

                        <?php if ($u['id'] != $_SESSION['user']['id']): ?>
                            <a href="user_delete?id=<?= $u['id'] ?>"
                               onclick="return confirm('Ești sigur că vrei să ștergi acest utilizator?');"
                               class="text-red-600 hover:underline">Șterge</a>
                        <?php endif; ?>

                    </td>

                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>

    </div>

</div>

</body>
</html>
