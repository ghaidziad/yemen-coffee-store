<?php
require 'includes/init.php';

$id = (int)($_GET['id'] ?? 0);
$p = q('SELECT * FROM products WHERE id=?', [$id])->fetch();
if (!$p) {
    flash('المنتج غير موجود', 'error');
    go('index.php');
}

// 1. إضافة أو تحديث تقييم المنتج
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_review'])) {
    $u = user();
    if (!$u) {
        flash('سجّل الدخول لإضافة تقييم', 'info');
        go("product.php?id=$id");
    }

    $rating = max(1, min(5, (int)post('rating')));
    $comment = post('comment', 600);

    if ($comment === '') {
        flash('اكتب تعليقاً قبل الإرسال', 'error');
    } else {
        q(
            'INSERT INTO reviews (product_id, user_id, rating, comment) VALUES (?,?,?,?)
             ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment), created_at=CURRENT_TIMESTAMP',
            [$id, $u['id'], $rating, $comment]
        );
        flash('تم حفظ تقييمك بنجاح');
    }
    go("product.php?id=$id");
}

// 2. تبديل حالة المنتج في المفضلة (مستقل عن التقييم)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_wish'])) {
    $u = user();
    if (!$u) {
        flash('سجّل الدخول لحفظ المنتجات في المفضلة', 'info');
        go('auth.php');
    }

    try {
        $exists = q('SELECT id FROM wishlists WHERE user_id=? AND product_id=?', [(int)$u['id'], $id])->fetchColumn();
        if ($exists) {
            q('DELETE FROM wishlists WHERE id=?', [(int)$exists]);
            flash('تمت إزالة المنتج من المفضلة', 'info');
        } else {
            q('INSERT INTO wishlists (user_id, product_id) VALUES (?,?)', [(int)$u['id'], $id]);
            flash('تمت إضافة المنتج إلى المفضلة');
        }
    } catch (PDOException $e) {
        flash('تعذر تحديث المفضلة حالياً', 'error');
    }
    go("product.php?id=$id");
}

$stats = q('SELECT COALESCE(AVG(rating),0) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE product_id=?', [$id])->fetch();
$reviews = q('SELECT r.*, u.username FROM reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? ORDER BY r.id DESC', [$id])->fetchAll();

$inWish = false;
if ($u = user()) {
    try {
        $inWish = function_exists('is_in_wishlist')
            ? is_in_wishlist($id)
            : (bool)q('SELECT 1 FROM wishlists WHERE user_id=? AND product_id=?', [(int)$u['id'], $id])->fetchColumn();
    } catch (PDOException $e) {
        $inWish = false;
    }
}

page_top($p['name']);
?>

<section class="hero">
  <img class="arch" src="<?=e($p['image'] ?: 'images/beans.jpg')?>" alt="<?=e($p['name'])?>">
  <div>
    <small><?=e($p['category'] ?? 'بن يمني')?></small>
    <h1><?=e($p['name'])?></h1>
    <p>التقييم: ★ <?=number_format((float)$stats['avg_r'], 1)?> (<?=(int)$stats['cnt']?>)</p>
    <p><?=nl2br(e($p['description']))?></p>
    <h2><?=number_format((float)$p['price'], 2)?> $</h2>

    <?php if ((int)$p['stock'] > 0): ?>
      <form method="post" action="cart.php">
        <?=csrf()?>
        <input type="hidden" name="id" value="<?=(int)$p['id']?>">
        <input type="number" name="qty" value="1" min="1" max="<?=(int)$p['stock']?>" aria-label="الكمية">
        <button class="btn" name="add"><?=icon('cart')?> أضف للسلة</button>
      </form>
    <?php else: ?>
      <p>نفدت الكمية</p>
    <?php endif; ?>

    <form method="post" style="display:inline;margin-top:8px">
      <?=csrf()?>
      <button class="link" name="toggle_wish">
        <?=$inWish ? 'إزالة من المفضلة' : 'أضف إلى المفضلة'?>
      </button>
    </form>
  </div>
</section>

<section class="box">
  <h2>تقييمات الزبائن</h2>
  <?php if (user()): ?>
    <form method="post" class="box">
      <?=csrf()?>
      <label for="rating">التقييم (من 1 إلى 5)</label>
      <select id="rating" name="rating">
        <option value="5">5 - ممتاز</option>
        <option value="4">4 - جيد جداً</option>
        <option value="3">3 - جيد</option>
        <option value="2">2 - مقبول</option>
        <option value="1">1 - ضعيف</option>
      </select>
      <textarea name="comment" rows="3" placeholder="شاركنا رأيك في جودة البن..." required></textarea>
      <button class="btn" name="add_review">إرسال التقييم</button>
    </form>
  <?php else: ?>
    <p><a href="auth.php">سجّل الدخول</a> لكتابة تقييم.</p>
  <?php endif; ?>

  <?php foreach ($reviews as $r): ?>
    <article class="box">
      <strong><?=e($r['username'])?></strong> — ★ <?=(int)$r['rating']?>/5
      <p><?=nl2br(e($r['comment']))?></p>
      <small><?=e($r['created_at'])?></small>
    </article>
  <?php endforeach; ?>
  <?php if (!$reviews): ?>
    <p>لا توجد تقييمات بعد.</p>
  <?php endif; ?>
</section>

<?php page_end();
