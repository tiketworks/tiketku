<?php ob_start();
$approvalBadge = ['approved' => ['APPROVED', 'badge-paid'], 'pending' => ['PENDING APPROVAL', 'badge-unpaid'], 'rejected' => ['REJECTED', 'badge-failed']];
$rp = function ($n) { return 'Rp ' . number_format((float) $n, 0, ',', '.'); };
?>
<div>
    <div style="margin-bottom:22px;">
        <h1 style="font-size:1.9rem;font-weight:800;color:var(--ink);"><?= $isAdmin ? 'Recap of All Events' : 'My Events' ?></h1>
        <p style="color:var(--muted);font-size:0.84rem;margin-top:3px;">
            <?= $isAdmin ? 'Status, participants, income and remaining quota of every event, per organization.'
                         : 'Sales, income and approval status of your organization\'s events. Open an event for its participant list.' ?>
        </p>
    </div>

    <?php if ($isAdmin && $orgSummary): ?>
    <h2 style="font-size:1rem;font-weight:800;margin-bottom:10px;">Per organization</h2>
    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;box-shadow:var(--shadow-card);margin-bottom:26px;">
        <div style="overflow-x:auto;">
            <table class="data-table stack">
                <thead><tr><th>Organization</th><th>Events</th><th>Participants</th><th>Tickets sold</th><th>Total income</th><th>Remaining quota</th></tr></thead>
                <tbody>
                <?php foreach ($orgSummary as $o): ?>
                <tr>
                    <td data-label="Organization" style="font-weight:700;"><?= htmlspecialchars($o['organizer_name'] ?? '-') ?></td>
                    <td data-label="Events"><?= (int) $o['events'] ?></td>
                    <td data-label="Participants"><?= (int) $o['participants'] ?></td>
                    <td data-label="Tickets sold"><?= (int) $o['sold'] ?></td>
                    <td data-label="Total income" style="font-weight:800;"><?= $rp($o['revenue']) ?></td>
                    <td data-label="Remaining quota"><?= (int) $o['remaining'] ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <h2 style="font-size:1rem;font-weight:800;margin-bottom:10px;">All events</h2>
    <?php endif; ?>

    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;box-shadow:var(--shadow-card);">
        <div style="overflow-x:auto;">
            <table class="data-table stack">
                <thead><tr>
                    <th>Event</th>
                    <?php if ($isAdmin): ?><th>Organization</th><?php endif; ?>
                    <th>Status</th><th>Participants</th><th>Tickets sold</th><th>Confirmed payments</th><th>Remaining quota</th><th>Total income</th>
                    <?php if (!$isAdmin): ?><th style="text-align:right;">Action</th><?php endif; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($stats as $r): $b = $approvalBadge[$r['approval_status']] ?? ['-', 'badge-unpaid']; ?>
                <tr>
                    <td data-label="Event" style="font-weight:700;">
                        <a href="?controller=report&action=event&id=<?= (int) $r['id'] ?>" style="color:var(--blue-mid);text-decoration:none;"><?= htmlspecialchars($r['name']) ?></a>
                        <div style="font-size:0.74rem;color:var(--muted);font-weight:500;"><?= date('d M Y', strtotime($r['event_date'])) ?></div>
                    </td>
                    <?php if ($isAdmin): ?><td data-label="Organization"><?= htmlspecialchars($r['organizer_name'] ?? '-') ?></td><?php endif; ?>
                    <td data-label="Status">
                        <span class="badge <?= $b[1] ?>"><?= $b[0] ?></span>
                        <?php if ($r['approval_status'] === 'rejected' && !empty($r['approval_note'])): ?>
                        <div style="font-size:0.74rem;color:#991B1B;margin-top:3px;">Reason: <?= htmlspecialchars($r['approval_note']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Participants"><?= (int) $r['participants'] ?></td>
                    <td data-label="Tickets sold"><?= (int) $r['sold'] ?> / <?= (int) $r['capacity'] ?></td>
                    <td data-label="Confirmed payments"><?= (int) $r['confirmed_payments'] ?></td>
                    <td data-label="Remaining quota"><?= (int) $r['remaining'] ?></td>
                    <td data-label="Total income" style="font-weight:800;"><?= $rp($r['revenue']) ?></td>
                    <?php if (!$isAdmin): ?>
                    <td data-label="Action" style="text-align:right;">
                        <a href="?controller=report&action=event&id=<?= (int) $r['id'] ?>" class="btn-ghost" style="font-size:0.76rem;padding:5px 12px;">Participants</a>
                        <?php if ($r['approval_status'] === 'rejected'): ?>
                        <a href="?controller=event&action=edit&id=<?= (int) $r['id'] ?>" class="btn-primary" style="font-size:0.76rem;padding:5px 12px;">Fix &amp; resubmit</a>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($stats)): ?>
                <tr><td colspan="9" style="text-align:center;color:var(--muted);padding:36px;">No events yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); require_once __DIR__ . '/../layouts/main.php'; ?>
