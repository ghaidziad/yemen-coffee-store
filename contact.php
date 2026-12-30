<?php
// نموذج الاستفسار: تصل الرسائل إلى لوحة المدير مع إمكانية متابعة رد الإدارة برقم التواصل
require 'includes/init.php';

$u = user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = post('name', 100);
    $ph = post('phone', 20);
    $b = post('body', 1000);

    if ($n === '' || $ph === '' || $b === '') {
        flash('أكمل جميع الحقول المطلوبة', 'error');
        go('contact.php');
    }

    q('INSERT INTO messages (name, phone, body) VALUES (?,?,?)', [$n, $ph, $b]);
    flash('وصلت رسالتك بنجاح، يمكنك متابعة الرد هنا برقم تواصلك');
    go('contact.php?phone=' . urlencode($ph));
}

$lookupPhone = isset($_GET['phone']) ? mb_substr(trim((string)$_GET['phone']), 0, 20) : '';

page_top('تواصل معنا');
?>

<form class="box" method="post">
  <?=csrf()?>
  <h2><?=icon('mail')?> استفسار أو طلب كمية</h2>
  <input name="name" placeholder="الاسم" value="<?=e($u['username'] ?? '')?>" required>
  <input name="phone" placeholder="رقم التواصل" value="<?=e($u['phone'] ?? $lookupPhone)?>" required>
  <textarea name="body" rows="5" placeholder="اكتب رسالتك أو تفاصيل الطلب..." required></textarea>
  <button class="btn">إرسال</button>
</form>

<form class="box" method="get">
  <h3>هل أرسلت استفساراً سابقاً؟</h3>
  <input name="phone" value="<?=e($lookupPhone)?>" placeholder="أدخل رقم التواصل لمتابعة رد الإدارة" required>
  <button class="btn">بحث عن الرد</button>
</form>

<?php if ($lookupPhone !== ''):
    $replies = q(
        'SELECT id, name, body, admin_reply, replied_at, created_at FROM messages WHERE phone=? ORDER BY id DESC',
        [$lookupPhone]
    )->fetchAll();
    ?>
    <section class="box">
      <h3>متابعة استفساراتك (<?=e($lookupPhone)?>)</h3>
      <?php if (!$replies): ?>
        <p>لا توجد رسائل مسجلة بهذا الرقم.</p>
      <?php else: ?>
        <?php foreach ($replies as $r): ?>
          <article class="box" style="margin:10px 0">
            <small>تاريخ الإرسال: <?=e($r['created_at'])?></small>
            <p><?=nl2br(e($r['body']))?></p>
            <?php if (!empty($r['admin_reply'])): ?>
              <div class="box" style="background:#f5f2eb;margin-top:8px;padding:10px">
                <strong>رد الإدارة:</strong>
                <p><?=nl2br(e($r['admin_reply']))?></p>
                <?php if (!empty($r['replied_at'])): ?>
                  <small>تاريخ الرد: <?=e($r['replied_at'])?></small>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <small style="color:var(--bean)">قيد المراجعة — لم يتم الرد بعد.</small>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
<?php endif; ?>

<?php page_end();
