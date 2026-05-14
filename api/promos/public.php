<?php
// Публичное API для акций — возвращает активные акции
// GET /api/promos/public.php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

try {
    $pdo  = db();
    $rows = $pdo->query('SELECT id,title,tag,description,promo_code,full_text,image_url,emoji,bg_class FROM promos WHERE is_active=1 ORDER BY sort_order,id')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['ok'=>true,'data'=>$rows], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(['ok'=>false,'error'=>'DB error']);
}
