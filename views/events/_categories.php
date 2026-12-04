<?php
/**
 * Ticket category rows of the event form (shared by create and edit).
 * Expects $postedCategories: array of ['id','name','price','quota'] (may be empty).
 */
$catRows = !empty($postedCategories) ? $postedCategories : [];
?>
<div>
    <label class="form-label">Ticket Categories <span style="font-weight:500;color:var(--muted);">(optional)</span></label>
    <p style="font-size:0.75rem;color:var(--muted);margin:2px 0 8px;">
        Add one row per ticket type (for example Early Bird, Regular, VIP). Price 0 means a free ticket.
        Leave empty to sell tickets at the lowest price only.
    </p>
    <div id="catRows" style="display:flex;flex-direction:column;gap:8px;">
        <?php foreach ($catRows as $c): ?>
        <div class="cat-row" style="display:grid;grid-template-columns:1.6fr 1fr 0.8fr auto;gap:8px;align-items:center;">
            <input type="hidden" name="cat_id[]" value="<?= (int) ($c['id'] ?? 0) ?>">
            <input type="text" name="cat_name[]" class="form-input" maxlength="100" placeholder="Category name" value="<?= htmlspecialchars((string) $c['name']) ?>">
            <input type="number" name="cat_price[]" class="form-input" min="0" step="1" placeholder="Price (Rp)" value="<?= htmlspecialchars((string) $c['price'] + 0) ?>">
            <input type="number" name="cat_quota[]" class="form-input" min="0" step="1" placeholder="Quota" value="<?= htmlspecialchars((string) $c['quota']) ?>">
            <button type="button" class="btn-ghost" onclick="removeCatRow(this)" title="Remove">✕</button>
        </div>
        <?php endforeach; ?>
    </div>
    <button type="button" class="btn-ghost" style="margin-top:8px;" onclick="addCatRow()">+ Add category</button>
</div>

<template id="catRowTemplate">
    <div class="cat-row" style="display:grid;grid-template-columns:1.6fr 1fr 0.8fr auto;gap:8px;align-items:center;">
        <input type="hidden" name="cat_id[]" value="0">
        <input type="text" name="cat_name[]" class="form-input" maxlength="100" placeholder="Category name">
        <input type="number" name="cat_price[]" class="form-input" min="0" step="1" placeholder="Price (Rp)">
        <input type="number" name="cat_quota[]" class="form-input" min="0" step="1" placeholder="Quota">
        <button type="button" class="btn-ghost" onclick="removeCatRow(this)" title="Remove">✕</button>
    </div>
</template>
<script>
function addCatRow() {
    var t = document.getElementById('catRowTemplate');
    document.getElementById('catRows').appendChild(t.content.cloneNode(true));
}
function removeCatRow(btn) {
    btn.closest('.cat-row').remove();
}
</script>
