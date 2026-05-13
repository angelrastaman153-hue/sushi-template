<?php
// Панель администратора — управление меню
// Доступ: /api/admin/menu.php
// Авторизация: Basic Auth (login: admin, password: ADMIN_PASS из config.php)

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';

// ── Авторизация ────────────────────────────────────────────
function check_auth() {
    $user = isset($_SERVER['PHP_AUTH_USER']) ? $_SERVER['PHP_AUTH_USER'] : '';
    $pass = isset($_SERVER['PHP_AUTH_PW'])   ? $_SERVER['PHP_AUTH_PW']   : '';
    if ($user === 'admin' && $pass === ADMIN_PASS) return true;
    header('WWW-Authenticate: Basic realm="Меню"');
    header('HTTP/1.0 401 Unauthorized');
    die('Доступ запрещён');
}
check_auth();

$pdo    = db();
$action = isset($_GET['action']) ? $_GET['action'] : '';

// ── JSON API ────────────────────────────────────────────────
if ($action) {
    header('Content-Type: application/json; charset=utf-8');

    if ($action === 'list_categories') {
        $rows = $pdo->query('SELECT * FROM menu_categories ORDER BY sort_order, id')->fetchAll();
        echo json_encode(['ok'=>true,'data'=>$rows],JSON_UNESCAPED_UNICODE); exit;
    }

    if ($action === 'list_items') {
        $cat = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
        if ($cat) {
            $st = $pdo->prepare('SELECT * FROM menu_items WHERE category_id=? ORDER BY sort_order,id');
            $st->execute([$cat]); $rows = $st->fetchAll();
        } else {
            $rows = $pdo->query('SELECT mi.*, mc.name as cat_name FROM menu_items mi JOIN menu_categories mc ON mi.category_id=mc.id ORDER BY mc.sort_order, mi.sort_order, mi.id')->fetchAll();
        }
        echo json_encode(['ok'=>true,'data'=>$rows],JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;

        if ($action === 'save_item') {
            $id    = isset($body['id']) ? (int)$body['id'] : 0;
            $cat   = (int)($body['category_id'] ?? 0);
            $name  = trim($body['name'] ?? '');
            $desc  = trim($body['description'] ?? '');
            $price = (float)($body['price'] ?? 0);
            $wt    = isset($body['weight_grams']) && $body['weight_grams'] !== '' ? (int)$body['weight_grams'] : null;
            $pc    = isset($body['pieces']) && $body['pieces'] !== '' ? (int)$body['pieces'] : null;
            $img   = trim($body['image_url'] ?? '');
            $emoji = trim($body['emoji'] ?? '');
            $act   = isset($body['is_active']) ? (int)$body['is_active'] : 1;
            $stp   = isset($body['is_stop'])   ? (int)$body['is_stop']   : 0;
            $srt   = (int)($body['sort_order'] ?? 0);
            if (!$name || !$cat) { echo json_encode(['ok'=>false,'error'=>'Имя и категория обязательны']); exit; }
            if ($id) {
                $pdo->prepare('UPDATE menu_items SET category_id=?,name=?,description=?,price=?,weight_grams=?,pieces=?,image_url=?,emoji=?,is_active=?,is_stop=?,sort_order=? WHERE id=?')
                    ->execute([$cat,$name,$desc,$price,$wt,$pc,$img,$emoji,$act,$stp,$srt,$id]);
            } else {
                $pdo->prepare('INSERT INTO menu_items (category_id,name,description,price,weight_grams,pieces,image_url,emoji,is_active,is_stop,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$cat,$name,$desc,$price,$wt,$pc,$img,$emoji,$act,$stp,$srt]);
                $id = $pdo->lastInsertId();
            }
            echo json_encode(['ok'=>true,'id'=>$id],JSON_UNESCAPED_UNICODE); exit;
        }

        if ($action === 'toggle_item') {
            $id  = (int)($body['id'] ?? 0);
            $col = ($body['field'] ?? '') === 'is_stop' ? 'is_stop' : 'is_active';
            $val = (int)($body['value'] ?? 0);
            $pdo->prepare("UPDATE menu_items SET $col=? WHERE id=?")->execute([$val,$id]);
            echo json_encode(['ok'=>true]); exit;
        }

        if ($action === 'delete_item') {
            $id = (int)($body['id'] ?? 0);
            $pdo->prepare('DELETE FROM menu_items WHERE id=?')->execute([$id]);
            echo json_encode(['ok'=>true]); exit;
        }

        if ($action === 'save_category') {
            $id   = isset($body['id']) ? (int)$body['id'] : 0;
            $name = trim($body['name'] ?? '');
            $slug = trim($body['slug'] ?? preg_replace('/[^a-z0-9]+/','_',strtolower($name)));
            $srt  = (int)($body['sort_order'] ?? 0);
            $act  = (int)($body['is_active'] ?? 1);
            if (!$name) { echo json_encode(['ok'=>false,'error'=>'Название обязательно']); exit; }
            if ($id) {
                $pdo->prepare('UPDATE menu_categories SET name=?,slug=?,sort_order=?,is_active=? WHERE id=?')
                    ->execute([$name,$slug,$srt,$act,$id]);
            } else {
                $pdo->prepare('INSERT INTO menu_categories (name,slug,sort_order,is_active) VALUES (?,?,?,?)')
                    ->execute([$name,$slug,$srt,$act]);
                $id = $pdo->lastInsertId();
            }
            echo json_encode(['ok'=>true,'id'=>$id],JSON_UNESCAPED_UNICODE); exit;
        }

        if ($action === 'upload_photo') {
            if (!isset($_FILES['photo'])) { echo json_encode(['ok'=>false,'error'=>'Файл не передан']); exit; }
            $file = $_FILES['photo'];
            $ext  = strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
            if (!in_array($ext,['jpg','jpeg','png','webp'])) { echo json_encode(['ok'=>false,'error'=>'Только jpg/png/webp']); exit; }
            if ($file['size'] > 4*1024*1024) { echo json_encode(['ok'=>false,'error'=>'Файл > 4MB']); exit; }
            $dir   = dirname(__DIR__,2) . '/photos/menu/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = uniqid('item_',true) . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $dir.$fname);
            echo json_encode(['ok'=>true,'url'=>'photos/menu/'.$fname],JSON_UNESCAPED_UNICODE); exit;
        }
    }

    echo json_encode(['ok'=>false,'error'=>'Unknown action']); exit;
}

// ── HTML-интерфейс ──────────────────────────────────────────
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Меню — Панель администратора</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f4f4f5;color:#1a1a1a;font-size:14px}
.app{display:flex;height:100vh;overflow:hidden}
.sidebar{width:220px;background:#1e1e2e;color:#cdd6f4;flex-shrink:0;display:flex;flex-direction:column}
.sidebar h2{padding:20px 16px;font-size:14px;text-transform:uppercase;letter-spacing:.1em;color:#89b4fa;border-bottom:1px solid rgba(255,255,255,.08)}
.sidebar-cats{overflow-y:auto;flex:1;padding:8px}
.cat-item{padding:8px 12px;border-radius:6px;cursor:pointer;margin-bottom:2px;display:flex;justify-content:space-between;align-items:center}
.cat-item:hover{background:rgba(255,255,255,.08)}
.cat-item.active{background:#313244}
.cat-item .count{font-size:11px;color:#6c7086;background:#313244;padding:2px 6px;border-radius:10px}
.cat-item.active .count{background:#1e1e2e}
.sidebar-footer{padding:12px;border-top:1px solid rgba(255,255,255,.08)}
.main{flex:1;overflow:hidden;display:flex;flex-direction:column}
.toolbar{padding:12px 16px;background:#fff;border-bottom:1px solid #e5e7eb;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.toolbar h3{flex:1;font-size:16px}
.btn{padding:7px 14px;border:none;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:5px}
.btn-primary{background:#3b82f6;color:#fff}
.btn-primary:hover{background:#2563eb}
.btn-secondary{background:#e5e7eb;color:#374151}
.btn-secondary:hover{background:#d1d5db}
.btn-danger{background:#ef4444;color:#fff}
.btn-danger:hover{background:#dc2626}
.btn-sm{padding:4px 10px;font-size:12px}
.items-grid{overflow-y:auto;flex:1;padding:16px;display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;align-content:start}
.item-card{background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.08);border:1px solid #e5e7eb;transition:box-shadow .15s}
.item-card:hover{box-shadow:0 4px 12px rgba(0,0,0,.12)}
.item-card.inactive{opacity:.5}
.item-card.stop{border-color:#f59e0b}
.item-img{width:100%;height:130px;object-fit:cover;background:#f3f4f6;display:block}
.item-img-placeholder{width:100%;height:130px;background:#f3f4f6;display:flex;align-items:center;justify-content:center;font-size:36px}
.item-body{padding:10px}
.item-name{font-weight:600;margin-bottom:4px;line-height:1.3}
.item-meta{font-size:12px;color:#6b7280;margin-bottom:8px}
.item-price{font-size:16px;font-weight:700;color:#111}
.item-actions{display:flex;gap:6px;margin-top:10px;flex-wrap:wrap}
.badge{display:inline-block;padding:2px 7px;border-radius:20px;font-size:11px;font-weight:600}
.badge-stop{background:#fef3c7;color:#92400e}
.badge-inactive{background:#fee2e2;color:#991b1b}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:#fff;border-radius:12px;width:520px;max-width:95vw;max-height:90vh;overflow-y:auto;padding:24px}
.modal h3{margin-bottom:16px;font-size:18px}
.form-row{margin-bottom:14px}
.form-row label{display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:5px}
.form-input{width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:14px;font-family:inherit}
.form-input:focus{outline:none;border-color:#3b82f6}
.form-row-2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.img-preview{width:100%;height:120px;object-fit:cover;border-radius:6px;margin-top:8px;display:none}
.toggle-switch{position:relative;display:inline-flex;align-items:center;gap:8px;cursor:pointer;user-select:none}
.toggle-switch input{display:none}
.toggle-track{width:40px;height:22px;background:#d1d5db;border-radius:11px;position:relative;transition:.2s}
.toggle-track::after{content:'';position:absolute;left:3px;top:3px;width:16px;height:16px;background:#fff;border-radius:50%;transition:.2s}
input:checked~.toggle-track{background:#3b82f6}
input:checked~.toggle-track::after{left:21px}
.empty{padding:48px;text-align:center;color:#6b7280;grid-column:1/-1}
.toast{position:fixed;bottom:20px;right:20px;background:#111;color:#fff;padding:10px 18px;border-radius:8px;font-size:14px;opacity:0;pointer-events:none;transition:opacity .3s}
.toast.show{opacity:1}
@media(max-width:600px){.sidebar{width:56px}.sidebar h2,.cat-item .count{display:none}.cat-item{padding:10px;justify-content:center}}
</style>
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <h2>Категории</h2>
    <div class="sidebar-cats" id="catList"></div>
    <div class="sidebar-footer">
      <button class="btn btn-secondary" style="width:100%;font-size:12px" onclick="openCatModal(null)">+ Категория</button>
    </div>
  </aside>

  <div class="main">
    <div class="toolbar">
      <h3 id="catTitle">Все позиции</h3>
      <button class="btn btn-primary" onclick="openItemModal(null)">+ Добавить позицию</button>
      <a href="../operator/" class="btn btn-secondary">Заказы</a>
    </div>
    <div class="items-grid" id="itemsGrid">
      <div class="empty">Выберите категорию</div>
    </div>
  </div>
</div>

<!-- Модальное окно редактирования позиции -->
<div class="modal-overlay" id="itemModal">
  <div class="modal">
    <h3 id="itemModalTitle">Новая позиция</h3>
    <div class="form-row">
      <label>Название *</label>
      <input class="form-input" id="im_name" placeholder="Филадельфия классическая">
    </div>
    <div class="form-row">
      <label>Категория *</label>
      <select class="form-input" id="im_cat"></select>
    </div>
    <div class="form-row-2">
      <div class="form-row" style="margin:0">
        <label>Цена (₽) *</label>
        <input class="form-input" id="im_price" type="number" min="0" step="1">
      </div>
      <div class="form-row" style="margin:0">
        <label>Вес (г)</label>
        <input class="form-input" id="im_weight" type="number" min="0">
      </div>
    </div>
    <div class="form-row-2">
      <div class="form-row" style="margin:0">
        <label>Кол-во штук</label>
        <input class="form-input" id="im_pieces" type="number" min="0">
      </div>
      <div class="form-row" style="margin:0">
        <label>Эмодзи</label>
        <input class="form-input" id="im_emoji" placeholder="🍣" maxlength="4">
      </div>
    </div>
    <div class="form-row">
      <label>Описание</label>
      <textarea class="form-input" id="im_desc" rows="2" placeholder="Тунец, огурец, сливочный сыр..."></textarea>
    </div>
    <div class="form-row">
      <label>Фото (загрузить)</label>
      <input type="file" id="im_photo_file" accept="image/*" onchange="uploadPhoto()">
      <img id="im_photo_preview" class="img-preview">
    </div>
    <div class="form-row">
      <label>Ссылка на фото (или введи вручную)</label>
      <input class="form-input" id="im_image_url" placeholder="photos/menu/item_123.jpg">
    </div>
    <div class="form-row" style="display:flex;gap:24px">
      <label class="toggle-switch">
        <input type="checkbox" id="im_active" checked>
        <span class="toggle-track"></span>
        Активна
      </label>
      <label class="toggle-switch">
        <input type="checkbox" id="im_stop">
        <span class="toggle-track"></span>
        Стоп-лист
      </label>
    </div>
    <div class="form-row">
      <label>Сортировка</label>
      <input class="form-input" id="im_sort" type="number" value="0">
    </div>
    <div style="display:flex;gap:8px;margin-top:16px">
      <button class="btn btn-primary" onclick="saveItem()">Сохранить</button>
      <button class="btn btn-secondary" onclick="closeItemModal()">Отмена</button>
      <button class="btn btn-danger btn-sm" id="im_delete_btn" style="margin-left:auto" onclick="deleteItem()">Удалить</button>
    </div>
  </div>
</div>

<!-- Модальное окно категории -->
<div class="modal-overlay" id="catModal">
  <div class="modal" style="width:360px">
    <h3 id="catModalTitle">Новая категория</h3>
    <div class="form-row">
      <label>Название *</label>
      <input class="form-input" id="cm_name" placeholder="Роллы">
    </div>
    <div class="form-row">
      <label>Slug (ID для URL)</label>
      <input class="form-input" id="cm_slug" placeholder="rolls">
    </div>
    <div class="form-row-2">
      <div class="form-row" style="margin:0">
        <label>Сортировка</label>
        <input class="form-input" id="cm_sort" type="number" value="0">
      </div>
      <div class="form-row" style="margin:0;display:flex;align-items:flex-end">
        <label class="toggle-switch">
          <input type="checkbox" id="cm_active" checked>
          <span class="toggle-track"></span>
          Активна
        </label>
      </div>
    </div>
    <div style="display:flex;gap:8px;margin-top:16px">
      <button class="btn btn-primary" onclick="saveCat()">Сохранить</button>
      <button class="btn btn-secondary" onclick="closeCatModal()">Отмена</button>
    </div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
var cats = [], items = [], currentCatId = null, editItemId = null, editCatId = null;

async function api(action, method, data) {
  var url = 'menu.php?action=' + action;
  var opts = { method: method || 'GET' };
  if (method === 'POST') {
    opts.headers = {'Content-Type':'application/json'};
    opts.body = JSON.stringify(data || {});
  }
  var r = await fetch(url, opts);
  return r.json();
}

async function loadCats() {
  var res = await api('list_categories');
  cats = res.data || [];
  renderCats();
}

function renderCats() {
  var el = document.getElementById('catList');
  el.innerHTML = [
    '<div class="cat-item'+(currentCatId===null?' active':'')+'\" onclick="selectCat(null)">Все<span class="count">'+items.length+'</span></div>'
  ].concat(cats.map(function(c){
    var cnt = items.filter(function(i){return i.category_id==c.id}).length;
    return '<div class="cat-item'+(currentCatId==c.id?' active':'')+'\" onclick="selectCat('+c.id+')">'+
      (c.is_active?'':'<s>')+c.name+(c.is_active?'':'</s>')+
      '<span class="count">'+cnt+'</span></div>';
  })).join('');
}

async function loadItems(catId) {
  var url = catId ? 'menu.php?action=list_items&cat='+catId : 'menu.php?action=list_items';
  var res = await (await fetch(url)).json();
  items = res.data || [];
  renderItems();
}

async function selectCat(id) {
  currentCatId = id;
  var title = id ? (cats.find(function(c){return c.id==id})||{name:'...'}).name : 'Все позиции';
  document.getElementById('catTitle').textContent = title;
  await loadItems(id);
  renderCats();
}

function renderItems() {
  var grid = document.getElementById('itemsGrid');
  if (!items.length) { grid.innerHTML = '<div class="empty">Нет позиций. Нажмите «+ Добавить»</div>'; return; }
  grid.innerHTML = items.map(function(it){
    var imgHtml = it.image_url
      ? '<img class="item-img" src="../../'+it.image_url+'" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'">'
        + '<div class="item-img-placeholder" style="display:none">'+(it.emoji||'🍣')+'</div>'
      : '<div class="item-img-placeholder">'+(it.emoji||'🍣')+'</div>';
    var badges = (it.is_stop?'<span class="badge badge-stop">Стоп</span>':'') +
                 (!it.is_active?'<span class="badge badge-inactive">Скрыта</span>':'');
    var meta = [it.weight_grams?it.weight_grams+'г':'', it.pieces?it.pieces+' шт':''].filter(Boolean).join(' · ');
    return '<div class="item-card'+(it.is_active?'':' inactive')+(it.is_stop?' stop':'')+'">'+
      imgHtml+
      '<div class="item-body">'+
      '<div class="item-name">'+it.name+'</div>'+
      (meta?'<div class="item-meta">'+meta+'</div>':'')+
      '<div style="display:flex;align-items:center;gap:8px">'+
      '<div class="item-price">'+it.price+' ₽</div>'+badges+
      '</div>'+
      '<div class="item-actions">'+
      '<button class="btn btn-secondary btn-sm" onclick="openItemModal('+it.id+')">Изм.</button>'+
      '<button class="btn btn-sm" style="background:'+(it.is_stop?'#10b981':'#f59e0b')+';color:#fff" onclick="toggleField('+it.id+',\'is_stop\','+(it.is_stop?0:1)+')">'+(it.is_stop?'Убрать из стоп':'Стоп')+' </button>'+
      '<button class="btn btn-sm" style="background:'+(it.is_active?'#6b7280':'#10b981')+';color:#fff" onclick="toggleField('+it.id+',\'is_active\','+(it.is_active?0:1)+')">'+(it.is_active?'Скрыть':'Показать')+'</button>'+
      '</div></div></div>';
  }).join('');
}

async function toggleField(id, field, val) {
  await api('toggle_item','POST',{id:id,field:field,value:val});
  await loadItems(currentCatId);
  renderCats();
}

// ── Модалка позиции ─────────────────────────────
function openItemModal(id) {
  editItemId = id;
  var modal = document.getElementById('itemModal');
  var sel = document.getElementById('im_cat');
  sel.innerHTML = cats.map(function(c){return '<option value="'+c.id+'">'+c.name+'</option>'}).join('');

  if (id) {
    var it = items.find(function(i){return i.id==id}) || {};
    document.getElementById('itemModalTitle').textContent = 'Редактировать: ' + it.name;
    document.getElementById('im_name').value    = it.name || '';
    document.getElementById('im_desc').value    = it.description || '';
    document.getElementById('im_price').value   = it.price || '';
    document.getElementById('im_weight').value  = it.weight_grams || '';
    document.getElementById('im_pieces').value  = it.pieces || '';
    document.getElementById('im_emoji').value   = it.emoji || '';
    document.getElementById('im_image_url').value = it.image_url || '';
    document.getElementById('im_active').checked = !!it.is_active;
    document.getElementById('im_stop').checked   = !!it.is_stop;
    document.getElementById('im_sort').value    = it.sort_order || 0;
    sel.value = it.category_id;
    var prev = document.getElementById('im_photo_preview');
    if (it.image_url) { prev.src='../../'+it.image_url; prev.style.display='block'; } else prev.style.display='none';
    document.getElementById('im_delete_btn').style.display='';
  } else {
    document.getElementById('itemModalTitle').textContent = 'Новая позиция';
    ['im_name','im_desc','im_price','im_weight','im_pieces','im_emoji','im_image_url'].forEach(function(id){document.getElementById(id).value='';});
    document.getElementById('im_active').checked = true;
    document.getElementById('im_stop').checked   = false;
    document.getElementById('im_sort').value = 0;
    document.getElementById('im_photo_preview').style.display = 'none';
    document.getElementById('im_delete_btn').style.display = 'none';
    if (currentCatId) sel.value = currentCatId;
  }
  modal.classList.add('open');
}

function closeItemModal() { document.getElementById('itemModal').classList.remove('open'); }

async function saveItem() {
  var data = {
    id: editItemId || 0,
    category_id: +document.getElementById('im_cat').value,
    name:        document.getElementById('im_name').value,
    description: document.getElementById('im_desc').value,
    price:       +document.getElementById('im_price').value,
    weight_grams:document.getElementById('im_weight').value,
    pieces:      document.getElementById('im_pieces').value,
    emoji:       document.getElementById('im_emoji').value,
    image_url:   document.getElementById('im_image_url').value,
    is_active:   document.getElementById('im_active').checked ? 1 : 0,
    is_stop:     document.getElementById('im_stop').checked ? 1 : 0,
    sort_order:  +document.getElementById('im_sort').value,
  };
  var res = await api('save_item','POST',data);
  if (res.ok) { toast('Сохранено'); closeItemModal(); await loadItems(currentCatId); renderCats(); }
  else toast('Ошибка: '+(res.error||'?'), true);
}

async function deleteItem() {
  if (!editItemId || !confirm('Удалить позицию?')) return;
  await api('delete_item','POST',{id:editItemId});
  toast('Удалено'); closeItemModal(); await loadItems(currentCatId); renderCats();
}

async function uploadPhoto() {
  var file = document.getElementById('im_photo_file').files[0];
  if (!file) return;
  var fd = new FormData(); fd.append('photo', file);
  var r = await fetch('menu.php?action=upload_photo', {method:'POST', body:fd});
  var res = await r.json();
  if (res.ok) {
    document.getElementById('im_image_url').value = res.url;
    var prev = document.getElementById('im_photo_preview');
    prev.src = '../../' + res.url; prev.style.display = 'block';
  } else toast('Ошибка загрузки: '+(res.error||'?'), true);
}

// ── Модалка категории ───────────────────────────
function openCatModal(id) {
  editCatId = id;
  if (id) {
    var c = cats.find(function(c){return c.id==id}) || {};
    document.getElementById('catModalTitle').textContent = 'Редактировать категорию';
    document.getElementById('cm_name').value   = c.name || '';
    document.getElementById('cm_slug').value   = c.slug || '';
    document.getElementById('cm_sort').value   = c.sort_order || 0;
    document.getElementById('cm_active').checked = !!c.is_active;
  } else {
    document.getElementById('catModalTitle').textContent = 'Новая категория';
    document.getElementById('cm_name').value = '';
    document.getElementById('cm_slug').value = '';
    document.getElementById('cm_sort').value = 0;
    document.getElementById('cm_active').checked = true;
  }
  document.getElementById('catModal').classList.add('open');
}
function closeCatModal() { document.getElementById('catModal').classList.remove('open'); }

async function saveCat() {
  var res = await api('save_category','POST',{
    id: editCatId || 0,
    name:       document.getElementById('cm_name').value,
    slug:       document.getElementById('cm_slug').value,
    sort_order: +document.getElementById('cm_sort').value,
    is_active:  document.getElementById('cm_active').checked ? 1 : 0,
  });
  if (res.ok) { toast('Сохранено'); closeCatModal(); await loadCats(); await loadItems(currentCatId); }
  else toast('Ошибка: '+(res.error||'?'), true);
}

function toast(msg, err) {
  var el = document.getElementById('toast');
  el.textContent = msg; el.style.background = err?'#dc2626':'#111';
  el.classList.add('show');
  setTimeout(function(){ el.classList.remove('show'); }, 2500);
}

// Автозаполнение slug из имени
document.getElementById('cm_name').addEventListener('input', function(){
  var slug = this.value.toLowerCase()
    .replace(/[а-яёa-z]+/gi, function(w){return w;})
    .replace(/\s+/g,'_').replace(/[^a-zA-Zа-яё0-9_]/gi,'').slice(0,50);
  document.getElementById('cm_slug').value = slug;
});

// Загружаем данные при старте
(async function(){
  await loadCats();
  await loadItems(null);
  renderCats();
})();
</script>
</body>
</html>
