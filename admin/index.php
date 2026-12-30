<?php
// لوحة المدير: المنتجات، التصنيفات، الكوبونات، الطلبات، الزبائن، والرسائل والرد عليها
require '../includes/init.php';
$me = user();
if (!$me || $me['role'] !== 'admin') go('../auth.php'); // للمدير فقط

function done($m, $type = 'success') {
    flash($m, $type);
    go('index.php');
}

// تصدير الطلبات إلى CSV (متوافق مع Excel العربي)
if (isset($_GET['export']) && $_GET['export'] === 'orders') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['رقم الطلب', 'الزبون', 'الهاتف', 'العنوان', 'الإجمالي', 'الكوبون', 'الخصم', 'الحالة', 'التاريخ']);
    $rows = q('SELECT o.*, u.username FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC')->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            $r['username'],
            $r['phone'],
            $r['address'],
            $r['total'],
            $r['coupon_code'] ?? '',
            $r['discount_amount'] ?? 0,
            $r['status'],
            $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

// حفظ منتج (إضافة أو تعديل)
if (isset($_POST['save'])) {
    $id = (int)post('id');
    $name = post('name', 100);
    $category = post('category', 50) ?: 'بن يمني';
    if ($name === '') done('اسم المنتج مطلوب', 'error');

    // مسار الصورة الحالية يؤخذ من القاعدة لا من المتصفح
    $img = q('SELECT image FROM products WHERE id=?', [$id])->fetchColumn() ?: 'images/beans.jpg';

    if (($_FILES['image']['error'] ?? 4) === 1) done('حجم الصورة كبير', 'error');
    if (!empty($_FILES['image']['tmp_name'])) {
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['image']['tmp_name']);
        if (!isset($types[$type]) || $_FILES['image']['size'] > 2000000) {
            done('الصورة يجب أن تكون JPG أو PNG أو WEBP وأقل من 2MB', 'error');
        }
        $uploadDir = __DIR__ . '/../images/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        $img = 'images/uploads/' . bin2hex(random_bytes(8)) . '.' . $types[$type];
        if (!move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/../' . $img)) {
            done('تعذر رفع الصورة', 'error');
        }
    }

    $desc = post('description', 1000);
    $price = max(0, min(999999, (float)post('price')));
    $stock = max(0, min(1000000, (int)post('stock')));

    try {
        if ($id) {
            q('UPDATE products SET name=?, category=?, description=?, price=?, stock=?, image=? WHERE id=?',
              [$name, $category, $desc, $price, $stock, $img, $id]);
        } else {
            q('INSERT INTO products (name, category, description, price, stock, image) VALUES (?,?,?,?,?,?)',
              [$name, $category, $desc, $price, $stock, $img]);
        }
    } catch (PDOException $e) {
        // fallback إن لم يُضف عمود category بعد في قاعدة البيانات
        if ($id) {
            q('UPDATE products SET name=?, description=?, price=?, stock=?, image=? WHERE id=?',
              [$name, $desc, $price, $stock, $img, $id]);
        } else {
            q('INSERT INTO products (name, description, price, stock, image) VALUES (?,?,?,?,?)',
              [$name, $desc, $price, $stock, $img]);
        }
    }
    done('تم حفظ المنتج');
}

if (isset($_POST['del_product'])) {
    q('DELETE FROM products WHERE id=?', [(int)$_POST['del_product']]);
    done('تم حذف المنتج');
}

// تحديث حالة الطلب مع إرجاع المخزون عند الإلغاء
if (isset($_POST['status'])) {
    $oid = (int)post('oid');
    $st = post('status');
    if (!in_array($st, ['جديد', 'قيد التجهيز', 'تم الشحن', 'تم التسليم', 'ملغي'], true)) {
        done('حالة غير صحيحة', 'error');
    }
    try {
        $db->beginTransaction();
        $changed = q("UPDATE orders SET status=? WHERE id=? AND status<>'ملغي'", [$st, $oid])->rowCount();
        if ($changed && $st === 'ملغي') {
            foreach (q('SELECT product_id, qty FROM order_items WHERE order_id=?', [$oid])->fetchAll() as $it) {
                if ($it['product_id']) {
                    q('UPDATE products SET stock=stock+? WHERE id=?', [(int)$it['qty'], (int)$it['product_id']]);
                }
            }
        }
        $db->commit();
        done($changed ? 'تم تحديث الطلب' : 'لم يتغير شيء (الطلب ملغي أو غير موجود)', $changed ? 'success' : 'info');
    } catch (Throwable $e) {
        $db->rollBack();
        done('تعذر تحديث حالة الطلب', 'error');
    }
}

