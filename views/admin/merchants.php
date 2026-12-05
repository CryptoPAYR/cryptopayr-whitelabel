<form class="d-flex flex-wrap gap-2 mb-3" method="get">
  <input type="search" name="q" class="form-control form-control-sm w-auto" placeholder="Search email, name, business" value="<?= e($q) ?>">
  <button class="btn btn-sm btn-outline-secondary">Search</button>
</form>
<div class="wl-card">
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>#</th><th>Merchant</th><th>Role</th><th>Status</th><th class="text-end">Balance</th><th class="text-end">Pending</th><th class="text-end">Lifetime</th><th class="text-end">Joined</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $u): ?>
      <tr>
        <td class="text-body-secondary"><?= (int) $u->id ?></td>
        <td><a href="<?= e(url('/admin/merchants/' . $u->id)) ?>" class="fw-semibold"><?= e($u->business_name ?: $u->name ?: $u->email) ?></a><div class="small text-body-secondary"><?= e($u->email) ?><?= (int) $u->email_verified ? '' : ' <span class="badge text-bg-warning">unverified</span>' ?></div></td>
        <td><?= $u->role === 'admin' ? '<span class="badge text-bg-dark">admin</span>' : '<span class="text-body-secondary small">merchant</span>' ?></td>
        <td><?= status_badge($u->status) ?></td>
        <td class="text-end"><?= e(money((float) $u->balance)) ?></td>
        <td class="text-end text-body-secondary"><?= e(money((float) $u->pending)) ?></td>
        <td class="text-end text-body-secondary"><?= e(money((float) $u->lifetime_credited)) ?></td>
        <td class="text-end small text-body-secondary"><?= e(fmt_dt($u->created_at)) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-body-secondary py-4">No merchants found.</td></tr><?php endif; ?>
    </tbody></table></div>
  <div class="p-2 d-flex justify-content-between align-items-center small text-body-secondary"><span><?= (int) $pg['total'] ?> accounts</span><?= View::pagerHtml($pg) ?></div>
</div>
