<?php ob_start();
$totalUnpaid    = count(array_filter($payments, fn($p) => $p['status'] === 'unpaid'    && ($p['ticket_status'] ?? '') === 'pending'));
$totalSubmitted = count(array_filter($payments, fn($p) => $p['status'] === 'submitted' && ($p['ticket_status'] ?? '') === 'pending'));
$totalPaid      = count(array_filter($payments, fn($p) => $p['status'] === 'paid'));
$totalFailed    = count(array_filter($payments, fn($p) => in_array($p['status'], ['rejected', 'failed'], true)));
?>
<div>
    <div style="margin-bottom:24px;">
        <h1 style="font-size:1.9rem;font-weight:800;color:var(--ink);">Payment Verification</h1>
        <p style="color:var(--muted);font-size:0.84rem;margin-top:3px;">Check the proof of payment, then confirm or reject it. <?= Auth::isAdmin() ? '' : 'You only see payments of your own organization\'s events.' ?></p>
    </div>

    <!-- Stats -->
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px;">
        <div style="background:#fff;border:1.5px solid #FEF3C7;border-radius:12px;padding:16px 18px;">
            <p style="font-size:0.68rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:#92400E;margin-bottom:3px;">Awaiting proof</p>
            <p style="font-size:1.7rem;font-weight:800;color:#B45309;"><?= $totalUnpaid ?></p>
        </div>
        <div style="background:#fff;border:1.5px solid #FDE68A;border-radius:12px;padding:16px 18px;">
            <p style="font-size:0.68rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:#92400E;margin-bottom:3px;">Needs review</p>
            <p style="font-size:1.7rem;font-weight:800;color:#B45309;"><?= $totalSubmitted ?></p>
        </div>
        <div style="background:#fff;border:1.5px solid var(--blue-pale);border-radius:12px;padding:16px 18px;">
            <p style="font-size:0.68rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:#1E40AF;margin-bottom:3px;">Verified</p>
            <p style="font-size:1.7rem;font-weight:800;color:var(--blue-mid);"><?= $totalPaid ?></p>
        </div>
        <div style="background:#fff;border:1.5px solid #FEE2E2;border-radius:12px;padding:16px 18px;">
            <p style="font-size:0.68rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:#991B1B;margin-bottom:3px;">Rejected / cancelled</p>
            <p style="font-size:1.7rem;font-weight:800;color:var(--danger);"><?= $totalFailed ?></p>
        </div>
    </div>

    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;box-shadow:var(--shadow-card);">
        <div style="overflow-x:auto;">
            <table class="data-table stack">
                <thead><tr>
                    <th>Ticket Code</th>
                    <th>Customer</th>
                    <th>Event</th>
                    <th>Qty</th>
                    <th>Total</th>
                    <th>Method</th>
                    <th>Proof</th>
                    <th>Payment Date</th>
                    <th>Status</th>
                    <th style="text-align:right;">Action</th>
                </tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td data-label="Ticket Code" style="font-family:monospace;font-weight:700;color:var(--blue-mid);font-size:0.8rem;"><?= htmlspecialchars($p['ticket_code'] ?? 'T-DEL') ?></td>
                    <td data-label="Customer" style="font-size:0.85rem;font-weight:600;"><?= htmlspecialchars($p['user_name'] ?? '-') ?></td>
                    <td data-label="Event" style="font-size:0.82rem;color:var(--ink-soft);"><?= htmlspecialchars($p['event_name'] ?? '-') ?></td>
                    <td data-label="Qty">
                        <span style="background:var(--blue-pale);color:var(--blue-deep);font-size:0.78rem;font-weight:700;padding:2px 8px;border-radius:4px;">
                            <?= $p['qty'] ?? 1 ?>×
                        </span>
                    </td>
                    <td data-label="Total" style="font-weight:800;color:var(--ink);">Rp <?= number_format($p['amount'],0,',','.') ?></td>
                    <td data-label="Method" style="text-transform:capitalize;font-size:0.83rem;"><?= htmlspecialchars($p['method']) ?></td>
                    <td data-label="Proof" style="font-size:0.8rem;">
                        <?php if (!empty($p['proof_path'])): ?>
                            <a href="?controller=payment&action=proof&id=<?= (int) $p['id'] ?>" target="_blank" rel="noopener" style="color:var(--blue-mid);font-weight:700;text-decoration:none;">View proof</a>
                        <?php else: ?>
                            <span style="color:var(--muted);">None</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Payment Date" style="color:var(--muted);font-size:0.8rem;"><?= date('d M Y', strtotime($p['payment_date'] ?? 'now')) ?></td>
                    <td data-label="Status">
                        <?php
                        $sl = ['paid'=>['PAID','badge-paid'],'unpaid'=>['AWAITING PROOF','badge-unpaid'],'submitted'=>['NEEDS REVIEW','badge-unpaid'],'rejected'=>['REJECTED','badge-failed'],'failed'=>['CANCELLED','badge-failed']][$p['status']] ?? ['PENDING','badge-unpaid'];
                        ?>
                        <span class="badge <?= $sl[1] ?>"><?= $sl[0] ?></span>
                    </td>
                    <td data-label="Action" style="text-align:right;">
                        <?php
                        $ticketPending = ($p['ticket_status'] ?? '') === 'pending';
                        $canReview = $ticketPending && ($p['status'] === 'submitted' || ($p['status'] === 'unpaid' && $p['method'] === 'cash'));
                        $canCancel = $ticketPending && in_array($p['status'], ['unpaid', 'rejected'], true);
                        ?>
                        <?php if ($canReview): ?>
                            <div style="display:flex;gap:5px;justify-content:flex-end;flex-wrap:wrap;">
                                <form method="post" action="?controller=payment&action=confirm&id=<?= (int) $p['id'] ?>" style="margin:0;"
                                      onsubmit="return confirm('Verify this payment?');">
                                    <button type="submit" style="background:#D1FAE5;color:#065F46;padding:5px 11px;border-radius:6px;font-size:0.75rem;font-weight:700;border:1px solid #A7F3D0;white-space:nowrap;cursor:pointer;">✓ Confirm</button>
                                </form>
                                <form method="post" action="?controller=payment&action=reject&id=<?= (int) $p['id'] ?>" style="margin:0;display:flex;gap:5px;"
                                      onsubmit="return confirm('Reject this proof? The student will see your reason.');">
                                    <input type="text" name="reason" required maxlength="255" placeholder="Reason (required)"
                                           style="padding:5px 8px;border:1px solid #FECACA;border-radius:6px;font-size:0.75rem;width:150px;">
                                    <button type="submit" style="background:#FEE2E2;color:#991B1B;padding:5px 11px;border-radius:6px;font-size:0.75rem;font-weight:700;border:1px solid #FECACA;white-space:nowrap;cursor:pointer;">✕ Reject</button>
                                </form>
                            </div>
                        <?php elseif ($canCancel): ?>
                            <?php if ($p['status'] === 'rejected' && !empty($p['reject_reason'])): ?>
                                <div style="font-size:0.72rem;color:#991B1B;margin-bottom:4px;">Reason: <?= htmlspecialchars($p['reject_reason']) ?></div>
                            <?php endif; ?>
                            <form method="post" action="?controller=payment&action=cancel&id=<?= (int) $p['id'] ?>" style="margin:0;"
                                  onsubmit="return confirm('Cancel this unpaid order and release its quota?');">
                                <button type="submit" style="background:#F3F4F6;color:#374151;padding:5px 11px;border-radius:6px;font-size:0.75rem;font-weight:700;border:1px solid #D1D5DB;white-space:nowrap;cursor:pointer;">Cancel order</button>
                            </form>
                        <?php elseif (($p['ticket_status'] ?? '') === 'cancelled'): ?>
                            <span style="font-size:0.75rem;color:#991B1B;font-style:italic;background:#FEE2E2;padding:3px 8px;border-radius:4px;">Order cancelled</span>
                        <?php else: ?>
                            <span style="font-size:0.77rem;color:var(--muted);font-style:italic;">Done</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($payments)): ?>
                <tr><td colspan="10" style="text-align:center;color:var(--muted);padding:40px;">No data available.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); require_once __DIR__ . '/../layouts/main.php'; ?>
