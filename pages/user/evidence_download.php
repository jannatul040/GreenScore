<?php
require_once __DIR__.'/../../includes/init.php'; require_once ROOT_PATH.'/includes/connect_db.php';
if(empty($_SESSION['user_id'])) { http_response_code(403); exit('Login required.'); }
$id=(int)($_GET['id']??0); $uid=(int)$_SESSION['user_id']; $isAdmin=($_SESSION['role']??'')==='admin';
$sql='SELECT user_id,original_name,stored_name,mime_type FROM assessment_evidence WHERE id=?'.($isAdmin?'':' AND user_id=?');
$stmt=mysqli_prepare($link,$sql); if($isAdmin) mysqli_stmt_bind_param($stmt,'i',$id); else mysqli_stmt_bind_param($stmt,'ii',$id,$uid); mysqli_stmt_execute($stmt); $row=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)); mysqli_stmt_close($stmt);
if(!$row){http_response_code(404);exit('Evidence not found.');}
$path=dirname(dirname(ROOT_PATH)).DIRECTORY_SEPARATOR.'GreenScore_private_uploads'.DIRECTORY_SEPARATOR.$row['stored_name'];
if(!is_file($path)){http_response_code(404);exit('Stored file not found.');}
header('X-Content-Type-Options: nosniff'); header('Content-Type: '.$row['mime_type']); header('Content-Length: '.filesize($path)); header('Content-Disposition: attachment; filename="'.str_replace(['"',"\r","\n"],'_',basename($row['original_name'])).'"'); readfile($path); exit;
