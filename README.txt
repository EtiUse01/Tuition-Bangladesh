Tuition Bangladesh — ওয়েবসাইট চালু করার নিয়ম
================================================
দরকার: PHP 8.0 বা নতুন (pdo_sqlite, gd, mbstring সহ), Apache/LiteSpeed hosting (সাধারণ cPanel)।

১. config.php খুলে ADMIN_PASSWORD-এ নিজের password লিখুন (কমপক্ষে ৮ অক্ষর)।
   উদাহরণ:  const ADMIN_PASSWORD = 'এখানে-আপনার-password';
২. cPanel > File Manager > public_html এ ZIP upload করে Extract করুন।
   .htaccess ও .user.ini লুকানো ফাইল — "Show Hidden Files" চালু করে দেখে নিন আছে কিনা।
৩. data এবং uploads ফোল্ডার writable থাকতে হবে (permission 755)।
৪. SSL (https) চালু করুন।
৫. Website: https://আপনার-domain/
   Admin:   https://আপনার-domain/admin.php  (ওয়েবসাইটে এর কোনো link নেই)
৬. Admin > Settings-এ অফিস ফোন নম্বর দিন।

নিরাপত্তা পরীক্ষা: https://আপনার-domain/data/ খুললে "Forbidden" দেখাতে হবে।
Nginx server হলে data ফোল্ডার আলাদাভাবে বন্ধ করতে হবে।

Backup: নিয়মিত data এবং uploads ফোল্ডার download করে রাখুন।
Website update করার সময় এই দুই ফোল্ডার ও config.php মুছবেন না।
