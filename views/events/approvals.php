<?php ob_start(); ?>
<div>
    <div style="margin-bottom:22px;">
        <h1 style="font-size:1.9rem;font-weight:800;color:var(--ink);">Event Approvals</h1>
        <p style="color:var(--muted);font-size:0.84rem;margin-top:3px;">New events from organizers stay hidden until you approve them. Rejected events can be corrected and sent again by the organizer.</p>
    </div>

    <h2 style="font-size:1rem;font-weight:800;margin-bottom:10px;">Waiting for approval <span class="badge badge-unpaid"><?= count($pending) ?></span></h2>
    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;box-shadow:var(--shadow-card);margin-bottom:28px;">
        <div style="overflow-x:auto;">
            <table class="data-table stack">
                <thead><tr><th>Event</th><th>Organization</th><th>Date</th><th>Capacity</th><th>Price</th><th style="text-align:right;">Decision</th></tr></thead>
                <tbody>
                <?php foreach ($pending as $e): ?>
                <tr>
                    <td data-label="Event" style="font-weight:700;">
                        <a href="?controller=event&action=detail&id=<?= (int) $e['id'] ?>" style="color:var(--blue-mid);text-decoration:none;"><?= htmlspecialchars($e['name']) ?></a>
                    </td>
                    <td data-label="Organization"><?= htmlspecialchars($e['organizer_name'] ?? '-') ?></td>
                    <td data-label="Date" style="font-size:0.82rem;color:var(--muted);"><?= date('d M Y, H:i', strtotime($e['event_date'])) ?></td>
                    <td data-label="Capacity"><?= (int) $e['capacity'] ?></td>
                    <td data-label="Price">Rp <?= number_format((float) $e['price'], 0, ',', '.') ?></td>
                    <td data-label="Decision" style="text-align:right;">
                        <form method="POST" action="?controller=event&action=approve&id=<?= (int) $e['id'] ?>" style="display:inline;">
                            <button type="submit" class="btn-primary" style="font-size:0.78rem;padding:6px 14px;">Approve</button>
                        </form>
                        <form method="POST" action="?controller=event&action=reject&id=<?= (int) $e['id'] ?>" style="display:inline-flex;gap:6px;margin-top:6px;flex-wrap:wrap;justify-content:flex-end;">
                            <input type="text" name="note" required maxlength="255" placeholder="Reason for rejecting" class="form-input" style="width:190px;padding:6px 10px;font-size:0.78rem;">
                            <button type="submit" class="btn-ghost" style="font-size:0.78rem;padding:6px 14px;color:#DC2626;border-color:#FECACA;">Reject</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($pending)): ?>
                <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:32px;">No events are waiting for approval.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <h2 style="font-size:1rem;font-weight:800;margin-bottom:10px;">Rejected events <span class="badge badge-failed"><?= count($rejected) ?></span></h2>
    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;box-shadow:var(--shadow-card);">
        <div style="overflow-x:auto;">
            <table class="data-table stack">
                <thead><tr><th>Event</th><th>Organization</th><th>Reason</th><th style="text-align:right;">Action</th></tr></thead>
                <tbody>
                <?php foreach ($rejected as $e): ?>
                <tr>
                    <td data-label="Event" style="font-weight:700;"><?= htmlspecialchars($e['name']) ?></td>
                    <td data-label="Organization"><?= htmlspecialchars($e['organizer_name'] ?? '-') ?></td>
                    <td data-label="Reason" style="font-size:0.82rem;color:var(--ink-soft);"><?= htmlspecialchars($e['approval_note'] ?? '-') ?></td>
                    <td data-label="Action" style="text-align:right;">
                        <form method="POST" action="?controller=event&action=approve&id=<?= (int) $e['id'] ?>" style="display:inline;">
                            <button type="submit" class="btn-ghost" style="font-size:0.78rem;padding:6px 14px;">Approve anyway</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($rejected)): ?>
                <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:32px;">No rejected events.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); require_once __DIR__ . '/../layouts/main.php'; ?>
