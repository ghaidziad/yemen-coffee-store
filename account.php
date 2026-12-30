<?php
// حساب المستخدم: تغيير كلمة المرور، تحديث رقم التواصل، المفضلة، وملخص الطلبات
require 'includes/init.php';
$u = user();
if (!$u) go('auth.php');

// 1. تغيير كلمة المرور
if (isset($_POST['change_password'])) {
    $old = post('old', 72);
    $new = post('new', 72);
    $confirm = post('confirm', 72);

    if (!password_verify($old, $u['password'])) {
        flash('كلمة المرور الحالية غير صحيحة', 'error');
    } elseif (strlen($new) < 6) {
        flash('كلمة المرور الجديدة يجب أن تكون 6 أحرف على الأقل', 'error');
    } elseif ($new !== $confirm) {
        flash('تأكيد كلمة المرور غير متطابق', 'error');
    } else {
        q('UPDATE users SET password=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        flash('تم تغيير كلمة المرور بنجاح');
    }
    go('account.php');
}

// 2. تحديث رقم التواصل
if (isset($_POST['update_phone'])) {
    $phone = post('phone', 20);
    if ($phone === '') {
        flash('أدخل رقم التواصل أولاً', 'error');
    } else {
        q('UPDATE users SET phone=? WHERE id=?', [$phone, $u['id']]);
        flash('تم تحديث رقم التواصل');
    }
    go('account.php');
}

// 3. إزالة منتج من المفضلة مباشرة من صفحة الحساب
if (isset($_POST['remove_wish'])) {
    $pid = (int)$_POST['remove_wish'];
    try {
        q('DELETE FROM wishlists WHERE user_id=? AND product_id=?', [$u['id'], $pid]);
        flash('تمت إزالة المنتج من المفضلة', 'info');
    } catch (PDOException $e) {
        flash('جدول المفضلة غير مفعّل بعد في قاعدة البيانات', 'error');
    }
    go('account.php');
}

// جلب المفضلة بأمان
$favs = [];
try {
    $favs = q(
        'SELECT p.*, w.created_at AS saved_at
         FROM wishlists w
         JOIN products p ON p.id = w.product_id
         WHERE w.user_id = ?
         ORDER BY w.id DESC',
        [$u['id']]
    )->fetchAll();
} catch (PDOException $e) {
    $favs = [];
}

// جلب آخر طلبات المستخدم
$orders = q(
    'SELECT id, total, coupon_code, discount_amount, status, created_at
     FROM orders
     WHERE user_id = ?
     ORDER BY id DESC
     LIMIT 10',
    [$u['id']]
)->fetchAll();

page_top('حسابي');
?>

<section class="box">
  <h2><?=icon('user')?> <?=e($u['username'])?></h2>
  <p><strong>نوع الحساب:</strong> <?=$u['role'] === 'admin' ? 'مدير' : 'زبون'?></p>

  <form method="post" style="margin-top:12px">
    <?=csrf()?>
    <label for="phone">رقم التواصل</label>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <input id="phone" name="phone" value="<?=e($u['phone'] ?? '')?>" placeholder="مثال: 770000000" required>
      <button class="btn" name="update_phone">حفظ الرقم</button>
    </div>
  </form>
</section>

<form class="box" method="post">
  <?=csrf()?>
  <h3>تغيير كلمة المرور</h3>
  <input type="password" name="old" placeholder="كلمة المرور الحالية" required>
  <input type="password" name="new" placeholder="كلمة المرور الجديدة" minlength="6" required>
  <input type="password" name="confirm" placeholder="تأكيد كلمة المرور الجديدة" minlength="6" required>
  <button class="btn" name="change_password">تغيير كلمة المرور</button>
</form>

<section class="box">
  <h2>قائمة المفضلة</h2>
  <?php if (!$favs): ?>
    <p>لا توجد منتجات محفوظة في المفضلة بعد. <a href="index.php#products">تصفّح المنتجات</a></p>
  <?php else: ?>
    <div class="grid">
      <?php foreach ($favs as $p): ?>
        <article class="box">
          <img class="arch" src="<?=e($p['image'] ?: 'images/beans.jpg')?>" alt="<?=e($p['name'])?>">
          <h3><a href="product.php?id=<?=(int)$p['id']?>"><?=e($p['name'])?></a></h3>
          <b><?=number_format((float)$p['price'], 2)?> $</b>
          <?php if ((int)$p['stock'] > 0): ?>
            <form method="post" action="cart.php" style="margin-top:8px">
              <?=csrf()?>
              <input type="hidden" name="id" value="<?=(int)$p['id']?>">
              <input type="hidden" name="qty" value="1">
              <button class="btn" name="add">نقل للسلة</button>
            </form>
          <?php else: ?>
            <p>نفدت الكمية</p>
          <?php endif; ?>
          <form method="post" style="margin-top:6px">
            <?=csrf()?>
            <button class="link" name="remove_wish" value="<?=(int)$p['id']?>">حذف من المفضلة</button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="box">
  <h2><?=icon('box')?> آخر الطلبات</h2>
  <?php if (!$orders): ?>
    <p>لا توجد طلبات مسجلة حتى الآن.</p>
  <?php else: ?>
    <div class="scroll">
      <table>
        <tr><th>رقم</th><th>الإجمالي</th><th>الحالة</th><th>التاريخ</th><th></th></tr>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td>#<?=(int)$o['id']?></td>
            <td><?=number_format((float)$o['total'], 2)?> $</td>
            <td><?=e($o['status'])?></td>
            <td><?=e($o['created_at'])?></td>
            <td><a class="link" href="cart.php?order_id=<?=(int)$o['id']?>">التفاصيل</a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php page_end();
