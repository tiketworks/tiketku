<?php ob_start();
$messages = [
    'ok'            => ['alert-success', 'Valid ticket. Let them in.'],
    'already_used'  => ['alert-error',   'REJECTED: this ticket was already used.'],
    'not_found'     => ['alert-error',   'REJECTED: ticket code not found.'],
    'wrong_event'   => ['alert-error',   'REJECTED: this ticket is for a different event.'],
    'not_confirmed' => ['alert-error',   'REJECTED: payment for this ticket is not confirmed.'],
];
?>
<div style="max-width:520px;margin:0 auto;">
    <a href="?controller=report&action=event&id=<?= (int) $stat['id'] ?>" style="color:var(--blue-mid);text-decoration:none;font-weight:600;font-size:0.8rem;">← Participants</a>
    <h1 style="font-size:1.6rem;font-weight:800;color:var(--ink);margin:6px 0 2px;">QR Check-in</h1>
    <p style="color:var(--muted);font-size:0.84rem;margin-bottom:16px;"><?= htmlspecialchars($stat['name']) ?> · <?= (int) $stat['checked_in'] ?> / <?= (int) $stat['participants'] ?> checked in</p>

    <?php if ($result): [$cls, $text] = $messages[$result['result']] ?? ['alert-error', 'Unknown result.']; $t = $result['ticket']; ?>
    <div class="<?= $cls ?>" style="margin-bottom:16px;font-size:1rem;">
        <strong><?= htmlspecialchars($text) ?></strong>
        <?php if ($t && in_array($result['result'], ['ok', 'already_used'], true)): ?>
        <div style="font-size:0.84rem;margin-top:6px;">
            <?= htmlspecialchars($t['user_name'] ?? '') ?> · <?= htmlspecialchars($t['category_name'] ?? '-') ?> · <?= (int) $t['qty'] ?> ticket(s)<br>
            Code: <span style="font-family:monospace;"><?= htmlspecialchars($t['ticket_code']) ?></span>
            <?php if ($result['result'] === 'already_used' && !empty($t['checked_in_at'])): ?>
            <br>First used: <?= date('d M Y, H:i', strtotime($t['checked_in_at'])) ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);padding:20px 22px;box-shadow:var(--shadow-card);">
        <form method="POST" action="?controller=report&action=checkin&id=<?= (int) $stat['id'] ?>" style="display:flex;gap:8px;flex-wrap:wrap;">
            <input type="text" name="code" id="codeInput" required autofocus autocomplete="off" placeholder="Scan or type the ticket code" class="form-input" style="flex:1;min-width:200px;font-family:monospace;">
            <button type="submit" class="btn-primary" style="padding:0 20px;">Check in</button>
        </form>
        <p style="font-size:0.74rem;color:var(--muted);margin-top:8px;">A USB/Bluetooth QR scanner types the code here by itself. On a phone you can use the camera instead.</p>

        <div id="camBox" style="display:none;margin-top:14px;">
            <button type="button" id="camBtn" class="btn-ghost" style="font-size:0.8rem;padding:7px 14px;">Scan with camera</button>
            <div id="reader" style="margin-top:10px;max-width:320px;"></div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
<script>
// Camera scanning is optional: if the library or the camera is not available, the text box still works.
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Html5Qrcode === 'undefined') { return; }
    document.getElementById('camBox').style.display = 'block';
    var scanner = null;
    document.getElementById('camBtn').addEventListener('click', function () {
        if (scanner) { return; }
        scanner = new Html5Qrcode('reader');
        scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, function (text) {
            document.getElementById('codeInput').value = text;
            scanner.stop().then(function () { document.querySelector('form').submit(); });
        }).catch(function () { scanner = null; alert('The camera could not be opened. Please type the code instead.'); });
    });
});
</script>
<?php $content = ob_get_clean(); require_once __DIR__ . '/../layouts/main.php'; ?>
