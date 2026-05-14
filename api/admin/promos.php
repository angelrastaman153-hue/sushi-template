<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';

function check_auth() {
    $user = isset($_SERVER['PHP_AUTH_USER']) ? $_SERVER['PHP_AUTH_USER'] : '';
    $pass = isset($_SERVER['PHP_AUTH_PW'])   ? $_SERVER['PHP_AUTH_PW']   : '';
    if ($user === 'admin' && $pass === ADMIN_PASS) return true;
    header('WWW-Authenticate: Basic realm="Акции"');
    header('HTTP/1.0 401 Unauthorized');
    die('Доступ запрещён');
}
check_auth();

$pdo = db();

// Auto-create table
$pdo->exec("CREATE TABLE IF NOT EXISTS promos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  tag VARCHAR(100) DEFAULT '',
  description TEXT,
  promo_code VARCHAR(50) DEFAULT '',
  full_text TEXT,
  image_url VARCHAR(255) DEFAULT '',
  emoji VARCHAR(10) DEFAULT '🎁',
  bg_class VARCHAR(10) DEFAULT 'p1',
  is_active TINYINT(1) DEFAULT 1,
  sort_order INT DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$action = isset($_GET['action']) ? $_GET['action'] : '';

if ($action) {
    header('Content-Type: application/json; charset=utf-8');

    if ($action === 'list') {
        $rows = $pdo->query('SELECT * FROM promos ORDER BY sort_order, id')->fetchAll();
        echo json_encode(['ok'=>true,'data'=>$rows],JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!$body) $body = $_POST;

        if ($action === 'save') {
            $id    = isset($body['id']) ? (int)$body['id'] : 0;
            $title = trim(isset($body['title']) ? $body['title'] : '');
            $tag   = trim(isset($body['tag']) ? $body['tag'] : '');
            $desc  = trim(isset($body['description']) ? $body['description'] : '');
            $code  = trim(isset($body['promo_code']) ? $body['promo_code'] : '');
            $full  = trim(isset($body['full_text']) ? $body['full_text'] : '');
            $img   = trim(isset($body['image_url']) ? $body['image_url'] : '');
            $emoji = trim(isset($body['emoji']) ? $body['emoji'] : '🎁');
            $bg    = trim(isset($body['bg_class']) ? $body['bg_class'] : 'p1');
            $act   = isset($body['is_active']) ? (int)$body['is_active'] : 1;
            $srt   = (int)(isset($body['sort_order']) ? $body['sort_order'] : 0);
            if (!$title) { echo json_encode(['ok'=>false,'error'=>'Название обязательно']); exit; }
            if ($id) {
                $pdo->prepare('UPDATE promos SET title=?,tag=?,description=?,promo_code=?,full_text=?,image_url=?,emoji=?,bg_class=?,is_active=?,sort_order=? WHERE id=?')
                    ->execute([$title,$tag,$desc,$code,$full,$img,$emoji,$bg,$act,$srt,$id]);
            } else {
                $pdo->prepare('INSERT INTO promos (title,tag,description,promo_code,full_text,image_url,emoji,bg_class,is_active,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$title,$tag,$desc,$code,$full,$img,$emoji,$bg,$act,$srt]);
                $id = $pdo->lastInsertId();
            }
            echo json_encode(['ok'=>true,'id'=>$id],JSON_UNESCAPED_UNICODE); exit;
        }

        if ($action === 'delete') {
            $id = (int)(isset($body['id']) ? $body['id'] : 0);
            $pdo->prepare('DELETE FROM promos WHERE id=?')->execute([$id]);
            echo json_encode(['ok'=>true]); exit;
        }

        if ($action === 'toggle') {
            $id  = (int)(isset($body['id']) ? $body['id'] : 0);
            $val = (int)(isset($body['value']) ? $body['value'] : 0);
            $pdo->prepare('UPDATE promos SET is_active=? WHERE id=?')->execute([$val,$id]);
            echo json_encode(['ok'=>true]); exit;
        }

        if ($action === 'upload_photo') {
            if (!isset($_FILES['photo'])) { echo json_encode(['ok'=>false,'error'=>'Файл не передан']); exit; }
            $file = $_FILES['photo'];
            $ext  = strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
            if (!in_array($ext,['jpg','jpeg','png','webp'])) { echo json_encode(['ok'=>false,'error'=>'Только jpg/png/webp']); exit; }
            if ($file['size'] > 4*1024*1024) { echo json_encode(['ok'=>false,'error'=>'Файл > 4MB']); exit; }
            $dir = dirname(__DIR__,2) . '/photos/promo/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = uniqid('promo_',true) . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $dir.$fname);
            echo json_encode(['ok'=>true,'url'=>'photos/promo/'.$fname],JSON_UNESCAPED_UNICODE); exit;
        }
    }

    echo json_encode(['ok'=>false,'error'=>'Unknown action']); exit;
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Акции — Администратор</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f4f4f5;color:#1a1a1a;font-size:14px}
.header{padding:14px 20px;background:#1e1e2e;color:#cdd6f4;display:flex;align-items:center;gap:16px}
.header h1{font-size:16px;font-weight:700;color:#89b4fa;flex:1}
.main{padding:20px;max-width:960px;margin:0 auto}
.btn{padding:7px 14px;border:none;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:5px;text-decoration:none}
.btn-primary{background:#3b82f6;color:#fff}
.btn-primary:hover{background:#2563eb}
.btn-secondary{background:#e5e7eb;color:#374151}
.btn-secondary:hover{background:#d1d5db}
.btn-danger{background:#ef4444;color:#fff}
.btn-sm{padding:4px 10px;font-size:12px}
/* Cards */
.promo-admin-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-top:20px}
.promo-admin-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.06)}
.promo-admin-card.inactive{opacity:.55}
.pcard-img{width:100%;height:140px;object-fit:cover;background:#f3f4f6;display:block}
.pcard-img-ph{width:100%;height:140px;display:flex;align-items:center;justify-content:center;font-size:48px}
.pcard-body{padding:12px}
.pcard-tag{font-size:11px;font-weight:700;color:#9ca3af;letter-spacing:.05em;margin-bottom:4px}
.pcard-title{font-size:16px;font-weight:800;margin-bottom:4px}
.pcard-desc{font-size:13px;color:#4b5563;margin-bottom:10px}
.pcard-code{display:inline-block;padding:3px 10px;background:#f0fdf4;color:#16a34a;border:1px solid #86efac;border-radius:20px;font-size:12px;font-weight:700;margin-bottom:10px}
.pcard-actions{display:flex;gap:6px}
/* Modal */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:#fff;border-radius:12px;width:520px;max-width:95vw;max-height:90vh;overflow-y:auto;padding:24px}
.modal h3{margin-bottom:16px;font-size:17px;font-weight:700}
.form-row{margin-bottom:12px}
.form-row label{display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px}
.form-input{width:100%;padding:7px 11px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;font-family:inherit;background:#fff}
.form-input:focus{outline:none;border-color:#3b82f6}
.form-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.toggle-wrap{display:inline-flex;align-items:center;gap:8px;cursor:pointer;user-select:none}
.toggle-wrap input{display:none}
.toggle-track{width:38px;height:20px;background:#d1d5db;border-radius:10px;position:relative;transition:.2s}
.toggle-track::after{content:'';position:absolute;left:2px;top:2px;width:16px;height:16px;background:#fff;border-radius:50%;transition:.2s}
.toggle-wrap input:checked~.toggle-track{background:#3b82f6}
.toggle-wrap input:checked~.toggle-track::after{left:20px}
.img-preview{width:100%;height:100px;object-fit:cover;border-radius:6px;margin-top:8px;display:none}
.btn-upload{position:relative;overflow:hidden;display:inline-block}
.btn-upload input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;font-size:0}
.toast{position:fixed;bottom:20px;right:20px;background:#16a34a;color:#fff;padding:10px 18px;border-radius:8px;font-size:14px;opacity:0;pointer-events:none;transition:opacity .3s;z-index:9999}
.toast.show{opacity:1}
.empty{padding:40px;text-align:center;color:#6b7280}
.bg-opts{display:flex;gap:8px;flex-wrap:wrap}
.bg-opt input{display:none}
.bg-opt label{display:inline-block;width:36px;height:36px;border-radius:6px;cursor:pointer;border:2px solid transparent;font-size:18px;text-align:center;line-height:32px}
.bg-opt input:checked + label{border-color:#3b82f6}
.bg-opt label.p1{background:linear-gradient(135deg,#1a1208,#2d2010)}
.bg-opt label.p2{background:linear-gradient(135deg,#1a0f0a,#2d1a12)}
.bg-opt label.p3{background:linear-gradient(135deg,#0d1a1a,#0d2a20)}
</style>
</head>
<body>
<div class="header">
  <h1>🎁 Акции и выгодные предложения</h1>
  <a href="menu.php" class="btn btn-secondary btn-sm">← Меню</a>
  <a href="../operator/" class="btn btn-secondary btn-sm">Заказы</a>
</div>

<div class="main">
  <div style="display:flex;justify-content:space-between;align-items:center">
    <p style="color:#6b7280;font-size:13px">Акции отображаются в разделе «Выгодные предложения» на сайте.</p>
    <button class="btn btn-primary" onclick="openModal(null)">+ Добавить акцию</button>
  </div>
  <div class="promo-admin-grid" id="promoGrid">
    <div class="empty">Загрузка...</div>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal">
  <div class="modal">
    <h3 id="modalTitle">Новая акция</h3>
    <div class="form-row">
      <label>Название * (показывается крупно на карточке)</label>
      <input class="form-input" id="m_title" placeholder="САМОВЫВОЗ">
    </div>
    <div class="form-row">
      <label>Тег (мелкий текст над названием)</label>
      <input class="form-input" id="m_tag" placeholder="САМОВЫВОЗ · ПРОМОКОД">
    </div>
    <div class="form-row">
      <label>Краткое описание (видно на карточке)</label>
      <input class="form-input" id="m_desc" placeholder="Скидка 10% при самовывозе">
    </div>
    <div class="form-row">
      <label>Промокод (если есть)</label>
      <input class="form-input" id="m_code" placeholder="САМОВЫВОЗ" style="text-transform:uppercase">
    </div>
    <div class="form-row">
      <label>Полное описание (текст в попапе при клике «?»)</label>
      <textarea class="form-input" id="m_full" rows="3" placeholder="Промокод САМОВЫВОЗ. Скидка 10%..."></textarea>
    </div>
    <div class="form-row">
      <label>Фото карточки</label>
      <label class="btn btn-secondary btn-sm btn-upload" style="cursor:pointer">📷 Загрузить фото<input type="file" id="m_photo_file" accept="image/*" onchange="uploadPhoto()"></label>
      <img id="m_photo_preview" class="img-preview">
    </div>
    <div class="form-row">
      <label>Ссылка на фото (или введи вручную)</label>
      <input class="form-input" id="m_img" placeholder="photos/promo/promo-1.png">
    </div>
    <div class="form-grid-2">
      <div class="form-row" style="margin:0">
        <label>Эмодзи (если нет фото)</label>
        <input class="form-input" id="m_emoji" maxlength="4" placeholder="🎁">
      </div>
      <div class="form-row" style="margin:0">
        <label>Сортировка</label>
        <input class="form-input" id="m_sort" type="number" value="0">
      </div>
    </div>
    <div class="form-row" style="margin-top:8px">
      <label>Цвет фона (если нет фото)</label>
      <div class="bg-opts">
        <div class="bg-opt"><input type="radio" name="bg_class" id="bg_p1" value="p1" checked><label for="bg_p1" class="p1">🌑</label></div>
        <div class="bg-opt"><input type="radio" name="bg_class" id="bg_p2" value="p2"><label for="bg_p2" class="p2">🌒</label></div>
        <div class="bg-opt"><input type="radio" name="bg_class" id="bg_p3" value="p3"><label for="bg_p3" class="p3">🌿</label></div>
      </div>
    </div>
    <div class="form-row" style="margin-top:8px">
      <label class="toggle-wrap">
        <input type="checkbox" id="m_active" checked>
        <span class="toggle-track"></span> Активна (показывается на сайте)
      </label>
    </div>
    <div style="display:flex;gap:8px;margin-top:16px">
      <button class="btn btn-primary" onclick="savePromo()">Сохранить</button>
      <button class="btn btn-secondary" onclick="closeModal()">Отмена</button>
      <button class="btn btn-danger btn-sm" id="m_del_btn" style="margin-left:auto;display:none" onclick="deletePromo()">Удалить</button>
    </div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
var promos = [], editId = null;

async function api(action, method, data) {
  var url = 'promos.php?action=' + action;
  var opts = { method: method || 'GET' };
  if (method === 'POST') { opts.headers = {'Content-Type':'application/json'}; opts.body = JSON.stringify(data||{}); }
  return (await fetch(url, opts)).json();
}

async function load() {
  var res = await api('list');
  promos = res.data || [];
  render();
}

function render() {
  var grid = document.getElementById('promoGrid');
  if (!promos.length) { grid.innerHTML = '<div class="empty">Нет акций. Нажмите «+ Добавить акцию».</div>'; return; }
  grid.innerHTML = promos.map(function(p){
    var imgSrc = p.image_url ? (p.image_url.indexOf('http')===0 ? p.image_url : '../../'+p.image_url) : null;
    var imgHtml = imgSrc
      ? '<img class="pcard-img" src="'+esc(imgSrc)+'" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'">'
        + '<div class="pcard-img-ph '+esc(p.bg_class)+'" style="display:none">'+esc(p.emoji||'🎁')+'</div>'
      : '<div class="pcard-img-ph '+esc(p.bg_class)+'">'+esc(p.emoji||'🎁')+'</div>';
    return '<div class="promo-admin-card'+(p.is_active?'':' inactive')+'">'
      +imgHtml
      +'<div class="pcard-body">'
      +(p.tag?'<div class="pcard-tag">'+esc(p.tag)+'</div>':'')
      +'<div class="pcard-title">'+esc(p.title)+'</div>'
      +(p.description?'<div class="pcard-desc">'+esc(p.description)+'</div>':'')
      +(p.promo_code?'<div class="pcard-code">'+esc(p.promo_code)+'</div>':'')
      +'<div class="pcard-actions">'
      +'<button class="btn btn-secondary btn-sm" onclick="openModal('+p.id+')">Изменить</button>'
      +'<button class="btn btn-sm" style="background:'+(p.is_active?'#6b7280':'#10b981')+';color:#fff" onclick="togglePromo('+p.id+','+(p.is_active?0:1)+')">'+(p.is_active?'Скрыть':'Показать')+'</button>'
      +'</div></div></div>';
  }).join('');
}

async function togglePromo(id, val) {
  await api('toggle','POST',{id:id,value:val});
  await load();
}

function openModal(id) {
  editId = id;
  if (id) {
    var p = promos.find(function(x){return x.id==id;})||{};
    document.getElementById('modalTitle').textContent = 'Редактировать акцию';
    document.getElementById('m_title').value = p.title||'';
    document.getElementById('m_tag').value   = p.tag||'';
    document.getElementById('m_desc').value  = p.description||'';
    document.getElementById('m_code').value  = p.promo_code||'';
    document.getElementById('m_full').value  = p.full_text||'';
    document.getElementById('m_img').value   = p.image_url||'';
    document.getElementById('m_emoji').value = p.emoji||'🎁';
    document.getElementById('m_sort').value  = p.sort_order||0;
    document.getElementById('m_active').checked = !!p.is_active;
    var bgVal = p.bg_class||'p1';
    var radio = document.querySelector('input[name=bg_class][value="'+bgVal+'"]');
    if (radio) radio.checked = true;
    var imgSrc = p.image_url ? (p.image_url.indexOf('http')===0 ? p.image_url : '../../'+p.image_url) : '';
    var prev = document.getElementById('m_photo_preview');
    if (imgSrc) { prev.src = imgSrc; prev.style.display = 'block'; } else prev.style.display = 'none';
    document.getElementById('m_del_btn').style.display = '';
  } else {
    document.getElementById('modalTitle').textContent = 'Новая акция';
    ['m_title','m_tag','m_desc','m_code','m_full','m_img','m_emoji'].forEach(function(id){document.getElementById(id).value='';});
    document.getElementById('m_sort').value = 0;
    document.getElementById('m_active').checked = true;
    document.getElementById('m_photo_preview').style.display = 'none';
    document.getElementById('m_del_btn').style.display = 'none';
    document.querySelector('input[name=bg_class][value="p1"]').checked = true;
  }
  document.getElementById('modal').classList.add('open');
  setTimeout(function(){ document.getElementById('m_title').focus(); }, 80);
}
function closeModal() { document.getElementById('modal').classList.remove('open'); }

async function savePromo() {
  var data = {
    id:          editId||0,
    title:       document.getElementById('m_title').value,
    tag:         document.getElementById('m_tag').value,
    description: document.getElementById('m_desc').value,
    promo_code:  document.getElementById('m_code').value.toUpperCase(),
    full_text:   document.getElementById('m_full').value,
    image_url:   document.getElementById('m_img').value,
    emoji:       document.getElementById('m_emoji').value||'🎁',
    bg_class:    (document.querySelector('input[name=bg_class]:checked')||{value:'p1'}).value,
    sort_order:  +document.getElementById('m_sort').value,
    is_active:   document.getElementById('m_active').checked ? 1 : 0,
  };
  var res = await api('save','POST',data);
  if (res.ok) { toast('Сохранено ✓'); closeModal(); await load(); }
  else toast('Ошибка: '+(res.error||'?'), true);
}

async function deletePromo() {
  var p = promos.find(function(x){return x.id==editId;})||{};
  if (!editId || !confirm('Удалить «'+p.title+'»?')) return;
  await api('delete','POST',{id:editId});
  toast('Удалено'); closeModal(); await load();
}

async function uploadPhoto() {
  var file = document.getElementById('m_photo_file').files[0];
  if (!file) return;
  var fd = new FormData(); fd.append('photo', file);
  var r = await fetch('promos.php?action=upload_photo', {method:'POST', body:fd});
  var res = await r.json();
  if (res.ok) {
    document.getElementById('m_img').value = res.url;
    var prev = document.getElementById('m_photo_preview');
    prev.src = '../../' + res.url; prev.style.display = 'block';
  } else toast('Ошибка загрузки: '+(res.error||'?'), true);
}

function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function toast(msg, err) {
  var el = document.getElementById('toast');
  el.textContent = msg; el.style.background = err ? '#dc2626' : '#16a34a';
  el.classList.add('show');
  setTimeout(function(){ el.classList.remove('show'); }, 2500);
}

document.getElementById('modal').addEventListener('click', function(e){ if(e.target===this) closeModal(); });
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeModal(); });
document.getElementById('m_code').addEventListener('input', function(){ this.value = this.value.toUpperCase(); });

load();
</script>
</body>
</html>
