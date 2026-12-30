<?php
require 'includes/init.php';

$s   = mb_substr(trim((string)filter_input(INPUT_GET, 's', FILTER_UNSAFE_RAW)), 0, 100);
$cat = mb_substr(trim((string)filter_input(INPUT_GET, 'cat', FILTER_UNSAFE_RAW)), 0, 100);

$categories = q(
    "SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category <> '' ORDER BY category ASC"
)->fetchAll(PDO::FETCH_COLUMN);

$sql = 'SELECT p.*, COALESCE(AVG(r.rating), 0) AS avg_rating, COUNT(r.id) AS review_count
        FROM products p
        LEFT JOIN reviews r ON r.product_id = p.id
        WHERE (p.name LIKE ? OR p.description LIKE ?)';
$like = "%$s%";
$params = [$like, $like];

if ($cat !== '') {
    $sql .= ' AND p.category = ?';
    $params[] = $cat;
}
$sql .= ' GROUP BY p.id ORDER BY p.id DESC';

$list = q($sql, $params)->fetchAll();
page_top('الرئيسية');
?>

<section class="hero">
  <div>
    <h1>بن يمني من المدرجات إلى فنجانك</h1>
    <p>مطري وحرازي وخولاني، مختارة بعناية للسوق المحلي والتصدير.</p>
    <a class="btn" href="#products">تسوّق الآن</a>
  </div>
  <img class="arch" src="images/farm.jpg" alt="مزرعة بن يمني">
</section>

<h2 id="products"><?=icon('box')?> منتجاتنا</h2>
<form class="search" method="get">
  <input name="s" value="<?=e($s)?>" placeholder="ابحث عن نوع البن أو الوصف">
  <select name="cat" aria-label="التصنيف">
    <option value="">كل التصنيفات</option>
    <?php foreach ($categories as $c): ?>
      <option value="<?=e($c)?>" <?=$cat === $c ? 'selected' : ''?>><?=e($c)?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn"><?=icon('search')?> بحث</button>
</form>

<div class="grid">
<?php foreach ($list as $p): ?>
  <article>
    <img class="arch" src="<?=e($p['image'] ?: 'images/beans.jpg')?>" alt="<?=e($p['name'])?>">
    <small><?=e($p['category'] ?: 'بن يمني')?></small>
    <h3><a href="product.php?id=<?=(int)$p['id']?>"><?=e($p['name'])?></a></h3>
    <p>★ <?=number_format((float)$p['avg_rating'], 1)?> (<?=(int)$p['review_count']?> تقييم)</p>
    <p><?=e($p['description'])?></p>
    <b><?=number_format((float)$p['price'], 2)?> $</b>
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
  </article>
<?php endforeach; ?>
<?php if (!$list): ?>
  <p>لا توجد منتجات مطابقة.</p>
<?php endif; ?>
</div>
<?php page_end();
