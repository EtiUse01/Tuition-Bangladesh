<?php
require __DIR__ . '/lib.php';
$p = in('p', 30, $_GET) ?: 'home';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST)) $errors[] = 'ছবি/ফাইল অনেক বড়। ছোট ছবি দিয়ে আবার চেষ্টা করুন।';
    elseif (!csrf_ok()) $errors[] = 'পেজটি অনেকক্ষণ খোলা ছিল। আবার submit করুন।';
    elseif (in('website') !== '') $errors[] = 'Submit করা যায়নি।';
    elseif (too_many('form', 8, 3600)) $errors[] = 'অনেকবার submit করা হয়েছে। কিছুক্ষণ পর চেষ্টা করুন।';
    else {
        $_POST['phone'] = norm_phone(in('phone', 30));
        $action = in('action');
        $need = function (array $f) use (&$errors) { foreach ($f as $k => $label) if (in($k) === '') $errors[] = "$label দিন।"; };
        if (!valid_phone(in('phone'))) $errors[] = 'সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)।';

        if ($action === 'teacher') {
            $need(['name'=>'নাম','gender'=>'লিঙ্গ','district'=>'জেলা','area'=>'এলাকা','university'=>'শিক্ষা প্রতিষ্ঠান','degree'=>'ডিগ্রি ও বর্ষ','subjects'=>'বিষয়','classes'=>'ক্লাস']);
            if (in('email') && !filter_var(in('email'), FILTER_VALIDATE_EMAIL)) $errors[] = 'Email ঠিক নেই।';
            if (empty($_POST['agree'])) $errors[] = 'তথ্য প্রকাশের সম্মতি দিন।';
            if (q('SELECT 1 FROM teachers WHERE phone=?', [in('phone')])->fetch()) $errors[] = 'এই নম্বরে আগেই আবেদন করা হয়েছে।';
            if (!$errors) {
                try {
                    $photo = save_photo($_FILES['photo'] ?? null);
                    $cols = ['name','phone','email','gender','district','area','university','department','degree','ssc','hsc','experience','subjects','classes','medium','mode','salary','about'];
                    $vals = array_map(fn($c) => in($c, $c === 'about' || $c === 'experience' ? 600 : 150), $cols);
                    q('INSERT INTO teachers(' . implode(',', $cols) . ',photo,created) VALUES(' . str_repeat('?,', count($cols)) . '?,?)', [...$vals, $photo, date('Y-m-d H:i')]);
                    $id = db()->lastInsertId(); hit('form');
                    $_SESSION['ok'] = 'আবেদন জমা হয়েছে। আপনার Teacher ID: ' . code('TB', $id) . ' (লিখে রাখুন)। Admin যাচাই করার পর profile দেখা যাবে।';
                    go('index.php?p=teacher-join');
                } catch (RuntimeException $x) { $errors[] = $x->getMessage(); }
            }
        } elseif ($action === 'guardian') {
            $need(['guardian'=>'নাম','district'=>'জেলা','area'=>'এলাকা','class'=>'ক্লাস','subjects'=>'বিষয়','days'=>'সপ্তাহে কয় দিন','salary'=>'বেতন']);
            if (!$errors) {
                $cols = ['guardian','phone','address','district','area','class','medium','subjects','days','salary','tutor_gender','student_gender','mode','details'];
                $vals = array_map(fn($c) => in($c, $c === 'details' ? 600 : 150), $cols);
                q('INSERT INTO tuitions(' . implode(',', $cols) . ',created) VALUES(' . str_repeat('?,', count($cols)) . '?)', [...$vals, date('Y-m-d H:i')]);
                $id = db()->lastInsertId(); hit('form');
                $_SESSION['ok'] = 'ধন্যবাদ! আপনার চাহিদা জমা হয়েছে (' . code('TU', $id) . ')। যাচাই করে প্রকাশ করা হবে।';
                go('index.php?p=guardian-join');
            }
        } elseif ($action === 'apply' || $action === 'hire') {
            $need(['name'=>'নাম']);
            $target = (int)in('target');
            $table = $action === 'apply' ? 'tuitions' : 'teachers';
            if (!q("SELECT 1 FROM $table WHERE id=? AND status='approved'", [$target])->fetch()) $errors[] = 'এটি এখন আর পাওয়া যাচ্ছে না।';
            if ($action === 'apply') {
                $tid = (int)preg_replace('/\D/', '', in('teacher_code'));
                if (!q("SELECT 1 FROM teachers WHERE id=? AND phone=? AND status='approved'", [$tid, in('phone')])->fetch())
                    $errors[] = 'Teacher ID ও মোবাইল নম্বর মেলেনি, অথবা profile এখনো অনুমোদিত হয়নি। আগে Teacher Join করুন।';
            }
            if (!$errors) {
                q('INSERT INTO requests(type,target,name,phone,teacher_code,message,created) VALUES(?,?,?,?,?,?,?)',
                  [$action, $target, in('name'), in('phone'), in('teacher_code'), in('message', 500), date('Y-m-d H:i')]);
                hit('form');
                $_SESSION['ok'] = 'আপনার অনুরোধ পাঠানো হয়েছে। Tuition Bangladesh যোগাযোগ করবে।';
                go('index.php?p=' . ($action === 'apply' ? 'tuition' : 'teacher') . '&id=' . $target);
            } else hit('form');
        }
    }
}

