<?php
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
$error = '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$enabled = strlen(ADMIN_PASSWORD) >= 8;
// password বদলালে আগের সব login বাতিল হয়
$stamp = hash('sha256', ADMIN_USER . "\0" . ADMIN_PASSWORD);
$logged = $enabled && is_string($_SESSION['admin'] ?? null) && hash_equals($stamp, $_SESSION['admin'])
          && time() - ($_SESSION['seen'] ?? 0) < 3600;
if (!$logged) unset($_SESSION['admin']);

if (!$logged) {
    if ($post && $enabled) {
        if (!csrf_ok()) $error = 'আবার চেষ্টা করুন।';
        elseif (too_many('login', 5, 900)) $error = 'অনেকবার ভুল হয়েছে। ১৫ মিনিট পর চেষ্টা করুন।';
        elseif (hash_equals(ADMIN_USER, in('user')) & hash_equals(ADMIN_PASSWORD, is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '')) {
            session_regenerate_id(true); $_SESSION['admin'] = $stamp; $_SESSION['seen'] = time(); go('admin.php');
        } else { hit('login'); $error = 'Username বা password ভুল।'; }
    }
    head('Admin Login', '', true);
    echo '<h1>Admin Panel</h1>';
    if (!$enabled) echo '<div class="note bad">Admin Panel বন্ধ আছে। config.php ফাইলে কমপক্ষে ৮ অক্ষরের password দিন।</div>';
    else {
        if ($error) echo '<div class="note bad" role="alert">' . e($error) . '</div>';
        echo '<form class="form narrow" method="post">' . csrf_field() . '<label>Username<input name="user" required autocomplete="username"></label><label>Password<input type="password" name="pass" required autocomplete="current-password"></label><button class="btn">Login</button></form>';
    }
    foot(); exit;
}
$_SESSION['seen'] = time();
$tab = in('tab', 20, $_GET) ?: 'teachers';

if ($post) {
    if (!csrf_ok()) { http_response_code(400); exit('Invalid request'); }
    $do = in('do'); $id = (int)in('id');
    if ($do === 'logout') { $_SESSION = []; session_destroy(); go('admin.php'); }
    if (in_array($do, ['t_approve','t_hide','t_verify','t_delete'], true)) {
        if ($do === 't_approve') q("UPDATE teachers SET status='approved' WHERE id=?", [$id]);
        if ($do === 't_hide') q("UPDATE teachers SET status='hidden' WHERE id=?", [$id]);
        if ($do === 't_verify') q('UPDATE teachers SET verified=1-verified WHERE id=?', [$id]);
        if ($do === 't_delete') {
            $f = q('SELECT photo FROM teachers WHERE id=?', [$id])->fetchColumn();
            if ($f) @unlink(__DIR__ . '/uploads/' . basename($f));
            q('DELETE FROM teachers WHERE id=?', [$id]); q("DELETE FROM requests WHERE type='hire' AND target=?", [$id]);
        }
    }
    if ($do === 'j_approve') q("UPDATE tuitions SET status='approved' WHERE id=?", [$id]);
    if ($do === 'j_close') q("UPDATE tuitions SET status='closed' WHERE id=?", [$id]);
    if ($do === 'j_delete') { q('DELETE FROM tuitions WHERE id=?', [$id]); q("DELETE FROM requests WHERE type='apply' AND target=?", [$id]); }
    if ($do === 'j_save') q('UPDATE tuitions SET area=?,class=?,subjects=?,days=?,salary=?,details=? WHERE id=?',
        [in('area'), in('class'), in('subjects'), in('days'), in('salary'), in('details', 600), $id]);
    if ($do === 'r_done') q('UPDATE requests SET done=1-done WHERE id=?', [$id]);
    if ($do === 'r_delete') q('DELETE FROM requests WHERE id=?', [$id]);
    if ($do === 'settings') {
        foreach (['phone','whatsapp','facebook'] as $k) q('REPLACE INTO settings VALUES(?,?)', [$k, in($k)]);
        q('REPLACE INTO settings VALUES(?,?)', ['show_teacher_phone', empty($_POST['show']) ? '0' : '1']);
    }
    $_SESSION['ok'] = 'সম্পন্ন হয়েছে।';
    go('admin.php?tab=' . urlencode($tab));
}

