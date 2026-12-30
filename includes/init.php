<?php
// ملف مشترك: الجلسة والاتصال بالقاعدة ودوال مساعدة
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$c = require __DIR__ . '/../config.php';
try {
    $db = new PDO(
        "mysql:host={$c['host']};dbname={$c['db']};charset=utf8mb4",
        $c['user'],
        $c['pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $ex) {
    exit('تعذر الاتصال بقاعدة البيانات. راجع config.php واستورد database.sql');
}

// استعلام مُجهّز (يحمي من حقن SQL)
function q($sql, $args = []) {
    global $db;
    $s = $db->prepare($sql);
    $s->execute($args);
    return $s;
}

// تنظيف النص قبل عرضه (يحمي من XSS)
function e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function go($url) {
    header("Location: $url");
    exit;
}

// رسائل فلاش مع دعم النوع (success | error | info)
function flash($m, $type = 'success') {
    $allowed = ['success', 'error', 'info'];
    $type = in_array($type, $allowed, true) ? $type : 'success';
    $_SESSION['flash'] = ['msg' => (string)$m, 'type' => $type];
}

// المستخدم الحالي من القاعدة
function user() {
    if (empty($_SESSION['uid'])) return false;
    static $cachedUser = null;
    if ($cachedUser !== null) return $cachedUser;
    $cachedUser = q('SELECT * FROM users WHERE id=?', [(int)$_SESSION['uid']])->fetch();
    return $cachedUser;
}

// قراءة حقل من النموذج بأمان: نص فقط، بدون فراغات، وبطول محدد
function post($k, $max = 255) {
    $v = $_POST[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

// أي خطأ غير متوقع: نسجله في الخادم ونعرض رسالة مفهومة
set_exception_handler(function ($ex) {
    error_log($ex);
    http_response_code(500);
    exit('حدث خطأ، حاول مرة أخرى');
});

// حماية CSRF: كل نموذج POST يحمل رمزاً سرياً
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function csrf() {
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    exit('انتهت صلاحية الصفحة، أعد المحاولة');
}

// أيقونات SVG مدمجة (تعمل بدون إنترنت)
function icon($n) {
    $p = [
        'cup'    => '<path d="M4 8h13v5a6 6 0 0 1-6 6H10a6 6 0 0 1-6-6zM17 9h1a3 3 0 0 1 0 6h-1M8 2v3M12 2v3"/>',
        'cart'   => '<path d="M3 4h2l3 11h10l3-8H6"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/>',
        'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-9 15-9 16 0"/>',
        'mail'   => '<path d="M3 5h18v14H3zM3 6l9 7 9-7"/>',
        'gear'   => '<path d="M4 6h16M4 12h16M4 18h16M9 4v4M15 10v4M8 16v4"/>',
        'box'    => '<path d="M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M16 16l5 5"/>',
        'out'    => '<path d="M10 4H4v16h6M16 8l4 4-4 4M9 12h11"/>',
    ];
    $svg = $p[$n] ?? $p['box'];
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . $svg . '</svg>';
}

// رأس الصفحة وتذييلها. $root = المسار إلى جذر المشروع
function page_top($title, $root = '') {
    $u = user();
    $n = array_sum($_SESSION['cart'] ?? []);
    $cssPath = __DIR__ . '/../' . ltrim($root, '/') . 'assets/style.css';
    $cssVer = file_exists($cssPath) ? filemtime($cssPath) : 1;
    ?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> | قهوة اليمن</title>
<link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
<link href="<?=e($root)?>assets/style.css?v=<?=$cssVer?>" rel="stylesheet"></head><body>
<header>
  <a class="logo" href="<?=e($root)?>index.php"><?=icon('cup')?> قهوة اليمن</a>
  <nav>
    <a href="<?=e($root)?>index.php#products"><?=icon('box')?> المنتجات</a>
    <a href="<?=e($root)?>cart.php"><?=icon('cart')?> السلة (<?=(int)$n?>)</a>
    <a href="<?=e($root)?>contact.php"><?=icon('mail')?> تواصل معنا</a>
    <?php if ($u): ?>
      <a href="<?=e($root)?>account.php"><?=icon('user')?> حسابي</a>
      <?php if (($u['role'] ?? '') === 'admin'): ?>
        <a href="<?=e($root)?>admin/index.php"><?=icon('gear')?> لوحة المدير</a>
      <?php endif; ?>
      <form method="post" action="<?=e($root)?>auth.php"><?=csrf()?><button class="link" name="logout"><?=icon('out')?> خروج (<?=e($u['username'])?>)</button></form>
    <?php else: ?>
      <a href="<?=e($root)?>auth.php"><?=icon('user')?> دخول / تسجيل</a>
    <?php endif; ?>
  </nav>
</header><main>
<?php
if (!empty($_SESSION['flash'])) {
    $fl = $_SESSION['flash'];
    $msg = is_array($fl) ? ($fl['msg'] ?? '') : (string)$fl;
    $type = is_array($fl) ? ($fl['type'] ?? 'success') : 'success';
    echo '<p class="flash flash-' . e($type) . '">' . e($msg) . '</p>';
    unset($_SESSION['flash']);
}
}
function calc_coupon($code, $subtotal) {
    $code = strtoupper(trim((string)$code));
    if ($code === '') return [null, 0.0, ''];

    $c = q('SELECT * FROM coupons WHERE code=? AND active=1', [$code])->fetch();
    if (!$c) return [null, 0.0, 'كود الخصم غير صحيح أو غير مفعل'];
    if (!empty($c['expires_at']) && strtotime($c['expires_at']) < time()) {
        return [null, 0.0, 'انتهت صلاحية كود الخصم'];
    }
    if ($c['max_uses'] !== null && (int)$c['used_count'] >= (int)$c['max_uses']) {
        return [null, 0.0, 'تم استنفاد عدد مرات استخدام الكود'];
    }
    if ($subtotal < (float)$c['min_order']) {
        return [null, 0.0, 'الحد الأدنى للطلب لتطبيق الكود هو ' . number_format((float)$c['min_order'], 2) . ' $'];
    }

    $discount = $c['discount_type'] === 'percent'
        ? ($subtotal * ((float)$c['discount_value'] / 100))
        : (float)$c['discount_value'];

    $discount = min($subtotal, max(0.0, round($discount, 2)));
    return [$c, $discount, ''];
}
function is_in_wishlist($productId) {
    $u = user();
    if (!$u) return false;
    return (bool)q('SELECT 1 FROM wishlists WHERE user_id=? AND product_id=?', [(int)$u['id'], (int)$productId])->fetchColumn();
}



function page_end() {
    echo '</main><footer>قهوة اليمن — تجارة وتصدير وتوريد البن اليمني</footer></body></html>';
}