function notices(array $errors): void {
    if (!empty($_SESSION['ok'])) { echo '<div class="note ok" role="status">' . e($_SESSION['ok']) . '</div>'; unset($_SESSION['ok']); }
    if ($errors) echo '<div class="note bad" role="alert">' . implode('<br>', array_map('e', $errors)) . '</div>';
}
function field(string $name, string $label, bool $req = false, string $type = 'text', string $ph = '', string $max = '150'): void {
    $r = $req ? ' required' : ''; $s = $req ? ' <i>*</i>' : '';
    echo "<label><span>$label$s</span>";
    if ($type === 'area') echo "<textarea name=\"$name\" rows=\"3\" maxlength=\"600\" placeholder=\"" . e($ph) . "\"$r>" . e(in($name, 600)) . '</textarea>';
    else echo "<input type=\"$type\" name=\"$name\" maxlength=\"$max\" value=\"" . e(in($name)) . '" placeholder="' . e($ph) . "\"$r>";
    echo '</label>';
}
function select(string $name, string $label, array $list, bool $req = false): void {
    echo "<label><span>$label" . ($req ? ' <i>*</i>' : '') . "</span><select name=\"$name\"" . ($req ? ' required' : '') . '>' . opts($list, in($name)) . '</select></label>';
}
function hidden_fields(string $action): void {
    echo csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">';
}
function teacher_card(array $t): void {
    echo '<a class="card person" href="index.php?p=teacher&id=' . (int)$t['id'] . '"><img src="uploads/' . e($t['photo']) . '" alt="" loading="lazy"><div><h3>' . e($t['name']) . ($t['verified'] ? ' <em class="tick">✔ Verified</em>' : '') . '</h3><p>' . e($t['university']) . ($t['department'] ? ' · ' . e($t['department']) : '') . '</p><p>' . e($t['subjects']) . '</p><small>' . e($t['area'] . ', ' . $t['district']) . ' · ' . code('TB', $t['id']) . '</small></div></a>';
}
function tuition_card(array $t): void {
    echo '<a class="card job" href="index.php?p=tuition&id=' . (int)$t['id'] . '"><small>' . code('TU', $t['id']) . ' · ' . e(substr($t['created'], 0, 10)) . '</small><h3>' . e($t['class']) . ' — ' . e($t['subjects']) . '</h3><p>' . e($t['area'] . ', ' . $t['district']) . '</p><p>' . e(implode(' · ', array_filter([$t['days'], $t['medium']]))) . '</p><strong>৳ ' . e($t['salary']) . '</strong></a>';
}
/** search query তৈরি */
function search(string $table, array $exact, array $text): array {
    $w = ["status='approved'"]; $v = [];
    foreach ($exact as $c) if (($x = in($c, 100, $_GET)) !== '') { $w[] = "$c=?"; $v[] = $x; }
    if (($k = in('q', 80, $_GET)) !== '') {
        $w[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $text)) . ')';
        foreach ($text as $c) $v[] = "%$k%";
    }
    $where = implode(' AND ', $w);
    $total = (int)q("SELECT COUNT(*) FROM $table WHERE $where", $v)->fetchColumn();
    $page = max(1, (int)in('page', 6, $_GET));
    $rows = q("SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT 12 OFFSET " . (($page - 1) * 12), $v)->fetchAll();
    return [$rows, $total, $page];
}
function pager(int $total, int $page): void {
    if ($total <= 12) return;
    echo '<nav class="pager">';
    for ($i = 1; $i <= ceil($total / 12); $i++) echo '<a' . ($i === $page ? ' class="on"' : '') . ' href="?' . e(http_build_query(['page' => $i] + $_GET)) . '">' . $i . '</a>';
    echo '</nav>';
}
function filters(string $p, array $genderField): void {
    echo '<form class="filters" method="get"><input type="hidden" name="p" value="' . $p . '"><input name="q" aria-label="খুঁজুন" placeholder="বিষয়, এলাকা বা ' . ($p === 'teachers' ? 'নাম/প্রতিষ্ঠান' : 'ক্লাস') . ' লিখুন" value="' . e(in('q', 80, $_GET)) . '">';
    foreach ([['district', DISTRICTS, 'সব জেলা'], ['medium', MEDIUMS, 'সব Medium'], [$genderField[0], GENDERS, $genderField[1]], ['mode', MODES, 'সব ধরন']] as [$n, $l, $f])
        echo '<select name="' . $n . '" aria-label="' . $f . '">' . opts($l, in($n, 100, $_GET), $f) . '</select>';
    echo '<button class="btn">Search</button></form>';
}

