<?php
// السلة وإتمام الشراء وكوبونات الخصم وطلبات الزبون مع عرض تفاصيل الطلب
require 'includes/init.php';

if (isset($_POST['add'])) {
    $id = (int)$_POST['id'];
    $p = q('SELECT id, stock FROM products WHERE id=?', [$id])->fetch();
    if (!$p || (int)$p['stock'] <= 0) {
        flash('المنتج غير متوفر حالياً', 'error');
        go('cart.php');
    }
    $addQty = max(1, min(1000, (int)post('qty')));
    $nextQty = min((int)$p['stock'], (int)($_SESSION['cart'][$id] ?? 0) + $addQty);
    $_SESSION['cart'][$id] = $nextQty;
    flash('أضيف المنتج إلى السلة');
    go('cart.php');
}

if (isset($_POST['remove'])) {
    unset($_SESSION['cart'][(int)$_POST['remove']]);
    go('cart.php');
}

// تعديل الكمية داخل السلة
if (isset($_POST['update'])) {
    $id = (int)post('update');
    if (isset($_SESSION['cart'][$id])) {
        $stock = (int)q('SELECT stock FROM products WHERE id=?', [$id])->fetchColumn();
        $qty = max(1, min(1000, (int)post('qty')));
        if ($stock > 0 && $qty > $stock) {
            $qty = $stock;
            flash('تم تعديل الكمية إلى أقصى مخزون متوفر', 'info');
        }
        $_SESSION['cart'][$id] = $qty;
    }
    go('cart.php');
}

// تطبيق أو إزالة كوبون الخصم
if (isset($_POST['apply_coupon'])) {
    $code = strtoupper(post('coupon_code', 40));
    if ($code === '') {
        unset($_SESSION['coupon']);
        flash('أدخل كود الخصم أولاً', 'info');
    } else {
        $_SESSION['coupon'] = $code;
        flash('تم حفظ كود الخصم، سيتم التحقق منه عند الإجمالي');
    }
    go('cart.php');
}

if (isset($_POST['remove_coupon'])) {
    unset($_SESSION['coupon']);
    flash('تم إزالة كود الخصم', 'info');
    go('cart.php');
}

if (isset($_POST['checkout'])) {
    $u = user();
    if (!$u) {
        flash('سجّل الدخول لإتمام الشراء', 'info');
        go('auth.php');
    }
    $addr = post('address');
    $phone = post('phone', 20);
    if ($addr === '' || $phone === '' || empty($_SESSION['cart'])) {
        flash('أكمل العنوان ورقم التواصل وتأكد من وجود منتجات في السلة', 'error');
        go('cart.php');
    }

    try {
        // معاملة: إما ينجح الطلب كله أو لا يُحفظ منه شيء
        $db->beginTransaction();
        q('INSERT INTO orders (user_id,address,phone) VALUES (?,?,?)', [$u['id'], $addr, $phone]);
        $oid = (int)$db->lastInsertId();
        $subtotal = 0.0;

        foreach ($_SESSION['cart'] as $id => $qty) {
            $id = (int)$id;
            $qty = max(1, min(1000, (int)$qty));
            // خصم المخزون إن كانت الكمية متوفرة، والسعر من القاعدة لا من المتصفح
            if (!q('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?', [$qty, $id, $qty])->rowCount()) {
                throw new Exception('إحدى الكميات غير متوفرة، عدّل السلة');
            }
            $p = q('SELECT name,price FROM products WHERE id=?', [$id])->fetch();
            if (!$p) {
                throw new Exception('أحد المنتجات لم يعد متوفراً');
            }
            q('INSERT INTO order_items (order_id,product_id,name,price,qty) VALUES (?,?,?,?,?)', [$oid, $id, $p['name'], $p['price'], $qty]);
            $subtotal += (float)$p['price'] * $qty;
        }

        $subtotal = round($subtotal, 2);
        $couponCode = null;
        $discountAmount = 0.0;
        $couponRow = null;

        if (!empty($_SESSION['coupon']) && function_exists('calc_coupon')) {
            [$couponRow, $discountAmount, $couponErr] = calc_coupon($_SESSION['coupon'], $subtotal);
            if ($couponRow === null) {
                unset($_SESSION['coupon']);
                throw new Exception($couponErr ?: 'كود الخصم غير صالح');
            }
            $couponCode = $couponRow['code'];
        }

        $finalTotal = max(0.0, round($subtotal - $discountAmount, 2));

        // محاولة حفظ الكوبون والخصم إن كانت الأعمدة موجودة في جدول orders
        try {
            q('UPDATE orders SET total=?, coupon_code=?, discount_amount=? WHERE id=?', [$finalTotal, $couponCode, $discountAmount, $oid]);
        } catch (PDOException $e) {
            q('UPDATE orders SET total=? WHERE id=?', [$finalTotal, $oid]);
        }

        if ($couponRow) {
            $updatedCoupon = q(
                'UPDATE coupons SET used_count = used_count + 1
                 WHERE id=? AND active=1 AND (max_uses IS NULL OR used_count < max_uses)',
                [(int)$couponRow['id']]
            )->rowCount();
            if (!$updatedCoupon) {
                throw new Exception('تعذر تطبيق كود الخصم لانتهاء حد الاستخدام');
            }
        }

        $db->commit();
        unset($_SESSION['cart'], $_SESSION['coupon']);
        flash("تم استلام طلبك رقم $oid");
        go("cart.php?order_id=$oid");
    } catch (Exception $ex) {
        $db->rollBack();
        flash($ex->getMessage(), 'error');
    }
    go('cart.php');
}

