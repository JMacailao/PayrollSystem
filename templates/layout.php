<?php declare(strict_types=1); /** @var string $content */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Payroll') . ' - ' . $company) ?></title>
<style>
body{font-family:system-ui,sans-serif;margin:0;color:#222}
header{background:#145a7a;color:#fff;padding:.6rem 1rem;display:flex;justify-content:space-between}
header a{color:#fff;margin-left:1rem}
main{max-width:60rem;margin:1rem auto;padding:0 1rem}
.error{color:#b00020}
label{display:block;margin:.5rem 0}
</style>
</head>
<body>
<header>
<strong><?= e($company) ?> Payroll</strong>
<?php if (!empty($user)): ?>
<nav>Signed in as <?= e($user['username']) ?> <a href="/logout">Log out</a></nav>
<?php endif; ?>
</header>
<main>
<?= $content ?>
</main>
</body>
</html>
