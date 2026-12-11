<?php ob_start(); ?>
<div style="max-width:560px;margin:0 auto;">
    <div style="margin-bottom:20px;">
        <a href="?controller=user&action=index" style="color:var(--blue-mid);text-decoration:none;font-weight:600;font-size:0.8rem;">← Users</a>
        <h1 style="font-size:1.7rem;font-weight:800;color:var(--ink);margin-top:6px;">New Organizer Account</h1>
        <p style="color:var(--muted);font-size:0.84rem;">Each organization can have up to <?= User::MAX_ORGANIZER_ACCOUNTS ?> organizer accounts. The account can only manage events of its own organization.</p>
    </div>

    <?php if (!empty($error)): ?>
    <div class="alert-error" style="margin-bottom:16px;">⚠ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);padding:24px 28px;box-shadow:var(--shadow-card);">
        <form method="POST" action="?controller=user&action=createOrganizer" style="display:flex;flex-direction:column;gap:16px;">
            <div>
                <label class="form-label">Organization</label>
                <select name="organizer_id" required class="form-input">
                    <option value="">— Select an organization —</option>
                    <?php foreach ($organizers as $o): $n = $counts[(int) $o['id']] ?? 0; $full = $n >= User::MAX_ORGANIZER_ACCOUNTS; ?>
                    <option value="<?= (int) $o['id'] ?>" <?= $full ? 'disabled' : '' ?> <?= ((int) ($_POST['organizer_id'] ?? 0) === (int) $o['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($o['name']) ?> (<?= $n ?>/<?= User::MAX_ORGANIZER_ACCOUNTS ?><?= $full ? ', full' : '' ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label">Full name</label>
                <input type="text" name="name" required maxlength="100" class="form-input" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label">Email</label>
                <input type="email" name="email" required maxlength="100" class="form-input" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label">Phone number</label>
                <input type="text" name="phone" maxlength="20" class="form-input" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label">Password (at least 8 characters)</label>
                <input type="password" name="password" required minlength="8" class="form-input" autocomplete="new-password">
            </div>
            <button type="submit" class="btn-primary" style="justify-content:center;padding:0.7rem;">Create account</button>
        </form>
    </div>
</div>
<?php $content = ob_get_clean(); require_once __DIR__ . '/../layouts/main.php'; ?>