page_top('السلة');
$u = user();
$subtotal = 0.0;
?>
<h2><?=icon('cart')?> سلة المشتريات</h2>
<?php if (empty($_SESSION['cart'])): ?>
  <p>السلة فارغة. <a href="index.php#products">تصفّح المنتجات</a></p>
<?php else: ?>
  <div class="scroll">
    <table>
      <tr><th>المنتج</th><th>الكمية</th><th>المبلغ</th><th></th></tr>
      <?php foreach ($_SESSION['cart'] as $id => $qty):
        $p = q('SELECT * FROM products WHERE id=?', [(int)$id])->fetch();
        if (!$p) {
            unset($_SESSION['cart'][$id]);
            continue;
        }
        $lineTotal = (float)$p['price'] * (int)$qty;
        $subtotal += $lineTotal; ?>
        <tr>
          <td><?=e($p['name'])?></td>
          <td>
            <form method="post">
              <?=csrf()?>
              <input type="number" name="qty" min="1" max="<?=max(1, (int)$p['stock'])?>" value="<?=(int)$qty?>" style="width:75px">
              <button class="link" name="update" value="<?=(int)$id?>">تحديث</button>
            </form>
          </td>
          <td><?=number_format($lineTotal, 2)?> $</td>
          <td>
            <form method="post">
              <?=csrf()?>
              <button class="link" name="remove" value="<?=(int)$id?>">حذف</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <?php
  $appliedCode = $_SESSION['coupon'] ?? '';
  $couponRow = null;
  $discountAmount = 0.0;
  $couponErr = '';
  if ($appliedCode !== '' && function_exists('calc_coupon')) {
      [$couponRow, $discountAmount, $couponErr] = calc_coupon($appliedCode, $subtotal);
  }
  $finalTotal = max(0.0, round($subtotal - $discountAmount, 2));
  ?>

  <form class="box" method="post">
    <?=csrf()?>
    <label for="coupon_code">كوبون الخصم</label>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <input id="coupon_code" name="coupon_code" value="<?=e($appliedCode)?>" placeholder="مثال: YEMEN15">
      <button class="btn" name="apply_coupon">تطبيق</button>
      <?php if ($appliedCode !== ''): ?>
        <button class="link" name="remove_coupon">إزالة</button>
      <?php endif; ?>
    </div>
    <?php if ($appliedCode !== '' && $couponErr !== ''): ?>
      <small style="color:var(--cherry)"><?=e($couponErr)?></small>
    <?php elseif ($couponRow): ?>
      <small style="color:var(--leaf)">تم تطبيق الكود <?=e($couponRow['code'])?> — خصم <?=number_format($discountAmount, 2)?> $</small>
    <?php endif; ?>
  </form>

  <form class="box" method="post">
    <?=csrf()?>
    <h3>المجموع الفرعي: <?=number_format($subtotal, 2)?> $</h3>
    <?php if ($discountAmount > 0): ?>
      <p>الخصم: -<?=number_format($discountAmount, 2)?> $</p>
    <?php endif; ?>
    <h3>الإجمالي النهائي: <?=number_format($finalTotal, 2)?> $ (الدفع عند الاستلام)</h3>
    <input name="address" placeholder="العنوان" required>
    <input name="phone" placeholder="رقم التواصل" value="<?=e($u['phone'] ?? '')?>" required>
    <button class="btn" name="checkout">تأكيد الطلب</button>
  </form>
