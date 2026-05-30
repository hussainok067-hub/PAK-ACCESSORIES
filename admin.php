<?php
session_start();
require_once 'db.php';

// ── Auth ──────────────────────────────────────────────────────
function isAdmin(){ return isset($_SESSION['admin_id']); }
function redirect($u){ header("Location: $u"); exit; }

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Login
if($action === 'admin_login'){
    $user = trim($_POST['username']);
    $pass = $_POST['password'];
    $stmt = $pdo->prepare("SELECT * FROM admin WHERE username=?");
    $stmt->execute([$user]);
    $admin = $stmt->fetch();
    if($admin && password_verify($pass, $admin['password'])){
        $_SESSION['admin_id']   = $admin['id'];
        $_SESSION['admin_name'] = $admin['username'];
        redirect('admin.php');
    } else { $_SESSION['admin_error'] = 'Invalid credentials.'; redirect('admin.php?page=login'); }
}

// Logout
if($action === 'admin_logout'){ session_destroy(); redirect('admin.php?page=login'); }

// Protect all pages
$page = $_GET['page'] ?? 'dashboard';
if(!isAdmin() && $page !== 'login'){ redirect('admin.php?page=login'); }

// ── CRUD Actions ──────────────────────────────────────────────

// Add Category
if($action === 'add_category' && isAdmin()){
    $name = trim($_POST['name']);
    $slug = strtolower(preg_replace('/[^a-z0-9]+/','-',$name));
    $pdo->prepare("INSERT INTO categories(name,slug) VALUES(?,?)")->execute([$name,$slug]);
    redirect('admin.php?page=categories&success=1');
}

// Delete Category
if($action === 'delete_category' && isAdmin()){
    $pdo->prepare("DELETE FROM categories WHERE id=?")->execute([(int)$_GET['id']]);
    redirect('admin.php?page=categories');
}

// Add Product
if($action === 'add_product' && isAdmin()){
    $name     = trim($_POST['name']);
    $desc     = trim($_POST['description']);
    $price    = (float)$_POST['price'];
    $cat_id   = (int)$_POST['category_id'];
    $link     = trim($_POST['product_link']);
    $image    = trim($_POST['image']);
    $status   = $_POST['status'] ?? 'active';
    $pdo->prepare("INSERT INTO products(name,description,price,category_id,product_link,image,status) VALUES(?,?,?,?,?,?,?)")
        ->execute([$name,$desc,$price,$cat_id,$link,$image,$status]);
    redirect('admin.php?page=products&success=1');
}

// Edit Product
if($action === 'edit_product' && isAdmin()){
    $id     = (int)$_POST['id'];
    $name   = trim($_POST['name']);
    $desc   = trim($_POST['description']);
    $price  = (float)$_POST['price'];
    $cat_id = (int)$_POST['category_id'];
    $link   = trim($_POST['product_link']);
    $image  = trim($_POST['image']);
    $status = $_POST['status'] ?? 'active';
    $pdo->prepare("UPDATE products SET name=?,description=?,price=?,category_id=?,product_link=?,image=?,status=? WHERE id=?")
        ->execute([$name,$desc,$price,$cat_id,$link,$image,$status,$id]);
    redirect('admin.php?page=products&success=1');
}

// Delete Product
if($action === 'delete_product' && isAdmin()){
    $pdo->prepare("UPDATE products SET status='inactive' WHERE id=?")->execute([(int)$_GET['id']]);
    redirect('admin.php?page=products');
}

// Approve Payment
if($action === 'approve_payment' && isAdmin()){
    $order_id = (int)$_GET['id'];
    $pdo->prepare("UPDATE orders SET payment_status='paid', status='confirmed' WHERE id=?")->execute([$order_id]);
    redirect('admin.php?page=orders');
}

// Reject Payment
if($action === 'reject_payment' && isAdmin()){
    $order_id = (int)$_GET['id'];
    $pdo->prepare("UPDATE orders SET payment_status='rejected', status='cancelled' WHERE id=?")->execute([$order_id]);
    redirect('admin.php?page=orders');
}

// Update Order Status
if($action === 'update_order' && isAdmin()){
    $id      = (int)$_POST['id'];
    $status  = $_POST['status'];
    $tracking= trim($_POST['tracking_number'] ?? '');
    $pdo->prepare("UPDATE orders SET status=?, tracking_number=? WHERE id=?")->execute([$status,$tracking,$id]);
    redirect('admin.php?page=orders');
}

// Save Settings
if($action === 'save_settings' && isAdmin()){
    $fields = ['site_name','easypaisa_num','announcement'];
    foreach($fields as $f){
        $val = trim($_POST[$f] ?? '');
        $pdo->prepare("INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=?")->execute([$f,$val,$val]);
    }
    redirect('admin.php?page=settings&success=1');
}

// ── Data Fetching ──────────────────────────────────────────────
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$settings   = [];
$rows = $pdo->query("SELECT setting_key,setting_value FROM settings")->fetchAll();
foreach($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];
$site_name = $settings['site_name'] ?? 'ShopNest';

// Dashboard stats
$stats = [];
if($page === 'dashboard'){
    $stats['total_orders']    = $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $stats['pending_orders']  = $pdo->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();
    $stats['paid_orders']     = $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='paid'")->fetchColumn();
    $stats['total_products']  = $pdo->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn();
    $stats['total_users']     = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['pending_payments']= $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='verifying'")->fetchColumn();
    $recent_orders = $pdo->query("SELECT o.*,u.name as user_name,p.name as product_name FROM orders o LEFT JOIN users u ON o.user_id=u.id LEFT JOIN products p ON o.product_id=p.id ORDER BY o.created_at DESC LIMIT 8")->fetchAll();
}

// Products page
$products = [];
if($page === 'products'){
    $products = $pdo->query("SELECT p.*,c.name as cat_name FROM products p LEFT JOIN categories c ON p.category_id=c.id ORDER BY p.created_at DESC")->fetchAll();
}

