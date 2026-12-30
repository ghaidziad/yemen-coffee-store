# متجر قهوة اليمن (PHP + MySQL)
## التشغيل على جهازك (XAMPP)
1. انسخ المجلد إلى `htdocs` وشغّل Apache و MySQL.
2. من phpMyAdmin (تبويب Import) استورد `database.sql`، وسينشئ قاعدة `yemen_coffee_store_db` تلقائياً. يتطلب PHP 7.4 أو أحدث.
3. افتح `http://localhost/yemen-coffee`

المدير: `ghyad` / `ggg123` (غيّرها من صفحة «حسابي» فوراً).
## الرفع إلى GitHub
أنشئ مستودعاً، ثم Add file ← Upload files واسحب محتويات المجلد، ثم Commit.
## رابط للموقع
**GitHub Pages لا يشغّل PHP.** استخدم استضافة تدعم PHP و MySQL (مثل InfinityFree):
أنشئ قاعدة، واخترها ثم استورد `database_hosting.sql`، ارفع الملفات إلى `htdocs`، ثم أنشئ `config.local.php`:

```php
<?php return ['host'=>'...','db'=>'...','user'=>'...','pass'=>'...'];
```
