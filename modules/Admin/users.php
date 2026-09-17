<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$users = $conn->query("SELECT * FROM users ORDER BY role ASC, name ASC");

$success = $_GET['updated'] ?? null;
$added   = $_GET['added'] ?? null;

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
<html>
<head>
    <title>Utilizatori</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between mb-6 items-center">
        <h1 class="text-3xl font-bold">Utilizatori Sistem</h1>
        <a href="/flotatrans/modules/Admin/add_user"
           class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 shadow">
           + Adaugă utilizator
        </a>
    </div>

    <?php if ($success): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">✔ Utilizator actualizat cu succes.</div>
    <?php endif; ?>
    <?php if ($added): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">✔ Utilizator adăugat cu succes.</div>
    <?php endif; ?>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-xs uppercase text-gray-700">
                <tr>
                    <th class="p-3 text-left">Nume</th>
                    <th class="p-3 text-left">Email</th>
                    <th class="p-3 text-left">Rol</th>
                    <th class="p-3 text-left">Status</th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
                <?php while ($u = $users->fetch_assoc()):
                    $r     = $u['role'] ?? '';
                    $label = $role_labels[$r] ?? (ucfirst($r) ?: '— fără rol —');
                    $badge = $role_colors[$r] ?? 'bg-gray-100 text-gray-700';
                ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3 font-semibold"><?= htmlspecialchars($u['name']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($u['email']) ?></td>

                    <td class="p-3">
                        <span class="px-2 py-1 rounded-full text-xs font-semibold <?= $badge ?>">
                            <?= htmlspecialchars($label) ?>
                        </span>
                    </td>

                    <td class="p-3">
                        <?php if ($u['active']): ?>
                            <span class="px-2 py-1 bg-green-200 text-green-800 rounded-full text-xs">Activ</span>
                        <?php else: ?>
                            <span class="px-2 py-1 bg-red-200 text-red-800 rounded-full text-xs">Inactiv</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3 text-center whitespace-nowrap">
                        <a href="/flotatrans/modules/Admin/edit_user?id=<?= $u['id'] ?>"
                           class="text-blue-600 hover:underline mr-3">Editează</a>

                        <?php if ($u['id'] != $_SESSION['user']['id']): ?>
                        <a href="/flotatrans/modules/Admin/delete_user?id=<?= $u['id'] ?>"
                           onclick="return confirm('Sigur ștergi acest utilizator?');"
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