function btn(string $do, int $id, string $label, string $cls = ''): string {
    $confirm = str_ends_with($do, 'delete') ? ' onsubmit="return confirm(\'স্থায়ীভাবে মুছে ফেলবেন?\')"' : '';
    return '<form method="post"' . $confirm . '>' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><button class="btn small ' . $cls . '">' . $label . '</button></form>';
}
function details(array $row, array $labels): string {
    $h = '<dl>'; foreach ($labels as $k => $l) if (($row[$k] ?? '') !== '') $h .= "<div><dt>$l</dt><dd>" . e($row[$k]) . '</dd></div>';
    return $h . '</dl>';
}
$count = fn(string $s) => (int)q($s)->fetchColumn();
head('Admin Panel', '', true);
echo '<div class="adminhead"><h1>Admin Panel</h1>' . btn('logout', 0, 'Logout', 'alt') . '</div>';
if (!empty($_SESSION['ok'])) { echo '<div class="note ok">' . e($_SESSION['ok']) . '</div>'; unset($_SESSION['ok']); }
$tabs = ['teachers' => ['Teachers', $count("SELECT COUNT(*) FROM teachers WHERE status='pending'")],
         'tuitions' => ['Tuitions', $count("SELECT COUNT(*) FROM tuitions WHERE status='pending'")],
         'requests' => ['Requests', $count('SELECT COUNT(*) FROM requests WHERE done=0')], 'settings' => ['Settings', 0]];
echo '<nav class="tabs">'; foreach ($tabs as $k => [$l, $n]) echo '<a href="?tab=' . $k . '"' . ($k === $tab ? ' class="on"' : '') . ">$l" . ($n ? " <span>$n নতুন</span>" : '') . '</a>'; echo '</nav>';