// Orders page
$orders = [];
if($page === 'orders'){
    $filter = $_GET['filter'] ?? 'all';
    $where  = $filter !== 'all' ? "WHERE o.payment_status='$filter' OR o.status='$filter'" : '';
    $orders = $pdo->query("SELECT o.*,u.name as user_name,u.phone as user_phone,p.name as product_name,p.product_link FROM orders o LEFT JOIN users u ON o.user_id=u.id LEFT JOIN products p ON o.product_id=p.id $where ORDER BY o.created_at DESC")->fetchAll();
}

// Users page
$users = [];
if($page === 'users'){
    $users = $pdo->query("SELECT u.*, COUNT(o.id) as order_count FROM users u LEFT JOIN orders o ON u.id=o.user_id GROUP BY u.id ORDER BY u.created_at DESC")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Admin Panel — <?= htmlspecialchars($site_name) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ═══ ROOT ═══ */
:root{
  --dark:       #111111;
  --dark-2:     #1a1a1a;
  --dark-3:     #242424;
  --dark-4:     #2e2e2e;
  --sidebar-w:  260px;
  --white:      #ffffff;
  --off-white:  #f9f8f6;
  --border:     #e8e6e1;
  --text-dark:  #1a1a1a;
  --text-mid:   #555550;
  --text-light: #999990;
  --accent:     #c8a96e;
  --accent-light:#f5ead5;
  --success:    #2d7a4f;
  --danger:     #c0392b;
  --warning:    #e67e22;
  --info:       #2980b9;
  --shadow-sm:  0 1px 3px rgba(0,0,0,.06);
  --shadow-md:  0 4px 20px rgba(0,0,0,.08);
  --shadow-lg:  0 12px 40px rgba(0,0,0,.12);
  --radius:     10px;
  --radius-lg:  16px;
  --font-head:  'Playfair Display',serif;
  --font-body:  'DM Sans',sans-serif;
  --transition: all .25s cubic-bezier(.4,0,.2,1);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:var(--font-body);background:var(--off-white);color:var(--text-dark);line-height:1.6;-webkit-font-smoothing:antialiased}
a{text-decoration:none;color:inherit;transition:var(--transition)}
ul{list-style:none}
input,textarea,select,button{font-family:var(--font-body);outline:none;border:none}
::-webkit-scrollbar{width:5px}
::-webkit-scrollbar-track{background:var(--dark-3)}
::-webkit-scrollbar-thumb{background:var(--dark-4);border-radius:3px}

/* ═══ LOGIN PAGE ═══ */
.login-page{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--dark);position:relative;overflow:hidden}
.login-page::before{content:'';position:absolute;top:-200px;right:-200px;width:600px;height:600px;border-radius:50%;background:radial-gradient(circle,rgba(200,169,110,.08) 0%,transparent 70%)}
.login-page::after{content:'';position:absolute;bottom:-200px;left:-100px;width:500px;height:500px;border-radius:50%;background:radial-gradient(circle,rgba(200,169,110,.05) 0%,transparent 70%)}
.login-card{background:var(--dark-2);border:1px solid var(--dark-4);border-radius:var(--radius-lg);padding:48px;width:100%;max-width:400px;position:relative;z-index:1;animation:fadeUp .5s ease}
@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
.login-logo{text-align:center;margin-bottom:32px}
.login-logo h1{font-family:var(--font-head);font-size:30px;color:var(--white);margin-bottom:4px}
.login-logo h1 span{color:var(--accent)}
.login-logo p{color:rgba(255,255,255,.4);font-size:13px;letter-spacing:.5px;text-transform:uppercase}
.login-form .form-group{margin-bottom:18px}
.login-form label{display:block;font-size:12px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;color:rgba(255,255,255,.4);margin-bottom:8px}
.login-form input{width:100%;padding:13px 16px;background:var(--dark-3);border:1.5px solid var(--dark-4);border-radius:var(--radius);font-size:14px;color:var(--white);transition:var(--transition)}
.login-form input:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(200,169,110,.1)}
.login-btn{width:100%;padding:14px;background:var(--accent);color:var(--dark);border-radius:50px;font-size:15px;font-weight:700;cursor:pointer;transition:var(--transition);border:none;margin-top:4px}
.login-btn:hover{background:var(--white);transform:translateY(-1px)}
.login-error{background:rgba(192,57,43,.15);border:1px solid rgba(192,57,43,.3);color:#ff8a80;border-radius:var(--radius);padding:12px 16px;font-size:13px;margin-bottom:18px;display:flex;align-items:center;gap:8px}

/* ═══ LAYOUT ═══ */
.admin-layout{display:flex;min-height:100vh}

/* ═══ SIDEBAR ═══ */
.sidebar{
  width:var(--sidebar-w);background:var(--dark);
  display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;
  z-index:100;overflow-y:auto;scrollbar-width:none;
}
.sidebar::-webkit-scrollbar{display:none}
.sidebar-logo{padding:28px 24px 20px;border-bottom:1px solid rgba(255,255,255,.06)}
.sidebar-logo h2{font-family:var(--font-head);font-size:22px;color:var(--white);letter-spacing:-.3px}
.sidebar-logo h2 span{color:var(--accent)}
.sidebar-logo p{color:rgba(255,255,255,.3);font-size:11px;margin-top:2px;letter-spacing:.5px;text-transform:uppercase}
.sidebar-nav{padding:16px 12px;flex:1}
.nav-section{margin-bottom:24px}
.nav-section-title{font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:rgba(255,255,255,.25);padding:0 12px;margin-bottom:6px}
.nav-item{
  display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:var(--radius);
  font-size:14px;font-weight:500;color:rgba(255,255,255,.55);cursor:pointer;
  transition:var(--transition);margin-bottom:2px;position:relative;
}
.nav-item:hover{background:rgba(255,255,255,.06);color:rgba(255,255,255,.9)}
.nav-item.active{background:rgba(200,169,110,.12);color:var(--accent)}
.nav-item.active::before{content:'';position:absolute;left:0;top:50%;transform:translateY(-50%);width:3px;height:60%;background:var(--accent);border-radius:0 3px 3px 0}
.nav-item i{font-size:15px;width:18px;text-align:center}
.nav-badge{margin-left:auto;background:var(--danger);color:var(--white);font-size:10px;font-weight:700;padding:2px 7px;border-radius:50px;min-width:20px;text-align:center}
.sidebar-footer{padding:20px 24px;border-top:1px solid rgba(255,255,255,.06)}
.sidebar-user{display:flex;align-items:center;gap:12px}
.user-avatar{width:36px;height:36px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;color:var(--dark);flex-shrink:0}
.user-info .name{font-size:13px;font-weight:600;color:var(--white)}
.user-info .role{font-size:11px;color:rgba(255,255,255,.3)}
.logout-btn{margin-left:auto;color:rgba(255,255,255,.3);cursor:pointer;transition:var(--transition);font-size:16px}
.logout-btn:hover{color:var(--danger)}

/* ═══ MAIN CONTENT ═══ */
.main-content{margin-left:var(--sidebar-w);flex:1;min-width:0}

/* ═══ TOPBAR ═══ */
.topbar{
  background:var(--white);border-bottom:1px solid var(--border);
  padding:0 32px;height:66px;display:flex;align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:50;box-shadow:var(--shadow-sm);
}
.topbar-title h1{font-family:var(--font-head);font-size:20px;font-weight:700}
.topbar-title p{font-size:12px;color:var(--text-light);margin-top:1px}
.topbar-actions{display:flex;align-items:center;gap:12px}
.topbar-btn{
  display:flex;align-items:center;gap:7px;padding:8px 16px;border-radius:50px;
  font-size:13px;font-weight:500;cursor:pointer;transition:var(--transition);border:none;
}
.topbar-btn.primary{background:var(--dark);color:var(--white)}
.topbar-btn.primary:hover{background:var(--accent)}
.topbar-btn.outline{border:1.5px solid var(--border);color:var(--text-mid);background:var(--white)}
.topbar-btn.outline:hover{border-color:var(--dark);color:var(--dark)}

/* ═══ PAGE CONTENT ═══ */
.page-content{padding:32px}

/* ═══ STATS GRID ═══ */
.stats-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:20px;margin-bottom:32px}
.stat-card{
  background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);
  padding:24px;transition:var(--transition);position:relative;overflow:hidden;
}
.stat-card:hover{box-shadow:var(--shadow-md);transform:translateY(-2px)}
.stat-card::after{content:'';position:absolute;top:0;right:0;width:80px;height:80px;border-radius:0 var(--radius-lg) 0 80px;opacity:.04}
.stat-card.dark::after{background:var(--dark)}
.stat-card.gold::after{background:var(--accent)}
.stat-card.green::after{background:var(--success)}
.stat-card.red::after{background:var(--danger)}
.stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:17px;margin-bottom:14px}
.stat-icon.dark{background:var(--dark);color:var(--white)}
.stat-icon.gold{background:linear-gradient(135deg,#c8a96e,#e8c97e);color:var(--white)}
.stat-icon.green{background:linear-gradient(135deg,#2d7a4f,#3da066);color:var(--white)}
.stat-icon.red{background:linear-gradient(135deg,#c0392b,#e74c3c);color:var(--white)}
.stat-icon.blue{background:linear-gradient(135deg,#1565c0,#1976d2);color:var(--white)}
.stat-num{font-family:var(--font-head);font-size:30px;font-weight:700;margin-bottom:2px;counter-reset:num var(--n)}
.stat-label{font-size:12px;color:var(--text-light);font-weight:500}

/* ═══ CARD ═══ */
.card{background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;margin-bottom:24px;box-shadow:var(--shadow-sm)}
.card-header{padding:20px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.card-header h2{font-family:var(--font-head);font-size:18px;font-weight:700}
.card-header p{font-size:13px;color:var(--text-light);margin-top:2px}
.card-body{padding:24px}

/* ═══ TABLE ═══ */
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead th{padding:12px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:var(--text-light);background:var(--off-white);border-bottom:1px solid var(--border);white-space:nowrap}
tbody tr{border-bottom:1px solid var(--border);transition:var(--transition)}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:var(--off-white)}
tbody td{padding:14px 16px;font-size:13.5px;color:var(--text-mid)}
tbody td strong{color:var(--text-dark);font-weight:600}
.td-actions{display:flex;gap:8px;align-items:center}

/* ═══ BADGE ═══ */
.badge{display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:50px;font-size:11.5px;font-weight:600;letter-spacing:.2px}
.badge.pending{background:#fff8e1;color:#f09000}
.badge.confirmed{background:#e8f5e9;color:#2d7a4f}
.badge.dispatched{background:#e3f2fd;color:#1565c0}
.badge.delivered{background:#e8f5e9;color:#1b5e20}
.badge.cancelled{background:#fce4ec;color:#c62828}
.badge.unpaid{background:#fff3e0;color:#e65100}
.badge.paid{background:#e8f5e9;color:#2d7a4f}
.badge.verifying{background:#e8eaf6;color:#3949ab;animation:pulse 1.5s infinite}
.badge.rejected{background:#fce4ec;color:#c62828}
.badge.active{background:#e8f5e9;color:#2d7a4f}
.badge.inactive{background:#f5f5f5;color:#999}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.7}}

/* ═══ ACTION BUTTONS ═══ */
.btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:50px;font-size:12px;font-weight:600;cursor:pointer;transition:var(--transition);border:none;white-space:nowrap}
.btn-approve{background:#e8f5e9;color:#2d7a4f}
.btn-approve:hover{background:#2d7a4f;color:var(--white)}
.btn-reject{background:#fce4ec;color:#c62828}
.btn-reject:hover{background:#c62828;color:var(--white)}
.btn-edit{background:#e3f2fd;color:#1565c0}
.btn-edit:hover{background:#1565c0;color:var(--white)}
.btn-delete{background:#fce4ec;color:#c62828}
.btn-delete:hover{background:#c62828;color:var(--white)}
.btn-view{background:var(--off-white);color:var(--text-mid);border:1px solid var(--border)}
.btn-view:hover{background:var(--dark);color:var(--white);border-color:var(--dark)}
.btn-daraz{background:#ff6900;color:var(--white)}
.btn-daraz:hover{background:#e55a00;transform:translateY(-1px)}
.btn-primary-sm{background:var(--dark);color:var(--white)}
.btn-primary-sm:hover{background:var(--accent)}

/* ═══ FORM ═══ */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.form-group{margin-bottom:18px}
.form-group.full{grid-column:1/-1}
.form-group label{display:block;font-size:12px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text-mid);margin-bottom:7px}
.form-group input,.form-group textarea,.form-group select{
  width:100%;padding:11px 14px;border:1.5px solid var(--border);border-radius:var(--radius);
  font-size:14px;color:var(--text-dark);background:var(--white);transition:var(--transition);
}
.form-group input:focus,.form-group textarea:focus,.form-group select:focus{border-color:var(--dark);box-shadow:0 0 0 3px rgba(26,26,26,.06)}
.form-group .hint{font-size:12px;color:var(--text-light);margin-top:5px;display:flex;align-items:center;gap:5px}
.btn-submit{padding:12px 28px;background:var(--dark);color:var(--white);border-radius:50px;font-size:14px;font-weight:600;cursor:pointer;transition:var(--transition);border:none;display:inline-flex;align-items:center;gap:8px}
.btn-submit:hover{background:var(--accent)}

/* ═══ ALERT ═══ */
.alert{padding:13px 18px;border-radius:var(--radius);margin-bottom:20px;display:flex;align-items:center;gap:10px;font-size:13.5px;font-weight:500}
.alert.success{background:#e8f5e9;color:#2d7a4f;border:1px solid #c8e6c9}
.alert.error{background:#fce4ec;color:#c62828;border:1px solid #ffcdd2}

/* ═══ MODAL ═══ */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px)}
.modal-overlay.active{display:flex}
.modal{background:var(--white);border-radius:var(--radius-lg);width:100%;max-width:560px;max-height:90vh;overflow-y:auto;animation:scaleIn .25s ease}
@keyframes scaleIn{from{transform:scale(.95);opacity:0}to{transform:scale(1);opacity:1}}
.modal-header{padding:20px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.modal-header h3{font-family:var(--font-head);font-size:18px;font-weight:700}
.modal-close{width:32px;height:32px;border-radius:50%;background:var(--off-white);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:14px;color:var(--text-light);transition:var(--transition)}
.modal-close:hover{background:var(--danger);color:var(--white)}
.modal-body{padding:24px}

/* ═══ EMPTY STATE ═══ */
.empty-state{text-align:center;padding:60px 20px}
.empty-state i{font-size:48px;color:var(--border);margin-bottom:16px;display:block}
.empty-state h3{font-family:var(--font-head);font-size:20px;margin-bottom:6px}
.empty-state p{color:var(--text-light);font-size:13.5px}

/* ═══ FILTER TABS ═══ */
.filter-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:20px}
.filter-tab{padding:7px 16px;border-radius:50px;font-size:13px;font-weight:500;border:1.5px solid var(--border);color:var(--text-mid);cursor:pointer;transition:var(--transition)}
.filter-tab:hover,.filter-tab.active{background:var(--dark);color:var(--white);border-color:var(--dark)}

/* ═══ ORDER DETAIL IN TABLE ═══ */
.order-address{font-size:12px;color:var(--text-light);margin-top:2px}
.product-thumb{width:42px;height:42px;border-radius:8px;object-fit:cover;background:var(--light)}

/* ═══ TOAST ═══ */
.toast-container{position:fixed;top:24px;right:24px;z-index:9999;display:flex;flex-direction:column;gap:8px}
.toast{background:var(--dark);color:var(--white);padding:13px 18px;border-radius:var(--radius);display:flex;align-items:center;gap:10px;box-shadow:var(--shadow-lg);font-size:13.5px;font-weight:500;animation:slideInRight .3s ease;min-width:260px}
@keyframes slideInRight{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
.toast.success{border-left:4px solid #2d7a4f}
.toast.error{border-left:4px solid #c62828}
.toast i{font-size:15px}
.toast.success i{color:#4caf50}
.toast.error i{color:#ef5350}

/* ═══ PROGRESS TRACKER ═══ */
.mini-tracker{display:flex;align-items:center;gap:4px}
.mt-dot{width:8px;height:8px;border-radius:50%;background:var(--border)}
.mt-dot.done{background:var(--success)}
.mt-dot.active{background:var(--accent)}

/* ═══ RESPONSIVE ═══ */
@media(max-width:1024px){
  .stats-row{grid-template-columns:repeat(3,1fr)}
  .form-grid{grid-template-columns:1fr}
}
@media(max-width:768px){
  .sidebar{transform:translateX(-100%)}
  .main-content{margin-left:0}
  .stats-row{grid-template-columns:1fr 1fr}
  .page-content{padding:20px}
}
</style>
</head>
<body>

<div class="toast-container" id="toastContainer"></div>

<?php if($page === 'login'): ?>
<!-- ═══════════ LOGIN PAGE ═══════════ -->
<div class="login-page">
  <div class="login-card">
    <div class="login-logo">
      <h1><?= htmlspecialchars($site_name) ?><span>.</span></h1>
      <p>Admin Control Panel</p>
    </div>
    <?php if(isset($_SESSION['admin_error'])): ?>
    <div class="login-error"><i class="fas fa-exclamation-circle"></i><?= htmlspecialchars($_SESSION['admin_error']) ?><?php unset($_SESSION['admin_error']); ?></div>
    <?php endif; ?>
    <form action="admin.php" method="POST" class="login-form">
      <input type="hidden" name="action" value="admin_login">
      <div class="form-group">
        <label>Username</label>
        <input type="text" name="username" placeholder="admin" required autofocus>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" name="password" placeholder="••••••••" required>
      </div>
      <button type="submit" class="login-btn">
        <i class="fas fa-sign-in-alt" style="margin-right:8px"></i>Sign In to Panel
      </button>
    </form>
  </div>
</div>

<?php else: ?>
<!-- ═══════════ ADMIN LAYOUT ═══════════ -->
<div class="admin-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-logo">
      <h2><?= htmlspecialchars($site_name) ?><span>.</span></h2>
      <p>Admin Panel</p>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section">
        <div class="nav-section-title">Overview</div>
        <a href="admin.php" class="nav-item <?= $page==='dashboard'?'active':'' ?>">
          <i class="fas fa-chart-pie"></i> Dashboard
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-section-title">Store</div>
        <a href="admin.php?page=products" class="nav-item <?= $page==='products'?'active':'' ?>">
          <i class="fas fa-box"></i> Products
        </a>
        <a href="admin.php?page=categories" class="nav-item <?= $page==='categories'?'active':'' ?>">
          <i class="fas fa-tags"></i> Categories
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-section-title">Management</div>
        <a href="admin.php?page=orders" class="nav-item <?= $page==='orders'?'active':'' ?>">
          <i class="fas fa-shopping-bag"></i> All Orders
          <?php
            $pend = $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status='verifying'")->fetchColumn();
            if($pend > 0) echo '<span class="nav-badge">'.$pend.'</span>';
          ?>
        </a>
        <a href="admin.php?page=orders&filter=verifying" class="nav-item <?= ($page==='orders'&&($_GET['filter']??'')==='verifying')?'active':'' ?>">
          <i class="fas fa-clock"></i> Pending Payments
          <?php if($pend > 0) echo '<span class="nav-badge">'.$pend.'</span>'; ?>
        </a>
        <a href="admin.php?page=users" class="nav-item <?= $page==='users'?'active':'' ?>">
          <i class="fas fa-users"></i> Users
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-section-title">Configuration</div>
        <a href="admin.php?page=settings" class="nav-item <?= $page==='settings'?'active':'' ?>">
          <i class="fas fa-cog"></i> Settings
        </a>
        <a href="index.php" target="_blank" class="nav-item">
          <i class="fas fa-external-link-alt"></i> View Store
        </a>
      </div>
    </nav>
    <div class="sidebar-footer">
      <div class="sidebar-user">
        <div class="user-avatar"><?= strtoupper(substr($_SESSION['admin_name'],0,1)) ?></div>
        <div class="user-info">
          <div class="name"><?= htmlspecialchars($_SESSION['admin_name']) ?></div>
          <div class="role">Administrator</div>
        </div>
        <a href="admin.php?action=admin_logout" class="logout-btn" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
      </div>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="main-content">

    <!-- TOPBAR -->
    <div class="topbar">
      <div class="topbar-title">
        <?php
          $titles = [
            'dashboard'  => ['Dashboard','Overview of your store'],
            'products'   => ['Products','Manage your product catalog'],
            'categories' => ['Categories','Manage product categories'],
            'orders'     => ['Orders','View and manage all orders'],
            'users'      => ['Customers','Registered user accounts'],
            'settings'   => ['Settings','Store configuration'],
          ];
          $t = $titles[$page] ?? ['Admin',''];
        ?>
        <h1><?= $t[0] ?></h1>
        <p><?= $t[1] ?></p>
      </div>
      <div class="topbar-actions">
        <?php if($page==='products'): ?>
        <button class="topbar-btn primary" onclick="openModal('addProductModal')">
          <i class="fas fa-plus"></i> Add Product
        </button>
        <?php elseif($page==='categories'): ?>
        <button class="topbar-btn primary" onclick="openModal('addCategoryModal')">
          <i class="fas fa-plus"></i> Add Category
        </button>
        <?php endif; ?>
        <a href="index.php" target="_blank" class="topbar-btn outline">
          <i class="fas fa-eye"></i> View Store
        </a>
      </div>
    </div>

    <!-- PAGE CONTENT -->
    <div class="page-content">

    <?php if(isset($_GET['success'])): ?>
    <div class="alert success"><i class="fas fa-check-circle"></i> Changes saved successfully.</div>
    <?php endif; ?>

    <?php
    // ════════════════════════════════════
    // DASHBOARD
    // ════════════════════════════════════
    if($page === 'dashboard'):
    ?>
    <div class="stats-row">
      <div class="stat-card dark">
        <div class="stat-icon dark"><i class="fas fa-shopping-bag"></i></div>
        <div class="stat-num" id="sn1"><?= $stats['total_orders'] ?></div>
        <div class="stat-label">Total Orders</div>
      </div>
      <div class="stat-card gold">
        <div class="stat-icon gold"><i class="fas fa-clock"></i></div>
        <div class="stat-num"><?= $stats['pending_orders'] ?></div>
        <div class="stat-label">Pending Orders</div>
      </div>
      <div class="stat-card" style="--c:var(--info)">
        <div class="stat-icon blue"><i class="fas fa-wallet"></i></div>
        <div class="stat-num" style="color:var(--info)"><?= $stats['pending_payments'] ?></div>
        <div class="stat-label">Awaiting Payment Verify</div>
      </div>
      <div class="stat-card green">
        <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
        <div class="stat-num"><?= $stats['paid_orders'] ?></div>
        <div class="stat-label">Paid Orders</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon dark"><i class="fas fa-box"></i></div>
        <div class="stat-num"><?= $stats['total_products'] ?></div>
        <div class="stat-label">Active Products</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon gold"><i class="fas fa-users"></i></div>
        <div class="stat-num"><?= $stats['total_users'] ?></div>
        <div class="stat-label">Registered Users</div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <div>
          <h2>Recent Orders</h2>
          <p>Latest 8 orders from your store</p>
        </div>
        <a href="admin.php?page=orders" class="btn btn-view"><i class="fas fa-arrow-right"></i> View All</a>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Order</th><th>Customer</th><th>Product</th><th>Amount</th><th>Payment</th><th>Status</th><th>Date</th><th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($recent_orders as $o): ?>
            <tr>
              <td><strong>#<?= str_pad($o['id'],5,'0',STR_PAD_LEFT) ?></strong></td>
              <td>
                <strong><?= htmlspecialchars($o['user_name']) ?></strong>
                <div class="order-address"><?= htmlspecialchars(substr($o['phone']??'',0,15)) ?></div>
              </td>
              <td><?= htmlspecialchars(substr($o['product_name'],0,24)) ?>...</td>
              <td><strong>Rs. <?= number_format($o['advance_amount']) ?></strong></td>
              <td><span class="badge <?= $o['payment_status'] ?>"><?= ucfirst($o['payment_status']) ?></span></td>
              <td><span class="badge <?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span></td>
              <td><?= date('M d', strtotime($o['created_at'])) ?></td>
              <td>
                <?php if($o['payment_status']==='verifying'): ?>
                <a href="admin.php?action=approve_payment&id=<?= $o['id'] ?>" class="btn btn-approve"><i class="fas fa-check"></i> Approve</a>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php
    // ════════════════════════════════════
    // PRODUCTS
    // ════════════════════════════════════
    elseif($page === 'products'):
    ?>
    <div class="card">
      <div class="card-header">
        <div>
          <h2>Product Catalog</h2>
          <p><?= count($products) ?> products total</p>
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Product</th><th>Category</th><th>Price</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php if(empty($products)): ?>
            <tr><td colspan="5"><div class="empty-state"><i class="fas fa-box-open"></i><h3>No Products Yet</h3><p>Add your first product using the button above.</p></div></td></tr>
            <?php else: ?>
            <?php foreach($products as $p): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:12px">
                  <?php if($p['image']): ?>
                  <img src="<?= htmlspecialchars($p['image']) ?>" class="product-thumb" alt="">
                  <?php else: ?>
                  <div class="product-thumb" style="display:flex;align-items:center;justify-content:center;color:var(--border)"><i class="fas fa-image"></i></div>
                  <?php endif; ?>
                  <div>
                    <strong><?= htmlspecialchars($p['name']) ?></strong>
                    <div style="font-size:12px;color:var(--text-light);margin-top:2px"><?= htmlspecialchars(substr($p['description'],0,40)) ?>...</div>
                  </div>
                </div>
              </td>
              <td><?= htmlspecialchars($p['cat_name'] ?? '—') ?></td>
              <td><strong>Rs. <?= number_format($p['price']) ?></strong></td>
              <td><span class="badge <?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
              <td>
                <div class="td-actions">
                  <button class="btn btn-edit" onclick="editProduct(<?= htmlspecialchars(json_encode($p)) ?>)"><i class="fas fa-edit"></i> Edit</button>
                  <a href="<?= htmlspecialchars($p['product_link']) ?>" target="_blank" class="btn btn-daraz"><i class="fas fa-external-link-alt"></i> Source</a>
                  <a href="admin.php?action=delete_product&id=<?= $p['id'] ?>" class="btn btn-delete" onclick="return confirm('Deactivate this product?')"><i class="fas fa-trash"></i></a>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ADD PRODUCT MODAL -->
    <div class="modal-overlay" id="addProductModal">
      <div class="modal">
        <div class="modal-header">
          <h3>Add New Product</h3>
          <div class="modal-close" onclick="closeModal('addProductModal')"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-body">
          <form action="admin.php" method="POST">
            <input type="hidden" name="action" value="add_product">
            <div class="form-grid">
              <div class="form-group full">
                <label>Product Name</label>
                <input type="text" name="name" placeholder="Enter product name" required>
              </div>
              <div class="form-group">
                <label>Category</label>
                <select name="category_id" required>
                  <option value="">Select Category</option>
                  <?php foreach($categories as $c): ?>
                  <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>Selling Price (Rs.)</label>
                <input type="number" name="price" placeholder="0" min="0" required>
              </div>
              <div class="form-group full">
                <label>Product Image URL</label>
                <input type="text" name="image" placeholder="https://...image.jpg">
              </div>
              <div class="form-group full">
                <label><i class="fas fa-lock" style="margin-right:5px;color:var(--warning)"></i>Source Product Link (Hidden from users)</label>
                <input type="text" name="product_link" placeholder="https://www.daraz.pk/products/..." required>
                <div class="hint"><i class="fas fa-info-circle"></i> This link is never shown to customers. Bot uses it to place orders.</div>
              </div>
              <div class="form-group full">
                <label>Description</label>
                <textarea name="description" rows="3" placeholder="Product description..."></textarea>
              </div>
              <div class="form-group">
                <label>Status</label>
                <select name="status">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </div>
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-plus"></i> Add Product</button>
          </form>
        </div>
      </div>
    </div>

    <!-- EDIT PRODUCT MODAL -->
    <div class="modal-overlay" id="editProductModal">
      <div class="modal">
        <div class="modal-header">
          <h3>Edit Product</h3>
          <div class="modal-close" onclick="closeModal('editProductModal')"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-body">
          <form action="admin.php" method="POST">
            <input type="hidden" name="action" value="edit_product">
            <input type="hidden" name="id" id="edit_id">
            <div class="form-grid">
              <div class="form-group full">
                <label>Product Name</label>
                <input type="text" name="name" id="edit_name" required>
              </div>
              <div class="form-group">
                <label>Category</label>
                <select name="category_id" id="edit_category">
                  <?php foreach($categories as $c): ?>
                  <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>Selling Price (Rs.)</label>
                <input type="number" name="price" id="edit_price" required>
              </div>
              <div class="form-group full">
                <label>Product Image URL</label>
                <input type="text" name="image" id="edit_image">
              </div>
              <div class="form-group full">
                <label><i class="fas fa-lock" style="margin-right:5px;color:var(--warning)"></i>Source Product Link</label>
                <input type="text" name="product_link" id="edit_link" required>
              </div>
              <div class="form-group full">
                <label>Description</label>
                <textarea name="description" id="edit_description" rows="3"></textarea>
              </div>
              <div class="form-group">
                <label>Status</label>
                <select name="status" id="edit_status">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </div>
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-save"></i> Save Changes</button>
          </form>
        </div>
      </div>
    </div>

    <?php
    // ════════════════════════════════════
    // CATEGORIES
    // ════════════════════════════════════
    elseif($page === 'categories'):
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">
      <div class="card">
        <div class="card-header"><div><h2>All Categories</h2><p><?= count($categories) ?> categories</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>Slug</th><th>Action</th></tr></thead>
            <tbody>
              <?php if(empty($categories)): ?>
              <tr><td colspan="3"><div class="empty-state" style="padding:30px"><i class="fas fa-tags"></i><h3>No Categories</h3></div></td></tr>
              <?php else: ?>
              <?php foreach($categories as $c): ?>
              <tr>
                <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                <td><code style="background:var(--off-white);padding:2px 8px;border-radius:4px;font-size:12px"><?= htmlspecialchars($c['slug']) ?></code></td>
                <td><a href="admin.php?action=delete_category&id=<?= $c['id'] ?>" class="btn btn-delete" onclick="return confirm('Delete this category?')"><i class="fas fa-trash"></i></a></td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h2>Add Category</h2></div>
        <div class="card-body">
          <form action="admin.php" method="POST">
            <input type="hidden" name="action" value="add_category">
            <div class="form-group">
              <label>Category Name</label>
              <input type="text" name="name" placeholder="e.g. Electronics, Beauty, Fashion..." required>
              <div class="hint"><i class="fas fa-info-circle"></i> Slug is auto-generated from name.</div>
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-plus"></i> Add Category</button>
          </form>
        </div>
      </div>
    </div>

    <!-- ADD CATEGORY MODAL (for topbar button) -->
    <div class="modal-overlay" id="addCategoryModal">
      <div class="modal">
        <div class="modal-header">
          <h3>Add New Category</h3>
          <div class="modal-close" onclick="closeModal('addCategoryModal')"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-body">
          <form action="admin.php" method="POST">
            <input type="hidden" name="action" value="add_category">
            <div class="form-group">
              <label>Category Name</label>
              <input type="text" name="name" placeholder="e.g. Electronics" required autofocus>
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-plus"></i> Add</button>
          </form>
        </div>
      </div>
    </div>

    <?php
    // ════════════════════════════════════
    // ORDERS
    // ════════════════════════════════════
    elseif($page === 'orders'):
      $filter = $_GET['filter'] ?? 'all';
    ?>
    <div class="filter-tabs">
      <?php
        $ftabs = ['all'=>'All Orders','verifying'=>'Pending Payment','confirmed'=>'Confirmed','dispatched'=>'Dispatched','delivered'=>'Delivered','cancelled'=>'Cancelled'];
        foreach($ftabs as $k=>$v):
      ?>
      <a href="admin.php?page=orders&filter=<?= $k ?>" class="filter-tab <?= $filter===$k?'active':'' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <div class="card-header">
        <div><h2>Orders</h2><p><?= count($orders) ?> orders found</p></div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Order</th><th>Customer</th><th>Product</th><th>Amount</th><th>TXN ID</th><th>Payment</th><th>Status</th><th>Date</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php if(empty($orders)): ?>
            <tr><td colspan="9"><div class="empty-state"><i class="fas fa-shopping-bag"></i><h3>No Orders</h3></div></td></tr>
            <?php else: ?>
            <?php foreach($orders as $o): ?>
            <tr>
              <td><strong>#<?= str_pad($o['id'],5,'0',STR_PAD_LEFT) ?></strong></td>
              <td>
                <strong><?= htmlspecialchars($o['user_name']) ?></strong>
                <div class="order-address"><?= htmlspecialchars($o['phone']??'') ?></div>
                <div class="order-address" style="max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($o['address']??'') ?></div>
              </td>
              <td>
                <strong style="display:block"><?= htmlspecialchars(substr($o['product_name'],0,20)) ?>...</strong>
                <a href="<?= htmlspecialchars($o['product_link']??'#') ?>" target="_blank" class="btn btn-daraz" style="margin-top:4px;font-size:11px;padding:4px 10px">
                  <i class="fas fa-external-link-alt"></i> Order on Source
                </a>
              </td>
              <td>
                <strong>Rs. <?= number_format($o['advance_amount']) ?></strong>
                <div class="order-address">Total: Rs. <?= number_format($o['total_amount']) ?></div>
              </td>
              <td>
                <?php if($o['txn_id']): ?>
                <code style="background:var(--off-white);padding:3px 8px;border-radius:4px;font-size:11px;display:block;max-width:110px;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($o['txn_id']) ?></code>
                <?php else: ?><span style="color:var(--text-light);font-size:12px">—</span><?php endif; ?>
              </td>
              <td><span class="badge <?= $o['payment_status'] ?>"><?= ucfirst($o['payment_status']) ?></span></td>
              <td><span class="badge <?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span></td>
              <td style="font-size:12px"><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
              <td>
                <div class="td-actions" style="flex-direction:column;align-items:flex-start;gap:6px">
                  <?php if($o['payment_status']==='verifying'): ?>
                  <a href="admin.php?action=approve_payment&id=<?= $o['id'] ?>" class="btn btn-approve"><i class="fas fa-check"></i> Approve</a>
                  <a href="admin.php?action=reject_payment&id=<?= $o['id'] ?>" class="btn btn-reject" onclick="return confirm('Reject this payment?')"><i class="fas fa-times"></i> Reject</a>
                  <?php endif; ?>
                  <button class="btn btn-edit" onclick="openUpdateModal(<?= $o['id'] ?>,'<?= $o['status'] ?>','<?= htmlspecialchars($o['tracking_number']??'') ?>')">
                    <i class="fas fa-edit"></i> Update
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Update Order Modal -->
    <div class="modal-overlay" id="updateOrderModal">
      <div class="modal">
        <div class="modal-header">
          <h3>Update Order Status</h3>
          <div class="modal-close" onclick="closeModal('updateOrderModal')"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-body">
          <form action="admin.php" method="POST">
            <input type="hidden" name="action" value="update_order">
            <input type="hidden" name="id" id="update_order_id">
            <div class="form-group">
              <label>Order Status</label>
              <select name="status" id="update_order_status">
                <option value="pending">Pending</option>
                <option value="confirmed">Confirmed</option>
                <option value="dispatched">Dispatched</option>
                <option value="delivered">Delivered</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>
            <div class="form-group">
              <label>Tracking Number (Optional)</label>
              <input type="text" name="tracking_number" id="update_tracking" placeholder="Daraz tracking number...">
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-save"></i> Update Order</button>
          </form>
        </div>
      </div>
    </div>

    <?php
    // ════════════════════════════════════
    // USERS
    // ════════════════════════════════════
    elseif($page === 'users'):
    ?>
    <div class="card">
      <div class="card-header"><div><h2>Registered Customers</h2><p><?= count($users) ?> users total</p></div></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Address</th><th>Orders</th><th>Joined</th></tr></thead>
          <tbody>
            <?php if(empty($users)): ?>
            <tr><td colspan="6"><div class="empty-state"><i class="fas fa-users"></i><h3>No Users</h3></div></td></tr>
            <?php else: ?>
            <?php foreach($users as $u): ?>
            <tr>
              <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td><?= htmlspecialchars($u['phone']) ?></td>
              <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;color:var(--text-light)"><?= htmlspecialchars($u['address']??'—') ?></td>
              <td><span class="badge confirmed"><?= $u['order_count'] ?> orders</span></td>
              <td style="font-size:12px"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php
    // ════════════════════════════════════
    // SETTINGS
    // ════════════════════════════════════
    elseif($page === 'settings'):
    ?>
    <div style="max-width:640px">
      <div class="card">
        <div class="card-header"><h2>Store Settings</h2></div>
        <div class="card-body">
          <form action="admin.php" method="POST">
            <input type="hidden" name="action" value="save_settings">
            <div class="form-group">
              <label>Store Name</label>
              <input type="text" name="site_name" value="<?= htmlspecialchars($settings['site_name']??'ShopNest') ?>" required>
            </div>
            <div class="form-group">
              <label>EasyPaisa Number</label>
              <input type="text" name="easypaisa_num" value="<?= htmlspecialchars($settings['easypaisa_num']??'') ?>" placeholder="03XX-XXXXXXX" required>
              <div class="hint"><i class="fas fa-info-circle"></i> This number will be displayed to customers on the payment page.</div>
            </div>
            <div class="form-group">
              <label>Announcement Bar Text</label>
              <input type="text" name="announcement" value="<?= htmlspecialchars($settings['announcement']??'') ?>" placeholder="Free delivery on orders above Rs. 2000!">
              <div class="hint"><i class="fas fa-info-circle"></i> Leave empty to hide the announcement bar.</div>
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-save"></i> Save Settings</button>
          </form>
        </div>
      </div>
    </div>

    <?php endif; ?>
    </div><!-- end page-content -->
  </div><!-- end main-content -->
</div><!-- end admin-layout -->

<?php endif; ?>

<script>
function openModal(id){ document.getElementById(id).classList.add('active') }
function closeModal(id){ document.getElementById(id).classList.remove('active') }
document.querySelectorAll('.modal-overlay').forEach(m=>{
  m.addEventListener('click',e=>{ if(e.target===m) m.classList.remove('active') })
})

function editProduct(p){
  document.getElementById('edit_id').value         = p.id;
  document.getElementById('edit_name').value       = p.name;
  document.getElementById('edit_price').value      = p.price;
  document.getElementById('edit_image').value      = p.image||'';
  document.getElementById('edit_link').value       = p.product_link||'';
  document.getElementById('edit_description').value= p.description||'';
  document.getElementById('edit_category').value   = p.category_id||'';
  document.getElementById('edit_status').value     = p.status||'active';
  openModal('editProductModal');
}

function openUpdateModal(id, status, tracking){
  document.getElementById('update_order_id').value      = id;
  document.getElementById('update_order_status').value  = status;
  document.getElementById('update_tracking').value      = tracking;
  openModal('updateOrderModal');
}

function showToast(msg, type='success'){
  const c = document.getElementById('toastContainer');
  const t = document.createElement('div');
  t.className = `toast ${type}`;
  t.innerHTML = `<i class="fas fa-${type==='success'?'check-circle':'exclamation-circle'}"></i> ${msg}`;
  c.appendChild(t);
  setTimeout(()=>t.remove(), 4000);
}
<?php if(isset($_GET['success'])): ?>
setTimeout(()=>showToast('Changes saved successfully.','success'),300);
<?php endif; ?>
</script>
</body>
</html>