switch ($p) {
case 'home':
    head('Home', 'home'); notices($errors);
    $nt = (int)q("SELECT COUNT(*) FROM teachers WHERE status='approved'")->fetchColumn();
    $nj = (int)q("SELECT COUNT(*) FROM tuitions WHERE status='approved'")->fetchColumn(); ?>
<section class="hero">
  <div><h1>সঠিক শিক্ষক, সঠিক টিউশন — এক জায়গায়</h1>
  <p>অভিভাবক পছন্দের শিক্ষক খুঁজুন, শিক্ষক খুঁজুন নিজের এলাকার টিউশন।</p>
  <div class="actions"><a class="btn" href="?p=teachers">Teacher খুঁজুন</a><a class="btn alt" href="?p=tuitions">Tuition খুঁজুন</a></div></div>
  <img src="assets/logo.jpg" alt="Tuition Bangladesh">
</section>
<section class="two">
  <a class="join" href="?p=teacher-join"><h2>Teacher Join</h2><p>ছবি ও যোগ্যতা দিয়ে profile খুলুন, পান নিজের visiting card।</p></a>
  <a class="join g" href="?p=guardian-join"><h2>Guardian Join</h2><p>সন্তানের জন্য কেমন শিক্ষক চান জানান।</p></a>
</section>
<?php
    if ($nt) { echo '<h2>নতুন শিক্ষক</h2><div class="grid">'; foreach (q("SELECT * FROM teachers WHERE status='approved' ORDER BY id DESC LIMIT 6") as $t) teacher_card($t); echo '</div>'; }
    if ($nj) { echo '<h2>নতুন টিউশন</h2><div class="grid">'; foreach (q("SELECT * FROM tuitions WHERE status='approved' ORDER BY id DESC LIMIT 6") as $t) tuition_card($t); echo '</div>'; }
    break;

case 'teachers':
    head('Teacher Search', 'teachers'); echo '<h1>Teacher Search</h1>'; filters('teachers', ['gender', 'পুরুষ/মহিলা']);
    [$rows, $total, $page] = search('teachers', ['district','medium','gender','mode'], ['name','area','subjects','classes','university','department']);
    echo "<p>$total জন শিক্ষক</p><div class=\"grid\">"; foreach ($rows as $t) teacher_card($t); echo '</div>';
    if (!$rows) echo '<div class="empty">কোনো শিক্ষক পাওয়া যায়নি। filter বদলে দেখুন।</div>';
    pager($total, $page); break;

case 'tuitions':
    head('Tuition Search', 'tuitions'); echo '<h1>Tuition Search</h1>'; filters('tuitions', ['tutor_gender', 'শিক্ষক: যেকোনো']);
    [$rows, $total, $page] = search('tuitions', ['district','medium','tutor_gender','mode'], ['area','subjects','class']);
    echo "<p>$total টি টিউশন</p><div class=\"grid\">"; foreach ($rows as $t) tuition_card($t); echo '</div>';
    if (!$rows) echo '<div class="empty">এখন কোনো টিউশন নেই। filter বদলে দেখুন।</div>';
    pager($total, $page); break;

case 'teacher':
    $t = q('SELECT * FROM teachers WHERE id=?', [(int)in('id', 10, $_GET)])->fetch();
    if (!$t || ($t['status'] !== 'approved' && empty($_SESSION['admin']))) { http_response_code(404); head('পাওয়া যায়নি'); echo '<div class="empty">Profile পাওয়া যায়নি।</div>'; break; }
    head($t['name'], 'teachers'); notices($errors);
    $show = setting('show_teacher_phone') === '1';
    $contact = $show ? $t['phone'] : setting('phone');
    echo '<section class="profile"><img src="uploads/' . e($t['photo']) . '" alt="' . e($t['name']) . '"><div><h1>' . e($t['name']) . '</h1><p>' . code('TB', $t['id']) . ($t['verified'] ? ' <em class="tick">✔ Verified</em>' : '') . '</p></div></section>';
    echo '<h2>Qualifications ও তথ্য</h2><dl>';
    foreach (['university'=>'প্রতিষ্ঠান','department'=>'বিভাগ','degree'=>'ডিগ্রি ও বর্ষ','hsc'=>'HSC / আলিম','ssc'=>'SSC / দাখিল','experience'=>'অভিজ্ঞতা','subjects'=>'বিষয়','classes'=>'ক্লাস','medium'=>'Medium','mode'=>'পড়ানোর ধরন','salary'=>'প্রত্যাশিত বেতন','gender'=>'লিঙ্গ','area'=>'এলাকা','district'=>'জেলা','about'=>'নিজের সম্পর্কে'] as $k => $l)
        if ($t[$k] !== '') echo "<div><dt>$l</dt><dd>" . e($t[$k]) . '</dd></div>';
    echo '</dl><h2>Visiting Card</h2>';
    $card = ['name'=>$t['name'],'code'=>code('TB',$t['id']),'photo'=>'uploads/'.$t['photo'],'verified'=>(bool)$t['verified'],
      'lines'=>array_values(array_filter([trim($t['degree'].($t['department']?', '.$t['department']:'')), $t['university'], 'বিষয়: '.$t['subjects'], 'ক্লাস: '.$t['classes'], 'এলাকা: '.$t['area'].', '.$t['district']])),
      'contact'=>$contact ? (($show ? 'মোবাইল: ' : 'যোগাযোগ: ') . $contact) : 'Tuition Bangladesh'];
    echo '<canvas id="vcard" width="1050" height="600" role="img" aria-label="' . e($t['name']) . ' এর visiting card" data-card="' . e(json_encode($card, JSON_UNESCAPED_UNICODE)) . '"></canvas><p><button class="btn" id="dl" type="button" disabled>Card Download করুন</button></p><script src="assets/card.js"></script>';
    echo '<h2>এই শিক্ষককে চাই</h2><form class="form" method="post">'; hidden_fields('hire'); echo '<input type="hidden" name="target" value="' . (int)$t['id'] . '">';
    field('name','আপনার নাম',true); field('phone','মোবাইল নম্বর',true,'tel','01XXXXXXXXX','20'); field('message','ক্লাস, বিষয়, এলাকা',false,'area');
    echo '<button class="btn">অনুরোধ পাঠান</button></form>';
    break;

case 'tuition':
    $t = q('SELECT * FROM tuitions WHERE id=?', [(int)in('id', 10, $_GET)])->fetch();
    if (!$t || ($t['status'] !== 'approved' && empty($_SESSION['admin']))) { http_response_code(404); head('পাওয়া যায়নি'); echo '<div class="empty">টিউশনটি পাওয়া যায়নি।</div>'; break; }
    head(code('TU', $t['id']), 'tuitions'); notices($errors);
    echo '<h1>' . e($t['class']) . ' — ' . e($t['subjects']) . '</h1><p>' . code('TU', $t['id']) . '</p><dl>';
    // অভিভাবকের নাম, ফোন ও ঠিকানা কখনো এখানে দেখানো হয় না
    foreach (['district'=>'জেলা','area'=>'এলাকা','medium'=>'Medium','days'=>'সপ্তাহে','salary'=>'বেতন (৳)','tutor_gender'=>'শিক্ষক চাই','student_gender'=>'ছাত্র/ছাত্রী','mode'=>'ধরন','details'=>'বিস্তারিত'] as $k => $l)
        if ($t[$k] !== '') echo "<div><dt>$l</dt><dd>" . e($t[$k]) . '</dd></div>';
    echo '</dl><h2>Apply করুন</h2><p>শুধু অনুমোদিত শিক্ষকরা apply করতে পারবেন।</p><form class="form" method="post">'; hidden_fields('apply'); echo '<input type="hidden" name="target" value="' . (int)$t['id'] . '">';
    field('teacher_code','Teacher ID',true,'text','TB-0001','12'); field('name','আপনার নাম',true); field('phone','Join করার সময় দেওয়া মোবাইল',true,'tel','01XXXXXXXXX','20'); field('message','কিছু বলতে চাইলে',false,'area');
    echo '<button class="btn">Apply</button></form>';
    break;

case 'teacher-join':
    head('Teacher Join', 'teacher-join'); echo '<h1>Teacher Join</h1><p><i>*</i> চিহ্নিত ঘর অবশ্যই পূরণ করুন।</p>'; notices($errors);
    echo '<form class="form" method="post" enctype="multipart/form-data">'; hidden_fields('teacher');
    echo '<label class="photo"><span>আপনার ছবি <i>*</i></span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required><small>পরিষ্কার মুখের ছবি, JPG/PNG/WEBP, সর্বোচ্চ 8MB</small></label>';
    field('name','পূর্ণ নাম',true); field('phone','মোবাইল নম্বর',true,'tel','01XXXXXXXXX','20'); field('email','Email',false,'email');
    select('gender','লিঙ্গ',GENDERS,true); select('district','জেলা',DISTRICTS,true); field('area','এলাকা',true,'text','যেমন: মিরপুর ১০');
    field('university','বিশ্ববিদ্যালয় / কলেজ',true); field('department','বিভাগ'); field('degree','ডিগ্রি ও বর্ষ',true,'text','যেমন: BSc, 3rd Year');
    field('hsc','HSC / আলিম (গ্রুপ, GPA, সাল)'); field('ssc','SSC / দাখিল (গ্রুপ, GPA, সাল)'); field('experience','পড়ানোর অভিজ্ঞতা',false,'area');
    field('subjects','কোন কোন বিষয় পড়াবেন',true,'text','যেমন: Math, Physics'); field('classes','কোন ক্লাস',true,'text','যেমন: Class 6-10');
    select('medium','Medium',MEDIUMS); select('mode','পড়ানোর ধরন',MODES); field('salary','প্রত্যাশিত বেতন (৳)');
    field('about','নিজের সম্পর্কে',false,'area');
    echo '<label class="check"><input type="checkbox" name="agree" value="1" required> আমার ছবি ও যোগ্যতার তথ্য ওয়েবসাইটে প্রকাশে সম্মতি দিচ্ছি।</label><button class="btn">Join করুন</button></form>';
    break;

case 'guardian-join':
    head('Guardian Join', 'guardian-join'); echo '<h1>Guardian Join</h1><p>আপনার নাম, মোবাইল ও পূর্ণ ঠিকানা শুধু Tuition Bangladesh দেখবে।</p>'; notices($errors);
    echo '<form class="form" method="post">'; hidden_fields('guardian');
    field('guardian','অভিভাবকের নাম',true); field('phone','মোবাইল নম্বর',true,'tel','01XXXXXXXXX','20'); select('district','জেলা',DISTRICTS,true); field('area','এলাকা',true);
    field('address','পূর্ণ ঠিকানা'); field('class','ছাত্র/ছাত্রীর ক্লাস',true,'text','যেমন: Class 8'); select('medium','Medium',MEDIUMS); select('student_gender','ছাত্র/ছাত্রী',['ছাত্র','ছাত্রী']);
    field('subjects','বিষয়',true); field('days','সপ্তাহে কয় দিন',true,'text','যেমন: ৩ দিন'); field('salary','বেতন (৳)',true,'text','যেমন: 5000');
    select('tutor_gender','কেমন শিক্ষক চান',GENDERS); select('mode','ধরন',MODES); field('details','আরো কিছু (এখানে ফোন নম্বর লিখবেন না)',false,'area');
    echo '<button class="btn">জমা দিন</button></form>';
    break;

default:
    http_response_code(404); head('পাওয়া যায়নি'); echo '<div class="empty">পেজটি নেই। <a href="index.php">Home-এ যান</a></div>';
}
foot();
