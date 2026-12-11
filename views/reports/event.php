<?php ob_start();
$rp = function ($n) { return 'Rp ' . number_format((float) $n, 0, ',', '.'); };
$card = function ($label, $value, $color = 'var(--blue-mid)') {
    return '<div style="background:#fff;border:1.5px solid var(--blue-pale);border-radius:12px;padding:14px 16px;">'
         . '<p style="font-size:0.66rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:3px;">' . htmlspecialchars($label) . '</p>'
         . '<p style="font-size:1.5rem;font-weight:800;color:' . $color . ';">' . htmlspecialchars((string) $value) . '</p></div>';
};
?>
<div>
    <div style="margin-bottom:18px;">
        <a href="?controller=report&action=index" style="color:var(--blue-mid);text-decoration:none;font-weight:600;font-size:0.8rem;">← Back</a>
        <h1 style="font-size:1.7rem;font-weight:800;color:var(--ink);margin-top:6px;"><?= htmlspecialchars($stat['name']) ?></h1>
        <p style="color:var(--muted);font-size:0.84rem;"><?= htmlspecialchars($stat['organizer_name'] ?? '') ?> · <?= date('d M Y, H:i', strtotime($stat['event_date'])) ?> · <?= htmlspecialchars($stat['venue'] ?? '') ?></p>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:22px;">
        <?= $card('Tickets sold', $stat['sold'] . ' / ' . $stat['capacity']) ?>
        <?= $card('Confirmed payments', $stat['confirmed_payments']) ?>
        <?= $card('Remaining quota', $stat['remaining']) ?>
        <?= $card('Total revenue', $rp($stat['revenue'])) ?>
        <?= $card('Checked in', $stat['checked_in'] . ' / ' . $stat['participants'], '#065F46') ?>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-bottom:14px;">
        <form method="GET" action="/event_ticketing/public/index.php" style="display:flex;gap:8px;flex:1;min-width:240px;max-width:460px;">
            <input type="hidden" name="controller" value="report">
            <input type="hidden" name="action" value="event">
            <input type="hidden" name="id" value="<?= (int) $stat['id'] ?>">
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search by name or ticket code" class="form-input" style="flex:1;">
            <button type="submit" class="btn-primary" style="padding:0 16px;">Search</button>
        </form>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="?controller=report&action=checkin&id=<?= (int) $stat['id'] ?>" class="btn-primary" style="font-size:0.8rem;padding:8px 16px;">QR check-in</a>
            <a href="?controller=report&action=export&id=<?= (int) $stat['id'] ?>" class="btn-ghost" style="font-size:0.8rem;padding:8px 16px;">Export CSV</a>
        </div>
    </div>

    <?php if ($search !== ''): ?>
    <p style="font-size:0.82rem;color:var(--muted);margin-bottom:10px;"><?= count($participants) ?> result(s) for "<?= htmlspecialchars($search) ?>" · <a href="?controller=report&action=event&id=<?= (int) $stat['id'] ?>" style="color:var(--blue-mid);">clear</a></p>
    <?php endif; ?>

    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;box-shadow:var(--shadow-card);">
        <div style="overflow-x:auto;">
            <table class="data-table stack">
                <thead><tr><th>Name</th><th>Ticket category</th><th>Ticket code</th><th>Qty</th><th>Payment status</th><th>Check-in</th></tr></thead>
                <tbody>
                <?php foreach ($participants as $p):
                    $paid = ($p['payment_status'] ?? '') === 'paid'; ?>
                <tr>
                    <td data-label="Name" style="font-weight:600;"><?= htmlspecialchars($p['user_name']) ?></td>
                    <td data-label="Ticket category"><?= htmlspecialchars($p['category_name'] ?? '-') ?></td>
                    <td data-label="Ticket code" style="font-family:monospace;font-weight:700;color:var(--blue-mid);font-size:0.8rem;"><?= htmlspecialchars($p['ticket_code']) ?></td>
                    <td data-label="Qty"><?= (int) $p['qty'] ?></td>
                    <td data-label="Payment status"><span class="badge <?= $paid ? 'badge-paid' : 'badge-unpaid' ?>"><?= $paid ? 'PAID' : strtoupper($p['payment_status'] ?? 'UNPAID') ?></span></td>
                    <td data-label="Check-in" style="font-size:0.8rem;"><?= $p['checked_in_at'] ? 'Used ' . date('d M, H:i', strtotime($p['checked_in_at'])) : '<span style="color:var(--muted);">Not yet</span>' ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($participants)): ?>
                <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:36px;">No participants found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); require_once __DIR__ . '/../layouts/main.php'; ?>
