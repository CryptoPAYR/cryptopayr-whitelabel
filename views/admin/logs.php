<form class="d-flex flex-wrap gap-2 mb-3" method="get">
  <input type="search" name="q" class="form-control form-control-sm w-auto flex-grow-1" style="min-width:0;max-width:320px" placeholder="Search event or message" value="<?= e($q) ?>">
  <select name="level" class="form-select form-select-sm w-auto" data-autosubmit><option value="">All levels</option><?php foreach (['info', 'warn', 'error'] as $l): ?><option <?= $level === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm btn-outline-secondary">Filter</button>
</form>
<div class="wl-card">
  <div class="table-responsive"><table class="table table-sm mb-0 align-middle small">
    <thead><tr><th>When</th><th>Level</th><th>Event</th><th>Message</th><th>User</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="text-body-secondary text-nowrap"><?= e(fmt_dt($r->created_at)) ?></td>
        <td><span class="badge text-bg-<?= ['info' => 'secondary', 'warn' => 'warning', 'error' => 'danger'][$r->level] ?? 'secondary' ?>"><?= e($r->level) ?></span></td>
        <td class="mono"><?= e($r->event) ?></td>
        <td class="text-break"><?= e($r->message) ?></td>
        <td><?= $r->user_id ? '<a href="' . e(url('/admin/merchants/' . $r->user_id)) . '">#' . (int) $r->user_id . '</a>' : '' ?></td>
        <td class="text-body-secondary"><?= e($r->ip) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-body-secondary py-4">Nothing logged.</td></tr><?php endif; ?>
    </tbody></table></div>
  <div class="p-2 d-flex justify-content-end"><?= View::pagerHtml($pg) ?></div>
</div>