// إدارة كوبونات الخصم
if (isset($_POST['save_coupon'])) {
    $code = strtoupper(post('code', 40));
    $type = post('discount_type') === 'fixed' ? 'fixed' : 'percent';
    $val = max(0.01, (float)post('discount_value'));
    $minOrder = max(0.0, (float)post('min_order'));
    $maxUsesRaw = (int)post('max_uses');
    $maxUses = $maxUsesRaw > 0 ? $maxUsesRaw : null;
    $expiresRaw = trim((string)($_POST['expires_at'] ?? ''));
    $expiresAt = $expiresRaw !== '' ? str_replace('T', ' ', $expiresRaw) . ':00' : null;

    if ($code === '') done('أدخل رمز الكوبون', 'error');
    if ($type === 'percent' && $val > 100) done('نسبة الخصم لا يمكن أن تتجاوز 100%', 'error');

    try {
        q('INSERT INTO coupons (code, discount_type, discount_value, min_order, expires_at, max_uses, active)
           VALUES (?,?,?,?,?,?,1)
           ON DUPLICATE KEY UPDATE discount_type=VALUES(discount_type), discount_value=VALUES(discount_value),
           min_order=VALUES(min_order), expires_at=VALUES(expires_at), max_uses=VALUES(max_uses), active=1',
          [$code, $type, $val, $minOrder, $expiresAt, $maxUses]);
        done('تم حفظ الكوبون');
    } catch (PDOException $e) {
        done('تأكد من إنشاء جدول coupons في قاعدة البيانات أولاً', 'error');
    }
}

if (isset($_POST['toggle_coupon'])) {
    q('UPDATE coupons SET active = IF(active=1, 0, 1) WHERE id=?', [(int)$_POST['toggle_coupon']]);
    done('تم تحديث حالة الكوبون');
}

if (isset($_POST['del_coupon'])) {
    q('DELETE FROM coupons WHERE id=?', [(int)$_POST['del_coupon']]);
    done('تم حذف الكوبون');
}

// الرد على رسائل الزوار
if (isset($_POST['reply_msg'])) {
    $mid = (int)post('mid');
    $reply = post('reply', 1500);
    if ($mid <= 0 || $reply === '') {
        done('اكتب نص الرد أولاً', 'error');
    }
    try {
        q('UPDATE messages SET admin_reply=?, replied_at=CURRENT_TIMESTAMP WHERE id=?', [$reply, $mid]);
        done('تم حفظ الرد على الرسالة');
    } catch (PDOException $e) {
        done('أضف عمودي admin_reply و replied_at إلى جدول messages أولاً', 'error');
    }
}

if (isset($_POST['del_msg'])) {
    q('DELETE FROM messages WHERE id=?', [(int)post('del_msg')]);
    done('تم حذف الرسالة');
}

if (isset($_POST['del_user'])) {
    q("DELETE FROM users WHERE id=? AND role='customer'", [(int)$_POST['del_user']]);
    done('تم حذف الزبون');
}

// إضافة مدير جديد: متاحة للمدير فقط
if (isset($_POST['add_admin'])) {
    $n = post('username', 50);
    $pw = post('password', 72);
    if (mb_strlen($n) < 3 || strlen($pw) < 6) done('الاسم 3 أحرف على الأقل وكلمة المرور 6', 'error');
    if (q('SELECT 1 FROM users WHERE username=?', [$n])->fetch()) done('الاسم مستخدم من قبل', 'error');
    q("INSERT INTO users (username,password,role) VALUES (?,?,'admin')", [$n, password_hash($pw, PASSWORD_DEFAULT)]);
    done('تمت إضافة المدير');
}

$edit = q('SELECT * FROM products WHERE id=?', [(int)($_GET['edit'] ?? 0)])->fetch()
    ?: ['id' => 0, 'name' => '', 'category' => 'بن يمني', 'description' => '', 'price' => '', 'stock' => '', 'image' => ''];

