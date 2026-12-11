<?php declare(strict_types=1); ?>
<h1>Log in</h1>
<?php if (!empty($error)): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="/login">
<?= csrf_field() ?>
<label>Username <input name="username" value="<?= e($username ?? '') ?>" required autofocus></label>
<label>Password <input type="password" name="password" required></label>
<button type="submit">Log in</button>
</form>
