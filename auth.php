<?php
// دخول وإنشاء حساب زبون وخروج
require 'includes/init.php';
if (isset($_POST['logout'])) { $_SESSION=[]; session_destroy(); go('index.php'); }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $name=post('username',50); $pass=post('password',72);
    if (isset($_POST['register'])) {
        if (mb_strlen($name)<3 || strlen($pass)<6) { flash('الاسم 3 أحرف على الأقل وكلمة المرور 6'); go('auth.php'); }
        if (q('SELECT 1 FROM users WHERE username=?',[$name])->fetch()) { flash('الاسم مستخدم من قبل'); go('auth.php'); }
        // الحساب الجديد زبون دائماً وكلمة مروره مشفرة
        q('INSERT INTO users (username,password,phone) VALUES (?,?,?)',[$name,password_hash($pass,PASSWORD_DEFAULT),post('phone',20)]);
    }
    $u=q('SELECT * FROM users WHERE username=?',[$name])->fetch();
    // النوع المختار من القائمة يجب أن يطابق نوع الحساب في القاعدة (التسجيل الجديد زبون دائماً)
    $role = (!isset($_POST['register']) && post('role')==='admin') ? 'admin' : 'customer';
    if ($u && password_verify($pass,$u['password']) && $u['role']===$role) {
        session_regenerate_id(true); $_SESSION['uid']=$u['id'];
        go($u['role']==='admin' ? 'admin/index.php' : 'index.php');
    }
    flash('اسم المستخدم أو كلمة المرور أو نوع الحساب غير صحيح'); go('auth.php');
}
page_top('الدخول'); ?>
<div class="two">
<form class="box" method="post"><?=csrf()?><h2><?=icon('user')?> تسجيل الدخول</h2><label for="role">الدخول كـ</label><select id="role" name="role"><option value="customer">زبون</option><option value="admin">مدير</option></select><input name="username" placeholder="اسم المستخدم" required><input type="password" name="password" placeholder="كلمة المرور" required><button class="btn">دخول</button></form>
<form class="box" method="post"><?=csrf()?><h2><?=icon('user')?> حساب زبون جديد</h2><input name="username" placeholder="اسم المستخدم" required><input name="phone" placeholder="رقم التواصل"><input type="password" name="password" placeholder="كلمة المرور (6 على الأقل)" minlength="6" required><button class="btn" name="register">إنشاء الحساب</button></form>
</div>
<?php page_end();
