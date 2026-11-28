<?php
declare(strict_types=1);
require __DIR__ . '/config.php';
date_default_timezone_set('Asia/Dhaka');
mb_internal_encoding('UTF-8');

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
session_name('tbsess');
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function db(): PDO {
    static $db;
    if ($db) return $db;
    $found = glob(__DIR__ . '/data/db-*.sqlite');
    $file = $found[0] ?? __DIR__ . '/data/db-' . bin2hex(random_bytes(12)) . '.sqlite';
    $db = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec("
    CREATE TABLE IF NOT EXISTS teachers(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, phone TEXT, email TEXT, gender TEXT,
      district TEXT, area TEXT, university TEXT, department TEXT, degree TEXT, ssc TEXT, hsc TEXT, experience TEXT,
      subjects TEXT, classes TEXT, medium TEXT, mode TEXT, salary TEXT, about TEXT, photo TEXT NOT NULL,
      status TEXT DEFAULT 'pending', verified INTEGER DEFAULT 0, created TEXT);
    CREATE TABLE IF NOT EXISTS tuitions(id INTEGER PRIMARY KEY AUTOINCREMENT, guardian TEXT, phone TEXT, address TEXT,
      district TEXT, area TEXT, class TEXT, medium TEXT, subjects TEXT, days TEXT, salary TEXT, tutor_gender TEXT,
      student_gender TEXT, mode TEXT, details TEXT, status TEXT DEFAULT 'pending', created TEXT);
    CREATE TABLE IF NOT EXISTS requests(id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT, target INTEGER, name TEXT,
      phone TEXT, teacher_code TEXT, message TEXT, done INTEGER DEFAULT 0, created TEXT);
    CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS hits(ip TEXT, kind TEXT, at INTEGER);
    ");
    return $db;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function setting(string $k, string $d = ''): string { $v = q('SELECT v FROM settings WHERE k=?', [$k])->fetchColumn(); return $v === false ? $d : $v; }
function code(string $prefix, $id): string { return $prefix . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT); }
function in(string $k, int $max = 200, ?array $src = null): string {
    $src ??= $_POST;
    $v = $src[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_ok(): bool { return is_string($_POST['csrf'] ?? null) && hash_equals(csrf(), $_POST['csrf']); }
function go(string $url): never { header('Location: ' . $url); exit; }

/** একই IP থেকে অতিরিক্ত submit আটকানো */
function too_many(string $kind, int $limit, int $seconds): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    q('DELETE FROM hits WHERE at < ?', [time() - 86400]);
    return (int)q('SELECT COUNT(*) FROM hits WHERE ip=? AND kind=? AND at>?', [$ip, $kind, time() - $seconds])->fetchColumn() >= $limit;
}
function hit(string $kind): void { q('INSERT INTO hits VALUES(?,?,?)', [$_SERVER['REMOTE_ADDR'] ?? '', $kind, time()]); }

/** বাংলা সংখ্যা, ফাঁকা, +88 বাদ দিয়ে 01XXXXXXXXX বানায় */
function norm_phone(string $p): string {
    $p = strtr($p, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
    return preg_replace('/^\+?88(?=01)/', '', preg_replace('/[\s-]/', '', $p));
}
function valid_phone(string $p): bool { return (bool)preg_match('/^(\+?88)?01[3-9]\d{8}$/', preg_replace('/[\s-]/', '', $p)); }

/** ছবি যাচাই করে 600x600 JPG বানিয়ে save করে। ভুল হলে RuntimeException */
function save_photo(?array $f): string {
    if (!$f || !is_int($f['error'] ?? null) || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('ছবি দেওয়া বাধ্যতামূলক।');
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > 8 * 1024 * 1024) throw new RuntimeException('ছবিটি অনেক বড়। 8MB-এর ছোট ছবি দিন।');
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('ছবি upload হয়নি, আবার চেষ্টা করুন।');
    $i = @getimagesize($f['tmp_name']);
    if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('শুধু JPG, PNG বা WEBP ছবি দিন।');
    if ($i[0] < 150 || $i[1] < 150 || $i[0] * $i[1] > 40000000) throw new RuntimeException('ছবির মাপ ঠিক নেই (কমপক্ষে 150×150)।');
    $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$src) throw new RuntimeException('ছবিটি পড়া যাচ্ছে না, অন্য ছবি দিন।');
    if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (@exif_read_data($f['tmp_name']))['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) $src = imagerotate($src, $angle, 0);
    }
    $w = imagesx($src); $h = imagesy($src); $s = min($w, $h);
    $out = imagecreatetruecolor(600, 600);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    // লম্বা ছবিতে মুখ উপরের দিকে থাকে, তাই উপর ঘেঁষে crop
    imagecopyresampled($out, $src, 0, 0, intdiv($w - $s, 2), intdiv($h - $s, 4), 600, 600, $s, $s);
    $name = bin2hex(random_bytes(16)) . '.jpg';
    if (!imagejpeg($out, __DIR__ . '/uploads/' . $name, 85)) throw new RuntimeException('ছবি save হয়নি। uploads ফোল্ডারের permission দেখুন।');
    return $name;
}

const DISTRICTS = ['Bagerhat','Bandarban','Barguna','Barishal','Bhola','Bogura','Brahmanbaria','Chandpur','Chapai Nawabganj','Chattogram','Chuadanga',"Cox's Bazar",'Cumilla','Dhaka','Dinajpur','Faridpur','Feni','Gaibandha','Gazipur','Gopalganj','Habiganj','Jamalpur','Jashore','Jhalokathi','Jhenaidah','Joypurhat','Khagrachhari','Khulna','Kishoreganj','Kurigram','Kushtia','Lakshmipur','Lalmonirhat','Madaripur','Magura','Manikganj','Meherpur','Moulvibazar','Munshiganj','Mymensingh','Naogaon','Narail','Narayanganj','Narsingdi','Natore','Netrokona','Nilphamari','Noakhali','Pabna','Panchagarh','Patuakhali','Pirojpur','Rajbari','Rajshahi','Rangamati','Rangpur','Satkhira','Shariatpur','Sherpur','Sirajganj','Sunamganj','Sylhet','Tangail','Thakurgaon'];
const MEDIUMS = ['Bangla Medium','English Medium','English Version','Madrasa'];
const GENDERS = ['পুরুষ','মহিলা'];
const MODES = ['Home Tutoring','Online','দুটোই'];

function opts(array $list, string $sel = '', string $first = 'বাছাই করুন'): string {
    $h = '<option value="">' . e($first) . '</option>';
    foreach ($list as $o) $h .= '<option' . ($o === $sel ? ' selected' : '') . '>' . e($o) . '</option>';
    return $h;
}
function head(string $title, string $active = '', bool $admin = false): void {
    $nav = ['home' => 'Home', 'teachers' => 'Teacher Search', 'tuitions' => 'Tuition Search', 'teacher-join' => 'Teacher Join', 'guardian-join' => 'Guardian Join'];
    echo '<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . e($title) . ' | Tuition Bangladesh</title>' . ($admin ? '<meta name="robots" content="noindex,nofollow">' : '');
    echo '<link rel="icon" href="assets/icon.png"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header><div class="wrap bar"><a class="brand" href="index.php"><img src="assets/logo.jpg" alt="Tuition Bangladesh logo"><span>Tuition <b>Bangladesh</b></span></a><nav>';
    if ($admin) echo '<a href="index.php">ওয়েবসাইট দেখুন</a>';
    else foreach ($nav as $k => $v) echo '<a href="index.php?p=' . $k . '"' . ($k === $active ? ' class="on" aria-current="page"' : '') . '>' . $v . '</a>';
    echo '</nav></div></header><main class="wrap">';
}
function foot(): void {
    echo '</main><footer><div class="wrap"><b>Tuition Bangladesh</b>';
    $p = setting('phone'); $w = setting('whatsapp'); $f = setting('facebook');
    if ($p) echo '<span>ফোন: <a href="tel:' . e($p) . '">' . e($p) . '</a></span>';
    if ($w) echo '<span>WhatsApp: <a href="https://wa.me/' . e(preg_replace('/^0/', '880', preg_replace('/\D/', '', $w))) . '">' . e($w) . '</a></span>';
    if (str_starts_with($f, 'https://')) echo '<span><a href="' . e($f) . '" rel="noopener">Facebook Page</a></span>';
    echo '<span>© ' . date('Y') . '</span></div></footer></body></html>';
}
