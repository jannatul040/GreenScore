<?php
require_once __DIR__ . '/../../includes/init.php';
require_once ROOT_PATH . '/includes/connect_db.php';
if (empty($_SESSION['user_id'])) { header('Location: ' . BASE_URL . '/pages/auth/login.php'); exit; }
$userId = (int)$_SESSION['user_id'];
$notice = ''; $error = '';
$categories = mysqli_query($link, "SELECT category_key, category_name FROM assessment_category_config WHERE is_active=1 ORDER BY id");
$latestStmt = mysqli_prepare($link, 'SELECT id, submitted_at FROM green_calculator_results WHERE user_id=? ORDER BY submitted_at DESC, id DESC LIMIT 1');
mysqli_stmt_bind_param($latestStmt, 'i', $userId); mysqli_stmt_execute($latestStmt);
$latest = mysqli_fetch_assoc(mysqli_stmt_get_result($latestStmt)); mysqli_stmt_close($latestStmt);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) { $error='Invalid request token. Refresh and try again.'; }
  elseif (!$latest || (int)($_POST['result_id'] ?? 0) !== (int)$latest['id']) { $error='Please select your latest assessment.'; }
  elseif (!isset($_FILES['evidence']) || $_FILES['evidence']['error'] !== UPLOAD_ERR_OK) { $error='Choose a file to upload (maximum 5 MB).'; }
  else {
    $file=$_FILES['evidence']; $max=5*1024*1024;
    $allowed=['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','csv'=>'text/plain'];
    $ext=strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $finfo=new finfo(FILEINFO_MIME_TYPE); $mime=$finfo->file($file['tmp_name']);
    $key=(string)($_POST['category_key'] ?? '');
    $check=mysqli_prepare($link,'SELECT category_key FROM assessment_category_config WHERE category_key=? AND is_active=1');
    mysqli_stmt_bind_param($check,'s',$key); mysqli_stmt_execute($check); $validCat=mysqli_fetch_assoc(mysqli_stmt_get_result($check)); mysqli_stmt_close($check);
    $mimeOk=isset($allowed[$ext]) && ($mime===$allowed[$ext] || ($ext==='csv' && in_array($mime,['text/plain','text/csv','application/vnd.ms-excel'],true)));
    if (!$validCat) $error='Choose a valid assessment category.';
    elseif ($file['size']>$max || $file['size']<1) $error='File must be smaller than 5 MB.';
    elseif (!$mimeOk) $error='Only PDF, JPG, PNG, and CSV files are accepted.';
    else {
      $storage=dirname(dirname(ROOT_PATH)).DIRECTORY_SEPARATOR.'GreenScore_private_uploads';
      if (!is_dir($storage) && !mkdir($storage,0700,true)) $error='Could not create private upload storage.';
      elseif (!is_writable($storage) && !is_writable(dirname($storage))) $error='Private upload folder is not writable.';
      else {
        $stored=bin2hex(random_bytes(24)).'.'.$ext; $target=$storage.DIRECTORY_SEPARATOR.$stored;
        if (!move_uploaded_file($file['tmp_name'],$target)) $error='Upload could not be saved.';
        else {
          $original=substr(basename($file['name']),0,255); $size=(int)$file['size']; $resultId=(int)$latest['id'];
          $stmt=mysqli_prepare($link,"INSERT INTO assessment_evidence (result_id,user_id,category_key,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?,?)");
          mysqli_stmt_bind_param($stmt,'iissssi',$resultId,$userId,$key,$original,$stored,$mime,$size);
          try { mysqli_stmt_execute($stmt); $notice='Evidence uploaded. Its status is Pending until an administrator reviews it.'; }
          catch(Throwable $e) { @unlink($target); $error='Could not save evidence information.'; error_log($e->getMessage()); }
          mysqli_stmt_close($stmt);
        }
      }
    }
  }
}
$list=mysqli_prepare($link,"SELECT e.id,e.original_name,e.status,e.admin_note,e.uploaded_at,c.category_name FROM assessment_evidence e JOIN assessment_category_config c ON c.category_key=e.category_key WHERE e.user_id=? ORDER BY e.uploaded_at DESC");
mysqli_stmt_bind_param($list,'i',$userId); mysqli_stmt_execute($list); $rows=mysqli_stmt_get_result($list);

?>
<!doctype html><html lang="en"><head><?php include ROOT_PATH.'/includes/head.php'; ?><title>Evidence Upload | GreenScore</title></head><body class="bg-page"><?php include ROOT_PATH.'/includes/nav.php'; ?>
<div class="container content-wrapper"><div class="auth-card mx-auto" style="max-width:900px"><h2 class="text-success mb-3">📎 Sustainability Evidence</h2>
<p class="text-muted">Upload a document that supports one category in your latest assessment. Accepted formats: PDF, JPG, PNG, CSV (maximum 5 MB).</p>
<?php if($notice): ?><div class="alert alert-success"><?=htmlspecialchars($notice)?></div><?php endif; ?><?php if($error): ?><div class="alert alert-danger"><?=htmlspecialchars($error)?></div><?php endif; ?>
<?php if(!$latest): ?><div class="alert alert-warning">Complete a GreenScore assessment before uploading evidence.</div><?php else: ?>
<form method="post" enctype="multipart/form-data" class="mb-4"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><input type="hidden" name="result_id" value="<?=(int)$latest['id']?>">
<div class="mb-3"><label class="form-label">Assessment category</label><select class="form-select" name="category_key" required><option value="">Select category</option><?php while($c=mysqli_fetch_assoc($categories)): ?><option value="<?=htmlspecialchars($c['category_key'])?>"><?=htmlspecialchars($c['category_name'])?></option><?php endwhile; ?></select></div>
<div class="mb-3"><label class="form-label">Evidence file</label><input class="form-control" type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png,.csv" required></div><button class="btn btn-success">Upload Evidence</button></form><?php endif; ?>
<h4 class="mt-4">My uploaded evidence</h4><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Category</th><th>File</th><th>Status</th><th>Admin note</th><th>Uploaded</th></tr></thead><tbody><?php if(mysqli_num_rows($rows)===0): ?><tr><td colspan="5">No evidence uploaded yet.</td></tr><?php else: while($r=mysqli_fetch_assoc($rows)): ?><tr><td><?=htmlspecialchars($r['category_name'])?></td><td><a href="<?=BASE_URL?>/pages/user/evidence_download.php?id=<?=(int)$r['id']?>"><?=htmlspecialchars($r['original_name'])?></a></td><td><span class="badge bg-<?= $r['status']==='approved'?'success':($r['status']==='rejected'?'danger':'warning text-dark')?>"><?=ucfirst($r['status'])?></span></td><td><?=htmlspecialchars($r['admin_note']??'—')?></td><td><?=htmlspecialchars($r['uploaded_at'])?></td></tr><?php endwhile; endif; ?></tbody></table></div>
</div></div><?php include ROOT_PATH.'/includes/footer.php'; ?></body></html>