$lowStockCount = (int)q('SELECT COUNT(*) FROM products WHERE stock < 5')->fetchColumn();
$coupons = [];
try {
    $coupons = q('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
} catch (PDOException $e) {
    $coupons = [];
}

page_top('لوحة المدير', '../');
?>

<div class="stats">
  <div><?=icon('box')?><b><?=q('SELECT COUNT(*) FROM products')->fetchColumn()?></b><span>المنتجات</span></div>
  <div><?=icon('cart')?><b><?=q('SELECT COUNT(*) FROM orders')->fetchColumn()?></b><span>الطلبات</span></div>
  <div><?=icon('user')?><b><?=q("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn()?></b><span>الزبائن</span></div>
  <div><?=icon('cup')?><b><?=number_format((float)q("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='تم التسليم'")->fetchColumn(), 2)?></b><span>المبيعات $</span></div>
</div>

<?php if ($lowStockCount > 0): ?>
  <p class="flash flash-info">تنبيه: يوجد <?=$lowStockCount?> منتج بمخزون أقل من 5 وحدات.</p>
<?php endif; ?>

<form class="box" method="post" action="index.php" enctype="multipart/form-data">
  <?=csrf()?>
  <h2><?=$edit['id'] ? 'تعديل منتج' : 'إضافة منتج'?></h2>
  <input type="hidden" name="id" value="<?=$edit['id']?>">
  <input name="name" placeholder="اسم المنتج" value="<?=e($edit['name'])?>" required>
  <input name="category" placeholder="التصنيف (مثال: بن مطري)" value="<?=e($edit['category'] ?? 'بن يمني')?>">
  <textarea name="description" placeholder="الوصف"><?=e($edit['description'])?></textarea>
  <input type="number" step="0.01" min="0" name="price" placeholder="السعر $" value="<?=e($edit['price'])?>" required>
  <input type="number" min="0" name="stock" placeholder="المخزون" value="<?=e($edit['stock'])?>" required>
  <input type="file" name="image" accept="image/*">
  <button class="btn" name="save">حفظ المنتج</button>
</form>

<h2><?=icon('box')?> المنتجات</h2>
<div class="scroll">
  <table>
    <?php foreach (q('SELECT * FROM products ORDER BY id DESC') as $p): ?>
      <tr>
        <td><?=e($p['name'])?> <small>(<?=e($p['category'] ?? 'بن يمني')?>)</small></td>
        <td><?=$p['price']?> $</td>
        <td><?=(int)$p['stock'] < 5 ? '<strong style="color:var(--cherry)">مخزون منخفض: ' . (int)$p['stock'] . '</strong>' : 'مخزون ' . (int)$p['stock']?></td>
        <td><a href="?edit=<?=$p['id']?>">تعديل</a></td>
        <td>
          <form method="post" onsubmit="return confirm('حذف المنتج؟')">
            <?=csrf()?>
            <button class="link" name="del_product" value="<?=$p['id']?>">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<h2>كوبونات الخصم</h2>
<form class="box" method="post">
  <?=csrf()?>
  <input name="code" placeholder="رمز الكوبون (مثال: YEMEN15)" required>
  <select name="discount_type">
    <option value="percent">نسبة مئوية (%)</option>
    <option value="fixed">مبلغ ثابت ($)</option>
  </select>
  <input type="number" step="0.01" min="0.01" name="discount_value" placeholder="قيمة الخصم" required>
  <input type="number" step="0.01" min="0" name="min_order" placeholder="الحد الأدنى للطلب ($)" value="0">
  <input type="number" min="0" name="max_uses" placeholder="حد الاستخدام (0 = غير محدود)">
  <input type="datetime-local" name="expires_at" aria-label="تاريخ الانتهاء">
  <button class="btn" name="save_coupon">حفظ الكوبون</button>
</form>
<?php if ($coupons): ?>
  <div class="scroll">
    <table>
      <tr><th>الكود</th><th>الخصم</th><th>الاستخدام</th><th>الحالة</th><th></th></tr>
      <?php foreach ($coupons as $cp): ?>
        <tr>
          <td><strong><?=e($cp['code'])?></strong></td>
          <td><?=$cp['discount_type'] === 'percent' ? e($cp['discount_value']) . '%' : e($cp['discount_value']) . ' $'?></td>
          <td><?=(int)$cp['used_count']?><?=$cp['max_uses'] ? ' / ' . (int)$cp['max_uses'] : ''?></td>
          <td><?=$cp['active'] ? 'مفعل' : 'معطل'?></td>
          <td>
            <form method="post" style="display:inline"><?=csrf()?><button class="link" name="toggle_coupon" value="<?=$cp['id']?>">تبديل</button></form>
            <form method="post" style="display:inline" onsubmit="return confirm('حذف الكوبون؟')"><?=csrf()?><button class="link" name="del_coupon" value="<?=$cp['id']?>">حذف</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<h2><?=icon('cart')?> الطلبات <a class="btn" href="?export=orders" style="font-size:.9rem;padding:4px 12px">تصدير CSV</a></h2>
<div class="scroll">
  <table>
    <?php foreach (q('SELECT o.*,u.username FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC')->fetchAll() as $o): ?>
      <tr>
        <td>
          #<?=$o['id']?> <?=e($o['username'])?><br>
          <?=e($o['phone'])?> - <?=e($o['address'])?>
          <?php if (!empty($o['coupon_code'])): ?>
            <br><small>كوبون: <?=e($o['coupon_code'])?> (-<?=number_format((float)($o['discount_amount'] ?? 0), 2)?> $)</small>
          <?php endif; ?>
        </td>
        <td>
          <?php foreach (q('SELECT * FROM order_items WHERE order_id=?', [$o['id']]) as $i): ?>
            <?=e($i['name'])?> × <?=(int)$i['qty']?><br>
          <?php endforeach; ?>
        </td>
        <td><?=number_format((float)$o['total'], 2)?> $</td>
        <td>
          <form method="post">
            <?=csrf()?>
            <input type="hidden" name="oid" value="<?=$o['id']?>">
            <select name="status">
              <?php foreach (['جديد', 'قيد التجهيز', 'تم الشحن', 'تم التسليم', 'ملغي'] as $st): ?>
                <option <?=$st === $o['status'] ? 'selected' : ''?>><?=$st?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn">تحديث</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<h2><?=icon('user')?> الزبائن</h2>
<div class="scroll">
  <table>
    <?php foreach (q("SELECT * FROM users WHERE role='customer'")->fetchAll() as $c): ?>
      <tr>
        <td><?=e($c['username'])?></td>
        <td><?=e($c['phone'])?></td>
        <td>
          <form method="post" onsubmit="return confirm('حذف الزبون وطلباته؟')">
            <?=csrf()?>
            <button class="link" name="del_user" value="<?=$c['id']?>">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<h2><?=icon('mail')?> رسائل الزوار</h2>
<div class="scroll">
  <table>
    <tr><th>المرسل</th><th>الرسالة والرد</th><th>إجراء</th></tr>
    <?php foreach (q('SELECT * FROM messages ORDER BY id DESC')->fetchAll() as $m): ?>
      <tr>
        <td>
          <strong><?=e($m['name'])?></strong><br>
          <small><?=e($m['phone'])?></small><br>
          <small><?=$m['created_at']?></small>
        </td>
        <td>
          <p><?=nl2br(e($m['body']))?></p>
          <?php if (!empty($m['admin_reply'])): ?>
            <div class="box" style="background:#f5f2eb;margin:8px 0;padding:10px">
              <strong>رد الإدارة:</strong>
              <p><?=nl2br(e($m['admin_reply']))?></p>
              <small>بتاريخ: <?=e($m['replied_at'] ?? '')?></small>
            </div>
          <?php endif; ?>
          <form method="post" style="margin-top:6px">
            <?=csrf()?>
            <input type="hidden" name="mid" value="<?=(int)$m['id']?>">
            <textarea name="reply" rows="2" placeholder="اكتب ردك على الرسالة..." required><?=e($m['admin_reply'] ?? '')?></textarea>
            <button class="btn" name="reply_msg" style="margin-top:4px">حفظ الرد</button>
          </form>
        </td>
        <td>
          <form method="post" onsubmit="return confirm('حذف الرسالة؟')">
            <?=csrf()?>
            <button class="link" name="del_msg" value="<?=(int)$m['id']?>">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<form class="box" method="post">
  <?=csrf()?>
  <h2>إضافة مدير جديد</h2>
  <input name="username" placeholder="اسم المستخدم" required>
  <input type="password" name="password" placeholder="كلمة المرور" minlength="6" required>
  <button class="btn" name="add_admin">إضافة</button>
</form>

<?php page_end();