if ($tab === 'teachers') {
    $rows = q("SELECT * FROM teachers ORDER BY status='pending' DESC, id DESC")->fetchAll();
    foreach ($rows as $t) { $id = (int)$t['id'];
        echo '<article class="item"><div class="person"><img src="uploads/' . e($t['photo']) . '" alt=""><div><h3>' . e($t['name']) . ' <em class="st ' . e($t['status']) . '">' . e($t['status']) . '</em>' . ($t['verified'] ? ' <em class="tick">✔ Verified</em>' : '') . '</h3><p>' . code('TB', $id) . ' · ' . e($t['phone']) . '</p><p>' . e($t['university'] . ' · ' . $t['subjects']) . '</p></div></div>';
        echo '<details><summary>সব তথ্য</summary>' . details($t, ['email'=>'Email','gender'=>'লিঙ্গ','district'=>'জেলা','area'=>'এলাকা','department'=>'বিভাগ','degree'=>'ডিগ্রি','hsc'=>'HSC','ssc'=>'SSC','experience'=>'অভিজ্ঞতা','classes'=>'ক্লাস','medium'=>'Medium','mode'=>'ধরন','salary'=>'বেতন','about'=>'সম্পর্কে','created'=>'জমার সময়']) . '</details><div class="row">';
        echo $t['status'] === 'approved' ? btn('t_hide', $id, 'Hide করুন', 'alt') : btn('t_approve', $id, 'Approve');
        echo btn('t_verify', $id, $t['verified'] ? 'Verified সরান' : 'Verified দিন', 'alt') . '<a class="btn small alt" href="index.php?p=teacher&id=' . $id . '">Profile / Card</a>' . btn('t_delete', $id, 'Delete', 'danger') . '</div></article>';
    }
} elseif ($tab === 'tuitions') {
    $rows = q("SELECT * FROM tuitions ORDER BY status='pending' DESC, id DESC")->fetchAll();
    foreach ($rows as $t) { $id = (int)$t['id'];
        echo '<article class="item"><h3>' . code('TU', $id) . ' · ' . e($t['class'] . ' — ' . $t['subjects']) . ' <em class="st ' . e($t['status']) . '">' . e($t['status']) . '</em></h3><p><b>' . e($t['guardian']) . '</b> · ' . e($t['phone']) . '</p>';
        echo '<details><summary>সব তথ্য</summary>' . details($t, ['address'=>'ঠিকানা','district'=>'জেলা','area'=>'এলাকা','medium'=>'Medium','days'=>'দিন','salary'=>'বেতন','tutor_gender'=>'শিক্ষক','student_gender'=>'ছাত্র/ছাত্রী','mode'=>'ধরন','details'=>'বিস্তারিত','created'=>'জমার সময়']) . '</details>';
        echo '<details><summary>প্রকাশের আগে Edit করুন</summary><form class="form" method="post">' . csrf_field() . '<input type="hidden" name="do" value="j_save"><input type="hidden" name="id" value="' . $id . '">';
        foreach (['area'=>'এলাকা','class'=>'ক্লাস','subjects'=>'বিষয়','days'=>'দিন','salary'=>'বেতন','details'=>'বিস্তারিত'] as $k => $l) echo "<label>$l" . ($k === 'details' ? '<textarea name="details" rows="3">' . e($t[$k]) . '</textarea>' : "<input name=\"$k\" value=\"" . e($t[$k]) . '">') . '</label>';
        echo '<button class="btn small">Save</button></form></details><div class="row">';
        echo $t['status'] === 'approved' ? btn('j_close', $id, 'বন্ধ করুন', 'alt') : btn('j_approve', $id, 'Approve');
        echo btn('j_delete', $id, 'Delete', 'danger') . '</div></article>';
    }
} elseif ($tab === 'requests') {
    $rows = q('SELECT * FROM requests ORDER BY done, id DESC')->fetchAll();
    foreach ($rows as $r) { $id = (int)$r['id']; $apply = $r['type'] === 'apply';
        echo '<article class="item"><h3>' . ($apply ? 'Teacher apply করেছেন → ' : 'Guardian শিক্ষক চান → ') . '<a href="index.php?p=' . ($apply ? 'tuition' : 'teacher') . '&id=' . (int)$r['target'] . '">' . code($apply ? 'TU' : 'TB', $r['target']) . '</a> <em class="st ' . ($r['done'] ? 'approved' : 'pending') . '">' . ($r['done'] ? 'done' : 'new') . '</em></h3><p><b>' . e($r['name']) . '</b> · ' . e($r['phone']) . ($r['teacher_code'] ? ' · ' . e($r['teacher_code']) : '') . '</p><p>' . e($r['message']) . '</p><small>' . e($r['created']) . '</small><div class="row">' . btn('r_done', $id, $r['done'] ? 'আবার New' : 'Done') . btn('r_delete', $id, 'Delete', 'danger') . '</div></article>';
    }
} else {
    $rows = [1];
    echo '<form class="form narrow" method="post">' . csrf_field() . '<input type="hidden" name="do" value="settings">';
    foreach (['phone'=>'অফিস ফোন নম্বর','whatsapp'=>'WhatsApp নম্বর','facebook'=>'Facebook page link (https://...)'] as $k => $l) echo "<label>$l<input name=\"$k\" value=\"" . e(setting($k)) . '"></label>';
    echo '<label class="check"><input type="checkbox" name="show" value="1"' . (setting('show_teacher_phone') === '1' ? ' checked' : '') . '> Visiting card-এ শিক্ষকের নিজের মোবাইল নম্বর দেখান (বন্ধ থাকলে অফিস নম্বর দেখাবে)</label><button class="btn">Save</button></form>';
}
if (!$rows) echo '<div class="empty">এখনো কিছু জমা পড়েনি।</div>';
foot();
