<?php
// إعدادات الاتصال. على الاستضافة أنشئ config.local.php (لا يُرفع إلى GitHub) بنفس الشكل
if (file_exists(__DIR__.'/config.local.php')) return require __DIR__.'/config.local.php';
return ['host'=>'localhost','db'=>'yemen_coffee_store_db','user'=>'root','pass'=>''];
