<?php
declare(strict_types=1);
session_start();
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'UTC');
$storage = getenv('APP_STORAGE') ?: dirname(__DIR__) . '/storage';
@mkdir($storage, 0770, true);
$db = new PDO('sqlite:' . $storage . '/dashboard.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
$db->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS bookmarks (id INTEGER PRIMARY KEY, title TEXT NOT NULL, url TEXT NOT NULL, category TEXT DEFAULT 'Общее', icon TEXT DEFAULT '🔗', sort_order INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS samples (id INTEGER PRIMARY KEY, sampled_at INTEGER NOT NULL, cpu REAL, ram REAL, disk REAL, temp REAL, rx REAL, tx REAL);
CREATE TABLE IF NOT EXISTS stacks (id INTEGER PRIMARY KEY, name TEXT UNIQUE NOT NULL, compose_yaml TEXT NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
");
$count = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count === 0) {
  $user = getenv('ADMIN_USER') ?: 'admin';
  $pass = getenv('ADMIN_PASSWORD') ?: 'ChangeMe-Now-123!';
  $stmt = $db->prepare('INSERT INTO users(username,password_hash) VALUES(?,?)');
  $stmt->execute([$user, password_hash($pass, PASSWORD_DEFAULT)]);
}
function json_out($data, int $status=200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function require_auth(): void { if (empty($_SESSION['uid'])) json_out(['error'=>'Требуется авторизация'], 401); }
function csrf_check(): void { $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ''); if (!$token || !hash_equals($_SESSION['csrf'] ?? '', $token)) json_out(['error'=>'Неверный CSRF-токен'], 403); }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function shell_run(array $args, int $timeout=20): array {
  $cmd = implode(' ', array_map('escapeshellarg', $args));
  $spec = [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
  $p = proc_open($cmd, $spec, $pipes);
  if (!is_resource($p)) return ['code'=>1,'out'=>'','err'=>'Не удалось запустить процесс'];
  fclose($pipes[0]); stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
  $out=''; $err=''; $start=time();
  do { $out .= stream_get_contents($pipes[1]); $err .= stream_get_contents($pipes[2]); $status=proc_get_status($p); if (!$status['running']) break; usleep(100000); } while (time()-$start < $timeout);
  if ($status['running']) { proc_terminate($p, 9); $err .= "\nПревышено время выполнения"; }
  $out .= stream_get_contents($pipes[1]); $err .= stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
  $code=($status && !$status['running'] && isset($status['exitcode']) && $status['exitcode']>=0)?$status['exitcode']:proc_close($p); if (is_resource($p)) { $closed=proc_close($p); if ($code<0 && $closed>=0) $code=$closed; } return ['code'=>$code,'out'=>$out,'err'=>$err];
}
