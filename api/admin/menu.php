<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';

function check_auth() {
    $user = isset($_SERVER['PHP_AUTH_USER']) ? $_SERVER['PHP_AUTH_USER'] : '';
    $pass = isset($_SERVER['PHP_AUTH_PW'])   ? $_SERVER['PHP_AUTH_PW']   : '';
    if ($user === 'admin' && $pass === ADMIN_PASS) return true;
    header('WWW-Authenticate: Basic realm="Меню"');
    header('HTTP/1.0 401 Unauthorized');
    die('Доступ запрещён');
}
check_auth();

$pdo = db();

// Auto-migrate new columns
$new_cols = ['variants TEXT NULL','modifiers TEXT NULL','tags TEXT NULL','volume_ml INT NULL'];
foreach ($new_cols as $col) {
    try { $pdo->exec("ALTER TABLE menu_items ADD COLUMN $col"); } catch(Exception $e){}
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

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
        $body = json_decode(file_get_contents('php://input'), true);
        if (!$body) $body = $_POST;

        if ($action === 'save_item') {
            $id    = isset($body['id']) ? (int)$body['id'] : 0;
            $cat   = (int)(isset($body['category_id']) ? $body['category_id'] : 0);
            $name  = trim(isset($body['name']) ? $body['name'] : '');
            $desc  = trim(isset($body['description']) ? $body['description'] : '');
            $price = (float)(isset($body['price']) ? $body['price'] : 0);
            $wt    = isset($body['weight_grams']) && $body['weight_grams'] !== '' ? (int)$body['weight_grams'] : null;
            $pc    = isset($body['pieces']) && $body['pieces'] !== '' ? (int)$body['pieces'] : null;
            $vol   = isset($body['volume_ml']) && $body['volume_ml'] !== '' ? (int)$body['volume_ml'] : null;
            $img   = trim(isset($body['image_url']) ? $body['image_url'] : '');
            $emoji = trim(isset($body['emoji']) ? $body['emoji'] : '');
            $act   = isset($body['is_active']) ? (int)$body['is_active'] : 1;
            $stp   = isset($body['is_stop'])   ? (int)$body['is_stop']   : 0;
            $srt   = (int)(isset($body['sort_order']) ? $body['sort_order'] : 0);
            $variants  = isset($body['variants'])  && is_array($body['variants'])  ? json_encode($body['variants'],JSON_UNESCAPED_UNICODE)  : null;
            $modifiers = isset($body['modifiers']) && is_array($body['modifiers']) ? json_encode($body['modifiers'],JSON_UNESCAPED_UNICODE) : null;
            $tags      = isset($body['tags'])      && is_array($body['tags'])      ? json_encode($body['tags'],JSON_UNESCAPED_UNICODE)      : null;
            if (!$name || !$cat) { echo json_encode(['ok'=>false,'error'=>'Имя и категория обязательны']); exit; }
            if ($id) {
                $pdo->prepare('UPDATE menu_items SET category_id=?,name=?,description=?,price=?,weight_grams=?,pieces=?,volume_ml=?,image_url=?,emoji=?,is_active=?,is_stop=?,sort_order=?,variants=?,modifiers=?,tags=? WHERE id=?')
                    ->execute([$cat,$name,$desc,$price,$wt,$pc,$vol,$img,$emoji,$act,$stp,$srt,$variants,$modifiers,$tags,$id]);
            } else {
                $pdo->prepare('INSERT INTO menu_items (category_id,name,description,price,weight_grams,pieces,volume_ml,image_url,emoji,is_active,is_stop,sort_order,variants,modifiers,tags) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$cat,$name,$desc,$price,$wt,$pc,$vol,$img,$emoji,$act,$stp,$srt,$variants,$modifiers,$tags]);
                $id = $pdo->lastInsertId();
            }
            echo json_encode(['ok'=>true,'id'=>$id],JSON_UNESCAPED_UNICODE); exit;
        }

        if ($action === 'toggle_item') {
            $id  = (int)(isset($body['id']) ? $body['id'] : 0);
            $col = (isset($body['field']) ? $body['field'] : '') === 'is_stop' ? 'is_stop' : 'is_active';
            $val = (int)(isset($body['value']) ? $body['value'] : 0);
            $pdo->prepare("UPDATE menu_items SET $col=? WHERE id=?")->execute([$val,$id]);
            echo json_encode(['ok'=>true]); exit;
        }

        if ($action === 'delete_item') {
            $id = (int)(isset($body['id']) ? $body['id'] : 0);
            $pdo->prepare('DELETE FROM menu_items WHERE id=?')->execute([$id]);
            echo json_encode(['ok'=>true]); exit;
        }

        if ($action === 'save_category') {
            $id   = isset($body['id']) ? (int)$body['id'] : 0;
            $name = trim(isset($body['name']) ? $body['name'] : '');
            $slug = trim(isset($body['slug']) ? $body['slug'] : preg_replace('/[^a-z0-9]+/','_',strtolower($name)));
            $srt  = (int)(isset($body['sort_order']) ? $body['sort_order'] : 0);
            $act  = (int)(isset($body['is_active']) ? $body['is_active'] : 1);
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
            $dir = dirname(__DIR__,2) . '/photos/menu/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = uniqid('item_',true) . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $dir.$fname);
            echo json_encode(['ok'=>true,'url'=>'photos/menu/'.$fname],JSON_UNESCAPED_UNICODE); exit;
        }
    }

    echo json_encode(['ok'=>false,'error'=>'Unknown action']); exit;
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Меню — Администратор</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f4f4f5;color:#1a1a1a;font-size:14px}
.app{display:flex;height:100vh;overflow:hidden}
/* Sidebar */
.sidebar{width:220px;background:#1e1e2e;color:#cdd6f4;flex-shrink:0;display:flex;flex-direction:column}
.sidebar h2{padding:18px 16px 14px;font-size:13px;text-transform:uppercase;letter-spacing:.1em;color:#89b4fa;border-bottom:1px solid rgba(255,255,255,.08)}
.sidebar-cats{overflow-y:auto;flex:1;padding:8px}
.cat-item{padding:8px 12px;border-radius:6px;cursor:pointer;margin-bottom:2px;display:flex;justify-content:space-between;align-items:center;font-size:13px}
.cat-item:hover{background:rgba(255,255,255,.08)}
.cat-item.active{background:#313244}
.cat-item .count{font-size:11px;color:#6c7086;background:#313244;padding:2px 6px;border-radius:10px;flex-shrink:0}
.cat-item.active .count{background:#1e1e2e}
.sidebar-footer{padding:12px;border-top:1px solid rgba(255,255,255,.08)}
/* Main */
.main{flex:1;overflow:hidden;display:flex;flex-direction:column}
.toolbar{padding:12px 16px;background:#fff;border-bottom:1px solid #e5e7eb;display:flex;gap:8px;align-items:center}
.toolbar h3{flex:1;font-size:16px;font-weight:700}
.btn{padding:7px 14px;border:none;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:5px;text-decoration:none}
.btn-primary{background:#3b82f6;color:#fff}
.btn-primary:hover{background:#2563eb}
.btn-secondary{background:#e5e7eb;color:#374151}
.btn-secondary:hover{background:#d1d5db}
.btn-danger{background:#ef4444;color:#fff}
.btn-danger:hover{background:#dc2626}
.btn-sm{padding:4px 10px;font-size:12px}
/* Item list */
.items-list{overflow-y:auto;flex:1;padding:12px 16px}
.item-row{background:#fff;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:6px;overflow:hidden;transition:box-shadow .15s}
.item-row:hover{box-shadow:0 2px 8px rgba(0,0,0,.08)}
.item-row.open{border-color:#3b82f6;box-shadow:0 2px 12px rgba(59,130,246,.15)}
.item-row.inactive .row-header{opacity:.55}
.row-header{display:flex;align-items:center;gap:10px;padding:9px 12px;cursor:pointer;user-select:none}
.row-thumb{width:46px;height:46px;object-fit:cover;border-radius:6px;flex-shrink:0;background:#f3f4f6}
.row-thumb-ph{width:46px;height:46px;background:#f3f4f6;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0}
.row-info{flex:1;min-width:0}
.row-name{font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.row-sub{font-size:11px;color:#9ca3af;margin-top:1px}
.row-price{font-weight:700;font-size:15px;white-space:nowrap;margin-right:4px}
.row-badges{display:flex;gap:4px;flex-shrink:0}
.badge{display:inline-flex;align-items:center;padding:2px 7px;border-radius:20px;font-size:11px;font-weight:600}
.badge-stop{background:#fef3c7;color:#92400e}
.badge-inactive{background:#fee2e2;color:#991b1b}
.badge-tag{background:#eff6ff;color:#1d4ed8}
.row-arrow{width:26px;height:26px;border:none;background:none;cursor:pointer;color:#9ca3af;font-size:18px;flex-shrink:0;transition:transform .2s;line-height:1}
.item-row.open .row-arrow{transform:rotate(180deg)}
/* Expanded body */
.row-body{display:none;border-top:1px solid #f0f0f0;padding:16px;background:#fafafa}
.item-row.open .row-body{display:block}
/* Tabs */
.tabs{display:flex;gap:0;margin-bottom:16px;border-bottom:2px solid #e5e7eb}
.tab-btn{padding:7px 16px;border:none;background:none;font-size:13px;font-weight:600;color:#6b7280;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:color .15s}
.tab-btn:hover{color:#374151}
.tab-btn.active{color:#3b82f6;border-bottom-color:#3b82f6}
.tab-pane{display:none}
.tab-pane.active{display:block}
/* Forms */
.form-row{margin-bottom:12px}
.form-row label{display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px}
.form-input{width:100%;padding:7px 11px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;font-family:inherit;background:#fff}
.form-input:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 2px rgba(59,130,246,.15)}
.form-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.form-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px}
/* Toggle */
.toggle-wrap{display:inline-flex;align-items:center;gap:8px;cursor:pointer;user-select:none}
.toggle-wrap input{display:none}
.toggle-track{width:38px;height:20px;background:#d1d5db;border-radius:10px;position:relative;transition:.2s;flex-shrink:0}
.toggle-track::after{content:'';position:absolute;left:2px;top:2px;width:16px;height:16px;background:#fff;border-radius:50%;transition:.2s}
.toggle-wrap input:checked~.toggle-track{background:#3b82f6}
.toggle-wrap input:checked~.toggle-track::after{left:20px}
/* Photo */
.photo-row{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.photo-thumb-lg{width:72px;height:72px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;flex-shrink:0}
.photo-thumb-lg.hidden{display:none}
.photo-actions{display:flex;flex-direction:column;gap:6px}
.btn-upload{position:relative;overflow:hidden;display:inline-block}
.btn-upload input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;font-size:0}
/* Variants table */
.var-table{width:100%;border-collapse:collapse;margin-bottom:8px}
.var-table th{font-size:11px;font-weight:600;color:#6b7280;text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb}
.var-table td{padding:3px 4px;vertical-align:middle}
.var-table td input{width:100%;padding:5px 7px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;background:#fff}
.var-table td input:focus{outline:none;border-color:#3b82f6}
.btn-del-row{padding:3px 7px;background:none;border:none;color:#d1d5db;cursor:pointer;font-size:18px;line-height:1}
.btn-del-row:hover{color:#ef4444}
.btn-add-row{margin-top:4px;padding:5px 12px;background:#f0fdf4;color:#16a34a;border:1px dashed #86efac;border-radius:6px;cursor:pointer;font-size:12px;font-weight:600}
.btn-add-row:hover{background:#dcfce7}
/* Modifiers */
.mod-row{display:flex;gap:8px;align-items:center;margin-bottom:6px}
.mod-row input{flex:1;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff}
.mod-row input:focus{outline:none;border-color:#3b82f6}
.mod-row select{padding:6px 8px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff;width:120px}
.mod-row .price-in{width:80px!important;flex:none}
/* Tags */
.tags-grid{display:flex;flex-wrap:wrap;gap:8px;padding:4px 0}
.tag-pill input{display:none}
.tag-pill label{display:inline-block;padding:5px 13px;border:1.5px solid #d1d5db;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;color:#6b7280;transition:.15s}
.tag-pill label:hover{border-color:#93c5fd;color:#3b82f6}
.tag-pill input:checked + label{background:#3b82f6;color:#fff;border-color:#3b82f6}
/* Row action buttons */
.row-actions{display:flex;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid #e5e7eb;align-items:center}
/* Modal (new item only) */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:#fff;border-radius:12px;width:480px;max-width:95vw;max-height:90vh;overflow-y:auto;padding:24px}
.modal h3{margin-bottom:16px;font-size:17px;font-weight:700}
/* Empty */
.empty{padding:48px;text-align:center;color:#6b7280}
/* Toast */
.toast{position:fixed;bottom:20px;right:20px;background:#111;color:#fff;padding:10px 18px;border-radius:8px;font-size:14px;opacity:0;pointer-events:none;transition:opacity .3s;z-index:9999}
.toast.show{opacity:1}
/* Search */
.search-box{padding:6px 10px;border:1px solid #e5e7eb;border-radius:6px;font-size:13px;width:200px}
.search-box:focus{outline:none;border-color:#3b82f6}
@media(max-width:640px){.sidebar{width:54px}.sidebar h2,.cat-item .count,.cat-item span:first-child{display:none}.row-thumb,.row-thumb-ph{width:36px;height:36px}}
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
      <input class="search-box" id="searchBox" placeholder="Поиск..." oninput="filterItems()">
      <button class="btn btn-primary" onclick="openNewItemModal()">+ Позиция</button>
      <a href="promos.php" class="btn btn-secondary">🎁 Акции</a>
      <a href="../operator/" class="btn btn-secondary">Заказы</a>
    </div>
    <div class="items-list" id="itemsList">
      <div class="empty">Загрузка...</div>
    </div>
  </div>
</div>

<!-- Модалка: новая позиция -->
<div class="modal-overlay" id="newItemModal">
  <div class="modal">
    <h3>Новая позиция</h3>
    <div class="form-row">
      <label>Название *</label>
      <input class="form-input" id="ni_name" placeholder="Филадельфия">
    </div>
    <div class="form-row">
      <label>Категория *</label>
      <select class="form-input" id="ni_cat"></select>
    </div>
    <div class="form-grid-2">
      <div class="form-row" style="margin:0">
        <label>Цена (₽) *</label>
        <input class="form-input" id="ni_price" type="number" min="0">
      </div>
      <div class="form-row" style="margin:0">
        <label>Вес (г)</label>
        <input class="form-input" id="ni_weight" type="number" min="0">
      </div>
    </div>
    <div style="margin-top:12px;display:flex;gap:8px">
      <button class="btn btn-primary" onclick="saveNewItem()">Создать</button>
      <button class="btn btn-secondary" onclick="closeNewItemModal()">Отмена</button>
    </div>
  </div>
</div>

<!-- Модалка: категория -->
<div class="modal-overlay" id="catModal">
  <div class="modal" style="width:360px">
    <h3 id="catModalTitle">Новая категория</h3>
    <div class="form-row">
      <label>Название *</label>
      <input class="form-input" id="cm_name" placeholder="Роллы">
    </div>
    <div class="form-row">
      <label>Slug</label>
      <input class="form-input" id="cm_slug" placeholder="rolls">
    </div>
    <div class="form-grid-2">
      <div class="form-row" style="margin:0">
        <label>Сортировка</label>
        <input class="form-input" id="cm_sort" type="number" value="0">
      </div>
      <div class="form-row" style="margin:0;display:flex;align-items:flex-end;padding-bottom:2px">
        <label class="toggle-wrap">
          <input type="checkbox" id="cm_active" checked>
          <span class="toggle-track"></span> Активна
        </label>
      </div>
    </div>
    <div style="display:flex;gap:8px;margin-top:14px">
      <button class="btn btn-primary" onclick="saveCat()">Сохранить</button>
      <button class="btn btn-secondary" onclick="closeCatModal()">Отмена</button>
    </div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
var cats = [], items = [], currentCatId = null, expandedId = null, editCatId = null;
var searchQuery = '';

var TAGS = ['Хит продаж','Новинка','Острое','Вегетарианское','Без глютена','Рекомендуем','Акция','Популярное'];

// ── API ──────────────────────────────────────────────────────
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

// ── Categories ───────────────────────────────────────────────
async function loadCats() {
  var res = await api('list_categories');
  cats = res.data || [];
  renderCats();
}

function renderCats() {
  var el = document.getElementById('catList');
  var visible = searchQuery ? items : items;
  el.innerHTML = [
    '<div class="cat-item'+(currentCatId===null?' active':'')+'" onclick="selectCat(null)">Все<span class="count">'+items.length+'</span></div>'
  ].concat(cats.map(function(c){
    var cnt = items.filter(function(i){return i.category_id==c.id}).length;
    return '<div class="cat-item'+(currentCatId==c.id?' active':'')+'" onclick="selectCat('+c.id+')">'
      +(c.is_active?'':'<s>')+c.name+(c.is_active?'':'</s>')
      +'<span class="count">'+cnt+'</span></div>';
  })).join('');
}

// ── Items ────────────────────────────────────────────────────
async function loadItems(catId) {
  var url = catId ? 'menu.php?action=list_items&cat='+catId : 'menu.php?action=list_items';
  var res = await (await fetch(url)).json();
  items = res.data || [];
  expandedId = null;
  renderItems();
}

async function selectCat(id) {
  currentCatId = id;
  document.getElementById('searchBox').value = '';
  searchQuery = '';
  var title = id ? (cats.find(function(c){return c.id==id})||{name:'...'}).name : 'Все позиции';
  document.getElementById('catTitle').textContent = title;
  await loadItems(id);
  renderCats();
}

function filterItems() {
  searchQuery = document.getElementById('searchBox').value.toLowerCase().trim();
  renderItems();
}

function getVisibleItems() {
  if (!searchQuery) return items;
  return items.filter(function(i){ return i.name.toLowerCase().indexOf(searchQuery) >= 0; });
}

function renderItems() {
  var list = document.getElementById('itemsList');
  var visible = getVisibleItems();
  if (!visible.length) {
    list.innerHTML = '<div class="empty">'+(searchQuery ? 'Ничего не найдено' : 'Нет позиций')+'</div>';
    return;
  }
  list.innerHTML = visible.map(function(it){ return buildRow(it); }).join('');
  // Re-open expanded row if still visible
  if (expandedId !== null) {
    var it = items.find(function(i){ return i.id == expandedId; });
    if (it) {
      var row = document.getElementById('row-'+expandedId);
      if (row) { row.querySelector('.row-body').innerHTML = buildEditForm(it); row.classList.add('open'); }
    }
  }
}

function buildRow(it) {
  var imgSrc = it.image_url ? (it.image_url.indexOf('http')===0 ? it.image_url : '../../'+it.image_url) : null;
  var thumb = imgSrc
    ? '<img class="row-thumb" src="'+esc(imgSrc)+'" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'">'
      + '<div class="row-thumb-ph" style="display:none">'+(it.emoji||'🍣')+'</div>'
    : '<div class="row-thumb-ph">'+(it.emoji||'🍣')+'</div>';

  var meta = [];
  if (it.weight_grams) meta.push(it.weight_grams+'г');
  if (it.pieces) meta.push(it.pieces+' шт');
  if (it.volume_ml) meta.push(it.volume_ml+'мл');
  var catName = it.cat_name || '';

  var badges = '';
  if (it.is_stop) badges += '<span class="badge badge-stop">Стоп</span>';
  if (!it.is_active) badges += '<span class="badge badge-inactive">Скрыта</span>';
  var tags = [];
  try { tags = it.tags ? JSON.parse(it.tags) : []; } catch(e){}
  if (tags.length) badges += '<span class="badge badge-tag">'+esc(tags[0])+(tags.length>1?' +':'')+'</span>';

  var priceStr = '';
  var variants = [];
  try { variants = it.variants ? JSON.parse(it.variants) : []; } catch(e){}
  if (variants.length) {
    priceStr = 'от '+Math.min.apply(null, variants.map(function(v){return +v.price||0}))+'&thinsp;₽';
  } else {
    priceStr = it.price+'&thinsp;₽';
  }

  return '<div class="item-row'+(it.is_active?'':' inactive')+'" id="row-'+it.id+'">'
    +'<div class="row-header" onclick="toggleRow('+it.id+')">'
    +thumb
    +'<div class="row-info"><div class="row-name">'+esc(it.name)+'</div>'
    +'<div class="row-sub">'+(catName?esc(catName)+' · ':'')+meta.join(' · ')+'</div></div>'
    +'<div class="row-price">'+priceStr+'</div>'
    +'<div class="row-badges">'+badges+'</div>'
    +'<button class="row-arrow">&#8964;</button>'
    +'</div>'
    +'<div class="row-body"></div>'
    +'</div>';
}

// ── Toggle row ───────────────────────────────────────────────
function toggleRow(id) {
  if (expandedId === id) { collapseRow(id); return; }
  if (expandedId !== null) collapseRow(expandedId);
  var it = items.find(function(i){ return i.id == id; });
  if (!it) return;
  var row = document.getElementById('row-'+id);
  if (!row) return;
  row.querySelector('.row-body').innerHTML = buildEditForm(it);
  row.classList.add('open');
  expandedId = id;
  setTimeout(function(){ row.scrollIntoView({behavior:'smooth',block:'nearest'}); }, 50);
}

function collapseRow(id) {
  var row = document.getElementById('row-'+id);
  if (row) { row.classList.remove('open'); row.querySelector('.row-body').innerHTML = ''; }
  if (expandedId === id) expandedId = null;
}

// ── Edit form ────────────────────────────────────────────────
function buildEditForm(it) {
  var id = it.id;
  var variants = [];
  var modifiers = [];
  var tags = [];
  try { variants  = it.variants  ? JSON.parse(it.variants)  : []; } catch(e){}
  try { modifiers = it.modifiers ? JSON.parse(it.modifiers) : []; } catch(e){}
  try { tags      = it.tags      ? JSON.parse(it.tags)      : []; } catch(e){}

  var imgSrc = it.image_url ? (it.image_url.indexOf('http')===0 ? it.image_url : '../../'+it.image_url) : '';

  // Tab: Основное
  var tabBasic = '<div class="photo-row">'
    +'<img id="ef_img_'+id+'" class="photo-thumb-lg'+(imgSrc?'':' hidden')+'" src="'+esc(imgSrc)+'">'
    +'<div class="photo-actions">'
    +'<label class="btn btn-secondary btn-sm btn-upload">📷 Загрузить фото<input type="file" accept="image/*" onchange="uploadPhotoInline('+id+',this)"></label>'
    +'<button class="btn btn-secondary btn-sm" onclick="clearPhoto('+id+')">Удалить фото</button>'
    +'</div></div>'
    +'<input type="hidden" id="ef_imgurl_'+id+'" value="'+esc(it.image_url||'')+'">'
    +'<div class="form-row"><label>Название *</label><input class="form-input" id="ef_name_'+id+'" value="'+esc(it.name)+'"></div>'
    +'<div class="form-row"><label>Категория</label><select class="form-input" id="ef_cat_'+id+'">'
    +cats.map(function(c){return '<option value="'+c.id+'"'+(it.category_id==c.id?' selected':'')+'>'+esc(c.name)+'</option>';}).join('')
    +'</select></div>'
    +'<div class="form-row"><label>Описание</label><textarea class="form-input" id="ef_desc_'+id+'" rows="2">'+esc(it.description||'')+'</textarea></div>'
    +'<div class="form-grid-3">'
    +'<div class="form-row" style="margin:0"><label>Цена (₽)</label><input class="form-input" id="ef_price_'+id+'" type="number" min="0" value="'+esc(it.price||0)+'"></div>'
    +'<div class="form-row" style="margin:0"><label>Вес (г)</label><input class="form-input" id="ef_wt_'+id+'" type="number" min="0" value="'+esc(it.weight_grams||'')+'"></div>'
    +'<div class="form-row" style="margin:0"><label>Кол-во шт</label><input class="form-input" id="ef_pc_'+id+'" type="number" min="0" value="'+esc(it.pieces||'')+'"></div>'
    +'</div>'
    +'<div class="form-grid-3" style="margin-top:8px">'
    +'<div class="form-row" style="margin:0"><label>Объём (мл)</label><input class="form-input" id="ef_vol_'+id+'" type="number" min="0" value="'+esc(it.volume_ml||'')+'"></div>'
    +'<div class="form-row" style="margin:0"><label>Эмодзи</label><input class="form-input" id="ef_emoji_'+id+'" maxlength="4" value="'+esc(it.emoji||'')+'"></div>'
    +'<div class="form-row" style="margin:0"><label>Сортировка</label><input class="form-input" id="ef_sort_'+id+'" type="number" value="'+esc(it.sort_order||0)+'"></div>'
    +'</div>'
    +'<div style="display:flex;gap:20px;margin-top:12px">'
    +'<label class="toggle-wrap"><input type="checkbox" id="ef_active_'+id+'"'+(it.is_active?' checked':'')+'><span class="toggle-track"></span> Активна</label>'
    +'<label class="toggle-wrap"><input type="checkbox" id="ef_stop_'+id+'"'+(it.is_stop?' checked':'')+'><span class="toggle-track"></span> Стоп-лист</label>'
    +'</div>';

  // Tab: Варианты
  var tabVars = '<p style="font-size:12px;color:#6b7280;margin-bottom:10px">Заполни варианты, если у позиции несколько размеров/вкусов/объёмов. Поле «Цена» в основном используется как запасное.</p>'
    +'<table class="var-table"><thead><tr>'
    +'<th>Вариант (25см / 0.5л / вкус)</th><th style="width:80px">Цена ₽</th><th style="width:70px">Вес г</th><th style="width:65px">Шт</th><th style="width:65px">Мл</th><th style="width:30px"></th>'
    +'</tr></thead><tbody id="vars_'+id+'">'
    +variants.map(function(v,i){ return varRow(id,i,v); }).join('')
    +'</tbody></table>'
    +'<button class="btn-add-row" onclick="addVariant('+id+')">+ Добавить вариант</button>';

  // Tab: Модификаторы
  var tabMods = '<p style="font-size:12px;color:#6b7280;margin-bottom:10px">Добавки и убирания к позиции. Тип «Добавить» — гость может добавить ингредиент за доп. цену. «Убрать» — может исключить.</p>'
    +'<div id="mods_'+id+'">'
    +modifiers.map(function(m,i){ return modRow(id,i,m); }).join('')
    +'</div>'
    +'<button class="btn-add-row" onclick="addModifier('+id+')">+ Добавить модификатор</button>';

  // Tab: Теги
  var tabTags = '<p style="font-size:12px;color:#6b7280;margin-bottom:10px">Метки отображаются в фильтрах на сайте.</p>'
    +'<div class="tags-grid">'
    +TAGS.map(function(t){
      var tid = 'tag_'+id+'_'+t.replace(/\s+/g,'_');
      var checked = tags.indexOf(t) >= 0 ? ' checked' : '';
      return '<div class="tag-pill"><input type="checkbox" id="'+tid+'" value="'+esc(t)+'"'+checked+'><label for="'+tid+'">'+esc(t)+'</label></div>';
    }).join('')
    +'</div>';

  // Assemble
  return '<div>'
    +'<div class="tabs">'
    +'<button class="tab-btn active" onclick="switchTab(event,\''+id+'\',\'basic\')">Основное</button>'
    +'<button class="tab-btn" onclick="switchTab(event,\''+id+'\',\'variants\')">Варианты'+(variants.length?' ('+variants.length+')':'')+'</button>'
    +'<button class="tab-btn" onclick="switchTab(event,\''+id+'\',\'modifiers\')">Модификаторы'+(modifiers.length?' ('+modifiers.length+')':'')+'</button>'
    +'<button class="tab-btn" onclick="switchTab(event,\''+id+'\',\'tags\')">Метки'+(tags.length?' ('+tags.length+')':'')+'</button>'
    +'</div>'
    +'<div id="tab_basic_'+id+'" class="tab-pane active">'+tabBasic+'</div>'
    +'<div id="tab_variants_'+id+'" class="tab-pane">'+tabVars+'</div>'
    +'<div id="tab_modifiers_'+id+'" class="tab-pane">'+tabMods+'</div>'
    +'<div id="tab_tags_'+id+'" class="tab-pane">'+tabTags+'</div>'
    +'<div class="row-actions">'
    +'<button class="btn btn-primary" onclick="saveItemInline('+id+')">💾 Сохранить</button>'
    +'<button class="btn btn-secondary" onclick="collapseRow('+id+')">Закрыть</button>'
    +'<button class="btn btn-danger btn-sm" style="margin-left:auto" onclick="deleteItemConfirm('+id+')">Удалить</button>'
    +'</div></div>';
}

function varRow(itemId, idx, v) {
  v = v || {};
  return '<tr id="varrow_'+itemId+'_'+idx+'">'
    +'<td><input placeholder="25 см / яблоко / large" value="'+esc(v.label||'')+'"></td>'
    +'<td><input type="number" min="0" placeholder="490" value="'+esc(v.price||'')+'"></td>'
    +'<td><input type="number" min="0" value="'+esc(v.weight||'')+'"></td>'
    +'<td><input type="number" min="0" value="'+esc(v.pieces||'')+'"></td>'
    +'<td><input type="number" min="0" value="'+esc(v.volume||'')+'"></td>'
    +'<td><button class="btn-del-row" onclick="removeVariant('+itemId+','+idx+')">×</button></td>'
    +'</tr>';
}

function modRow(itemId, idx, m) {
  m = m || {};
  return '<div class="mod-row" id="modrow_'+itemId+'_'+idx+'">'
    +'<input placeholder="Острый соус / Лосось / Огурец" value="'+esc(m.name||'')+'">'
    +'<select><option value="add"'+(m.type==='add'?' selected':'')+'>Добавить</option><option value="remove"'+(m.type==='remove'?' selected':'')+'>Убрать</option><option value="required"'+(m.type==='required'?' selected':'')+'>Обязательно</option></select>'
    +'<input class="price-in" type="number" min="0" placeholder="₽" value="'+esc(m.price||'')+'">'
    +'<button class="btn-del-row" onclick="removeModifier('+itemId+','+idx+')">×</button>'
    +'</div>';
}

function switchTab(e, itemId, tabName) {
  var body = document.getElementById('row-'+itemId).querySelector('.row-body');
  body.querySelectorAll('.tab-btn').forEach(function(b){ b.classList.remove('active'); });
  body.querySelectorAll('.tab-pane').forEach(function(p){ p.classList.remove('active'); });
  e.currentTarget.classList.add('active');
  document.getElementById('tab_'+tabName+'_'+itemId).classList.add('active');
}

// ── Variants CRUD ────────────────────────────────────────────
function addVariant(itemId) {
  var tbody = document.getElementById('vars_'+itemId);
  var idx = tbody.querySelectorAll('tr').length;
  tbody.insertAdjacentHTML('beforeend', varRow(itemId, idx, {}));
}

function removeVariant(itemId, idx) {
  var row = document.getElementById('varrow_'+itemId+'_'+idx);
  if (row) row.remove();
}

function collectVariants(itemId) {
  var tbody = document.getElementById('vars_'+itemId);
  if (!tbody) return [];
  var rows = tbody.querySelectorAll('tr');
  var result = [];
  rows.forEach(function(tr) {
    var ins = tr.querySelectorAll('input');
    var label = ins[0].value.trim();
    if (!label) return;
    result.push({label:label, price:+ins[1].value||0, weight:+ins[2].value||0, pieces:+ins[3].value||0, volume:+ins[4].value||0});
  });
  return result;
}

// ── Modifiers CRUD ───────────────────────────────────────────
function addModifier(itemId) {
  var container = document.getElementById('mods_'+itemId);
  var idx = container.querySelectorAll('.mod-row').length;
  container.insertAdjacentHTML('beforeend', modRow(itemId, idx, {}));
}

function removeModifier(itemId, idx) {
  var row = document.getElementById('modrow_'+itemId+'_'+idx);
  if (row) row.remove();
}

function collectModifiers(itemId) {
  var container = document.getElementById('mods_'+itemId);
  if (!container) return [];
  var rows = container.querySelectorAll('.mod-row');
  var result = [];
  rows.forEach(function(row) {
    var name = row.querySelector('input:first-child').value.trim();
    if (!name) return;
    var type = row.querySelector('select').value;
    var price = +row.querySelector('.price-in').value || 0;
    result.push({name:name, type:type, price:price});
  });
  return result;
}

// ── Tags ─────────────────────────────────────────────────────
function collectTags(itemId) {
  var pane = document.getElementById('tab_tags_'+itemId);
  if (!pane) return [];
  var checked = pane.querySelectorAll('input[type=checkbox]:checked');
  var result = [];
  checked.forEach(function(cb){ result.push(cb.value); });
  return result;
}

// ── Photo upload inline ──────────────────────────────────────
async function uploadPhotoInline(itemId, input) {
  var file = input.files[0];
  if (!file) return;
  var fd = new FormData(); fd.append('photo', file);
  var r = await fetch('menu.php?action=upload_photo', {method:'POST', body:fd});
  var res = await r.json();
  if (res.ok) {
    document.getElementById('ef_imgurl_'+itemId).value = res.url;
    var img = document.getElementById('ef_img_'+itemId);
    img.src = '../../' + res.url; img.classList.remove('hidden');
    toast('Фото загружено');
  } else toast('Ошибка: '+(res.error||'?'), true);
}

function clearPhoto(itemId) {
  document.getElementById('ef_imgurl_'+itemId).value = '';
  var img = document.getElementById('ef_img_'+itemId);
  img.src = ''; img.classList.add('hidden');
}

// ── Save item inline ─────────────────────────────────────────
async function saveItemInline(id) {
  var data = {
    id:           id,
    category_id:  +document.getElementById('ef_cat_'+id).value,
    name:         document.getElementById('ef_name_'+id).value,
    description:  document.getElementById('ef_desc_'+id).value,
    price:        +document.getElementById('ef_price_'+id).value,
    weight_grams: document.getElementById('ef_wt_'+id).value,
    pieces:       document.getElementById('ef_pc_'+id).value,
    volume_ml:    document.getElementById('ef_vol_'+id).value,
    emoji:        document.getElementById('ef_emoji_'+id).value,
    image_url:    document.getElementById('ef_imgurl_'+id).value,
    is_active:    document.getElementById('ef_active_'+id).checked ? 1 : 0,
    is_stop:      document.getElementById('ef_stop_'+id).checked ? 1 : 0,
    sort_order:   +document.getElementById('ef_sort_'+id).value,
    variants:     collectVariants(id),
    modifiers:    collectModifiers(id),
    tags:         collectTags(id),
  };
  var res = await api('save_item','POST',data);
  if (res.ok) {
    toast('Сохранено ✓');
    await loadItems(currentCatId);
    renderCats();
  } else toast('Ошибка: '+(res.error||'?'), true);
}

async function deleteItemConfirm(id) {
  var it = items.find(function(i){return i.id==id;});
  if (!confirm('Удалить «'+(it?it.name:'позицию')+'»?')) return;
  await api('delete_item','POST',{id:id});
  toast('Удалено');
  await loadItems(currentCatId);
  renderCats();
}

async function toggleField(id, field, val) {
  await api('toggle_item','POST',{id:id,field:field,value:val});
  await loadItems(currentCatId);
  renderCats();
}

// ── New item modal ───────────────────────────────────────────
function openNewItemModal() {
  var sel = document.getElementById('ni_cat');
  sel.innerHTML = cats.map(function(c){return '<option value="'+c.id+'">'+esc(c.name)+'</option>';}).join('');
  if (currentCatId) sel.value = currentCatId;
  document.getElementById('ni_name').value = '';
  document.getElementById('ni_price').value = '';
  document.getElementById('ni_weight').value = '';
  document.getElementById('newItemModal').classList.add('open');
  setTimeout(function(){ document.getElementById('ni_name').focus(); }, 100);
}
function closeNewItemModal(){ document.getElementById('newItemModal').classList.remove('open'); }

async function saveNewItem() {
  var name = document.getElementById('ni_name').value.trim();
  var cat  = +document.getElementById('ni_cat').value;
  if (!name || !cat) { toast('Заполни название и категорию', true); return; }
  var res = await api('save_item','POST',{
    id:0, category_id:cat, name:name,
    price: +document.getElementById('ni_price').value,
    weight_grams: document.getElementById('ni_weight').value,
    is_active:1
  });
  if (res.ok) {
    toast('Позиция создана');
    closeNewItemModal();
    if (currentCatId !== cat) { currentCatId = cat; document.getElementById('catTitle').textContent = (cats.find(function(c){return c.id==cat;})||{name:'?'}).name; }
    await loadItems(currentCatId);
    renderCats();
    // Auto-expand new item
    setTimeout(function(){ toggleRow(res.id); }, 100);
  } else toast('Ошибка: '+(res.error||'?'), true);
}

// ── Category modal ───────────────────────────────────────────
function openCatModal(id) {
  editCatId = id;
  if (id) {
    var c = cats.find(function(c){return c.id==id;})||{};
    document.getElementById('catModalTitle').textContent = 'Редактировать категорию';
    document.getElementById('cm_name').value = c.name||'';
    document.getElementById('cm_slug').value = c.slug||'';
    document.getElementById('cm_sort').value = c.sort_order||0;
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
function closeCatModal(){ document.getElementById('catModal').classList.remove('open'); }

async function saveCat() {
  var res = await api('save_category','POST',{
    id: editCatId||0,
    name: document.getElementById('cm_name').value,
    slug: document.getElementById('cm_slug').value,
    sort_order: +document.getElementById('cm_sort').value,
    is_active: document.getElementById('cm_active').checked ? 1 : 0,
  });
  if (res.ok) { toast('Сохранено'); closeCatModal(); await loadCats(); await loadItems(currentCatId); }
  else toast('Ошибка: '+(res.error||'?'), true);
}

// ── Utils ────────────────────────────────────────────────────
function esc(s) {
  return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function toast(msg, err) {
  var el = document.getElementById('toast');
  el.textContent = msg; el.style.background = err ? '#dc2626' : '#16a34a';
  el.classList.add('show');
  setTimeout(function(){ el.classList.remove('show'); }, 2500);
}

// Close modals on overlay click
document.getElementById('newItemModal').addEventListener('click', function(e){ if(e.target===this) closeNewItemModal(); });
document.getElementById('catModal').addEventListener('click', function(e){ if(e.target===this) closeCatModal(); });

// Slug autofill
document.getElementById('cm_name').addEventListener('input', function(){
  document.getElementById('cm_slug').value = this.value.toLowerCase().replace(/\s+/g,'_').replace(/[^a-zA-Zа-яё0-9_]/gi,'').slice(0,50);
});

// Keyboard shortcut: Escape closes expanded row
document.addEventListener('keydown', function(e){
  if (e.key === 'Escape' && expandedId !== null) collapseRow(expandedId);
});

// ── Init ─────────────────────────────────────────────────────
(async function(){
  await loadCats();
  await loadItems(null);
  renderCats();
})();
</script>
</body>
</html>