<?php endif; ?>

<?php if ($u): ?>
  <h2><?=icon('box')?> طلباتي</h2>
  <div class="scroll">
    <table>
      <tr><th>رقم</th><th>الإجمالي</th><th>الحالة</th><th>التاريخ</th><th></th></tr>
      <?php foreach (q('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC', [$u['id']]) as $o): ?>
        <tr>
          <td><a class="link" href="cart.php?order_id=<?=(int)$o['id']?>">#<?=(int)$o['id']?></a></td>
          <td><?=number_format((float)$o['total'], 2)?> $</td>
          <td><?=e($o['status'])?></td>
          <td><?=e($o['created_at'])?></td>
          <td><a class="link" href="cart.php?order_id=<?=(int)$o['id']?>">التفاصيل</a></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <?php
  // عرض تفاصيل الطلب المحدد (يتحقق أنه يخص المستخدم الحالي فقط)
  $viewOrderId = (int)($_GET['order_id'] ?? 0);
  if ($viewOrderId > 0):
      $order = q('SELECT * FROM orders WHERE id=? AND user_id=?', [$viewOrderId, $u['id']])->fetch();
      if ($order):
          $items = q('SELECT * FROM order_items WHERE order_id=?', [$order['id']])->fetchAll();
          $steps = ['جديد', 'قيد التجهيز', 'تم الشحن', 'تم التسليم'];
          $isCancelled = ($order['status'] === 'ملغي');
          $currentStep = array_search($order['status'], $steps, true);
          ?>
          <div class="box" id="order-details">
            <h3>تفاصيل الطلب #<?=(int)$order['id']?></h3>
            <p><strong>العنوان:</strong> <?=e($order['address'])?> | <strong>الهاتف:</strong> <?=e($order['phone'])?></p>
            <?php if (!empty($order['coupon_code'])): ?>
              <p><strong>الكوبون:</strong> <?=e($order['coupon_code'])?> | <strong>الخصم:</strong> -<?=number_format((float)($order['discount_amount'] ?? 0), 2)?> $</p>
            <?php endif; ?>
            <p><strong>الإجمالي:</strong> <?=number_format((float)$order['total'], 2)?> $ | <strong>الحالة:</strong> <?=e($order['status'])?></p>
            <?php if ($isCancelled): ?>
              <p style="color:var(--cherry)"><strong>تم إلغاء الطلب وإرجاع الكميات إلى المخزون.</strong></p>
            <?php else: ?>
              <div style="display:flex;flex-wrap:wrap;gap:8px;margin:8px 0">
                <?php foreach ($steps as $idx => $step):
                  $active = ($currentStep !== false && $idx <= $currentStep); ?>
                  <span style="padding:4px 12px;border-radius:20px;font-size:.9rem;background:<?=$active ? 'var(--leaf)' : '#e4e8de'?>;color:<?=$active ? '#fff' : 'var(--bean)'?>">
                    <?=e($step)?>
                  </span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <div class="scroll">
              <table>
                <tr><th>المنتج</th><th>الكمية</th><th>السعر</th><th>المجموع</th></tr>
                <?php foreach ($items as $it): ?>
                  <tr>
                    <td><?=e($it['name'])?></td>
                    <td><?=(int)$it['qty']?></td>
                    <td><?=number_format((float)$it['price'], 2)?> $</td>
                    <td><?=number_format((float)$it['price'] * (int)$it['qty'], 2)?> $</td>
                  </tr>
                <?php endforeach; ?>
              </table>
            </div>
          </div>
      <?php else: ?>
          <p class="box">الطلب غير موجود أو لا تملك صلاحية عرضه.</p>
      <?php endif;
  endif;
endif;
page_end();
