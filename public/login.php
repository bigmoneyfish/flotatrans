<?php
require "../app/config.php";
require "../app/db.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$errors = [];

function log_login($conn, $user_id, $actiune, $detalii = null)
{
    $ip  = $_SERVER['REMOTE_ADDR'] ?? null;
    $url = $_SERVER['REQUEST_URI'] ?? null;

    $stmt = $conn->prepare("
        INSERT INTO logs (user_id, actiune, detalii, ip, url)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "issss",
        $user_id,
        $actiune,
        $detalii,
        $ip,
        $url
    );

    $stmt->execute();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE email=? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();

    if (!$user) {
        log_login($conn, 0, 'login_failed', 'Email: ' . $email);
        $errors[] = "Email sau parolă incorectă.";
    } else {
        if (!$user['active']) {
            log_login($conn, $user['id'], 'login_failed', 'Cont dezactivat');
            $errors[] = "Contul tău este dezactivat. Contactează administratorul.";
        } elseif (!password_verify($password, $user['password'])) {
            log_login($conn, $user['id'], 'login_failed', 'Parola incorecta');
            $errors[] = "Email sau parolă incorectă.";
        } else {
            log_login($conn, $user['id'], 'login_success', 'Login reusit');
            $_SESSION['user'] = [
                'id'    => $user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role'],
                'active'=> $user['active']
            ];
            header("Location: /flotatrans/dashboard");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Flotă Transport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root { --gold: #C9A84C; --gold-dim: #7A6428; }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .login-bg {
            min-height: 100vh;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-image:
                linear-gradient(rgba(10,8,4,0.45), rgba(10,8,4,0.55)),
                url('https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?q=80&w=2670&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D');
            background-size: cover;
            background-position: center;
        }

        .glass-card {
            width: 100%;
            max-width: 400px;
            background: rgba(255,255,255,0.12);
            border: 1px solid rgba(255,255,255,0.22);
            border-radius: 20px;
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            box-shadow: 0 8px 40px rgba(0,0,0,0.25);
            color: #fff;
            padding: 36px 32px;
        }

        .login-logo { text-align: center; margin-bottom: 26px; }
        .login-logo-icon { font-size: 2.3rem; margin-bottom: 6px; }
        .login-logo-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--gold);
            letter-spacing: 0.04em;
        }
        .login-logo-sub { font-size: 0.8rem; color: rgba(255,255,255,0.65); margin-top: 2px; }

        .glass-card h2 {
            font-size: 1.05rem;
            font-weight: 600;
            margin: 0 0 20px;
            text-align: center;
            color: #fff;
        }

        .field-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 600;
            color: rgba(255,255,255,0.75);
            margin-bottom: 6px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .login-input {
            width: 100%;
            padding: 11px 14px;
            background: rgba(255,255,255,0.08);
            color: #fff;
            border: 1.5px solid rgba(255,255,255,0.25);
            border-radius: 9px;
            font-size: 0.95rem;
            margin-bottom: 16px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .login-input:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(201,168,76,0.2);
        }
        .login-input::placeholder { color: rgba(255,255,255,0.45); }

        .login-btn {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, var(--gold-dim), var(--gold));
            color: #0A0A0A;
            font-weight: 700;
            font-size: 0.95rem;
            border: none;
            border-radius: 9px;
            cursor: pointer;
            letter-spacing: 0.04em;
            transition: filter 0.2s;
            margin-top: 4px;
        }
        .login-btn:hover { filter: brightness(1.1); }

        .error-box {
            background: rgba(220,60,60,0.18);
            border: 1px solid rgba(220,90,90,0.4);
            color: #FFD9D9;
            border-radius: 9px;
            padding: 12px 14px;
            font-size: 0.87rem;
            margin-bottom: 18px;
            line-height: 1.6;
        }
    </style>
</head>
<body>

<div class="login-bg">
    <div class="glass-card">
        <div class="login-logo">
            <div class="login-logo-icon">⚙</div>
            <div class="login-logo-title">Flotă Transport</div>
            <div class="login-logo-sub">Sistem de gestiune flotă</div>
        </div>

        <h2>Autentificare</h2>

        <?php if (!empty($errors)): ?>
            <div class="error-box">
                <?php foreach ($errors as $e): ?>• <?= htmlspecialchars($e) ?><br><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label class="field-label" for="email">Email</label>
            <input id="email" type="email" name="email" class="login-input"
                   placeholder="adresa@email.com" required
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">

            <label class="field-label" for="password">Parolă</label>
            <input id="password" type="password" name="password" class="login-input"
                   placeholder="••••••••" required>

            <button type="submit" class="login-btn">Intră în cont</button>
        </form>
    </div>
</div>

</body>
</html>
