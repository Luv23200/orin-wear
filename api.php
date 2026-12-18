<?php
// ORIN WEAR — бекенд каталогу. Пароль задається змінною ADMIN_PASSWORD на Railway
$cfg = __DIR__ . '/config.php'; // пароль лежить у config.php
define('ADMIN_PASSWORD', getenv('ADMIN_PASSWORD') ?: (is_file($cfg) ? (string)include $cfg : 'CHANGE_ME'));

define('STORE', getenv('STORAGE_DIR') ?: __DIR__); // на Railway = /data (постійний том)
$dataDir = STORE . '/data'; $upDir = STORE . '/uploads';
$pf = "$dataDir/products.json"; $sf = "$dataDir/settings.json";
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
@mkdir($dataDir, 0755, true); @mkdir($upDir, 0755, true);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']);
session_start();

function out($d, $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function rd($f, $def) { return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?? $def) : $def; }
function wr($f, $d) { file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
function fixcat($p) {
  $m = ['jacket' => ['outer', 'jacket'], 'puffer' => ['outer', 'puffer'], 'windbreaker' => ['wind', 'windbreaker'], 'vest' => ['wind', 'vest'], 'jeans' => ['pants', 'jeans']];
  $c = $p['category'] ?? '';
  if (isset($m[$c])) { $p['category'] = $m[$c][0]; $p['sub'] = $m[$c][1]; }
  elseif ($c === 'pants' && empty($p['sub'])) $p['sub'] = 'pants';
  elseif ($c === 'shorts' && empty($p['sub'])) $p['sub'] = 'shorts';
  return $p;
}
function state() {
  global $pf, $sf;
  $def = ['bannerOn' => true, 'bannerTitle' => 'НОВОРІЧНІ ПРОПОЗИЦІЇ', 'bannerText' => 'Святкові ціни на улюблені речі. Обирай подарунок собі та близьким.'];
  return ['products' => array_map('fixcat', array_values(rd($pf, []))), 'settings' => array_merge($def, rd($sf, [])), 'admin' => !empty($_SESSION['admin'])];
}
function saveImg($s, $upDir) {
  if (preg_match('~^data:image/(?:jpeg|png|webp);base64,(.+)$~s', $s, $m)) {
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) > 8000000) return null;
    $i = @getimagesizefromstring($bin);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$i[2] ?? 0] ?? null;
    if (!$ext) return null;
    $n = bin2hex(random_bytes(8)) . ".$ext"; file_put_contents("$upDir/$n", $bin); return "uploads/$n";
  }
  return (preg_match('~^uploads/[A-Za-z0-9._-]+$~', $s) && is_file(STORE . "/$s")) ? $s : null;
}

$a = $_GET['a'] ?? 'list';
if ($a === 'list') out(state());
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'orin') out(['error' => 'Bad request'], 400);
$in = json_decode(file_get_contents('php://input'), true) ?? [];

if ($a === 'login') {
  if (ADMIN_PASSWORD === 'CHANGE_ME') out(['error' => 'Спочатку змініть пароль у змінній ADMIN_PASSWORD'], 403);
  sleep(1);
  if (!hash_equals(ADMIN_PASSWORD, (string)($in['password'] ?? ''))) out(['error' => 'Неправильний пароль'], 401);
  session_regenerate_id(true); $_SESSION['admin'] = true; out(['ok' => 1]);
}
if ($a === 'logout') { session_destroy(); out(['ok' => 1]); }
if (empty($_SESSION['admin'])) out(['error' => 'Потрібен вхід в адмін-панель'], 401);

$prods = rd($pf, []);
if ($a === 'save') {
  $p = $in['product'] ?? [];
  $name = trim((string)($p['name'] ?? '')); $price = (int)($p['price'] ?? 0);
  if ($name === '' || $price < 1) out(['error' => 'Вкажіть назву та ціну'], 422);
  $subs = ['top' => ['hoodie', 'ziphoodie', 'sweatshirt', 'longsleeve', 'sweater', 'cardigan', 'fleece'], 'pants' => ['pants', 'jeans'], 'wind' => ['windbreaker', 'vest'], 'outer' => ['puffer', 'jacket'], 'shorts' => ['shorts', 'denimshorts']];
  $cat = in_array($p['category'] ?? '', ['top', 'pants', 'wind', 'outer', 'shorts', 'tshirt', 'bags', 'accessories', 'other'], true) ? $p['category'] : 'top';
  $sub = (isset($subs[$cat]) && in_array($p['sub'] ?? '', $subs[$cat], true)) ? $p['sub'] : '';
  $imgs = [];
  foreach (array_slice((array)($p['images'] ?? []), 0, 12) as $s) { $u = is_string($s) ? saveImg($s, $upDir) : null; if ($u) $imgs[] = $u; }
  $id = (string)($p['id'] ?? '');
  $new = ['id' => $id ?: bin2hex(random_bytes(6)), 'name' => mb_substr($name, 0, 120), 'price' => $price,
    'oldPrice' => max(0, (int)($p['oldPrice'] ?? 0)), 'category' => $cat, 'sub' => $sub, 'ny' => !empty($p['ny']),
    'tag' => mb_substr(trim((string)($p['tag'] ?? '')) ?: 'ORIN DROP', 0, 30),
    'description' => mb_substr((string)($p['description'] ?? ''), 0, 4000), 'sizes' => mb_substr((string)($p['sizes'] ?? ''), 0, 100),
    'images' => $imgs, 'image' => $imgs[0] ?? ''];
  $found = false;
  foreach ($prods as $k => $o) if ($id !== '' && $o['id'] === $id) {
    foreach (array_diff($o['images'] ?? [], $imgs) as $r) @unlink(STORE . "/$r");
    $prods[$k] = $new; $found = true;
  }
  if (!$found) $prods[] = $new;
  wr($pf, array_values($prods)); out(state());
}
if ($a === 'delete') {
  $id = (string)($in['id'] ?? '');
  foreach ($prods as $k => $o) if ($o['id'] === $id) { foreach ($o['images'] ?? [] as $r) @unlink(STORE . "/$r"); unset($prods[$k]); }
  wr($pf, array_values($prods)); out(state());
}
if ($a === 'settings') {
  $s = $in['settings'] ?? [];
  wr($sf, ['bannerOn' => !empty($s['bannerOn']), 'bannerTitle' => mb_substr((string)($s['bannerTitle'] ?? ''), 0, 80), 'bannerText' => mb_substr((string)($s['bannerText'] ?? ''), 0, 300)]);
  out(state());
}
out(['error' => 'Unknown action'], 400);
