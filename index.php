<?php
session_start();
require_once 'db.php';

// ── Auth helpers ──────────────────────────────────────────────
function isLoggedIn(){ return isset($_SESSION['user_id']); }
function redirect($u){ header("Location: $u"); exit; }

// ── Handle POST actions ───────────────────────────────────────
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Register
if($action === 'register'){
    $name  = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $pass  = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $addr  = trim($_POST['address']);
    $stmt  = $pdo->prepare("INSERT INTO users(name,email,phone,password,address) VALUES(?,?,?,?,?)");
    try{ $stmt->execute([$name,$email,$phone,$pass,$addr]); $_SESSION['reg_success']=1; redirect('index.php?page=login'); }
    catch(Exception $e){ $_SESSION['error']='Email already registered.'; redirect('index.php?page=register'); }
}

// Login
if($action === 'login'){
    $email = trim($_POST['email']);
    $pass  = $_POST['password'];
    $stmt  = $pdo->prepare("SELECT * FROM users WHERE email=?");
    $stmt->execute([$email]);
    $user  = $stmt->fetch();
    if($user && password_verify($pass,$user['password'])){
        $_SESSION['user_id']=$user['id'];
        $_SESSION['user_name']=$user['name'];
        redirect('index.php?page=dashboard');
    } else { $_SESSION['error']='Invalid credentials.'; redirect('index.php?page=login'); }
}

// Logout
if($action === 'logout'){ session_destroy(); redirect('index.php'); }

// Place Order
if($action === 'place_order' && isLoggedIn()){
    $product_id = (int)$_POST['product_id'];
    $address    = trim($_POST['address']);
    $phone      = trim($_POST['phone']);
    $prod       = $pdo->prepare("SELECT * FROM products WHERE id=?");
    $prod->execute([$product_id]);
    $product    = $prod->fetch();
    if($product){
        $advance = 250;
        $stmt = $pdo->prepare("INSERT INTO orders(user_id,product_id,address,phone,advance_amount,total_amount,status,payment_status) VALUES(?,?,?,?,?,?,?,?)");
        $stmt->execute([$_SESSION['user_id'],$product_id,$address,$phone,$advance,$product['price'],'pending','unpaid']);
        $order_id = $pdo->lastInsertId();
        redirect('index.php?page=payment&order_id='.$order_id);
    }
}

// Submit TXN
if($action === 'submit_txn' && isLoggedIn()){
    $order_id = (int)$_POST['order_id'];
    $txn_id   = trim($_POST['txn_id']);
    $stmt = $pdo->prepare("UPDATE orders SET txn_id=?, payment_status='verifying' WHERE id=? AND user_id=?");
    $stmt->execute([$txn_id, $order_id, $_SESSION['user_id']]);

    // Auto verify via Gmail API
    $verified = verifyPaymentGmail($txn_id, 250);
    if($verified){
        $pdo->prepare("UPDATE orders SET payment_status='paid', status='confirmed' WHERE id=?")->execute([$order_id]);
        redirect('index.php?page=dashboard&payment=success');
    } else {
        redirect('index.php?page=payment&order_id='.$order_id.'&status=pending');
    }
}

// Gmail verification function placeholder
function verifyPaymentGmail($txn_id, $amount){
    // TODO: Implement Gmail API verification
    // Check inbox for EasyPaisa email matching txn_id and amount
    return false;
}

// ── Routing ───────────────────────────────────────────────────
$page = $_GET['page'] ?? 'home';
$category_filter = $_GET['category'] ?? '';
$search_query    = $_GET['search'] ?? '';
$product_id      = (int)($_GET['id'] ?? 0);

// Fetch categories
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

// Fetch products
$where = "WHERE p.status='active'";
$params = [];
if($category_filter){ $where .= " AND c.slug=?"; $params[] = $category_filter; }
if($search_query){ $where .= " AND p.name LIKE ?"; $params[] = "%$search_query%"; }
$stmt = $pdo->prepare("SELECT p.*, c.name as cat_name, c.slug as cat_slug FROM products p LEFT JOIN categories c ON p.category_id=c.id $where ORDER BY p.created_at DESC");
$stmt->execute($params);
$products = $stmt->fetchAll();

// Single product
$product = null;
if($page === 'product' && $product_id){
    $stmt = $pdo->prepare("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.category_id=c.id WHERE p.id=? AND p.status='active'");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();
}

// User orders
$orders = [];
if(isLoggedIn() && in_array($page, ['dashboard','orders'])){
    $stmt = $pdo->prepare("SELECT o.*, p.name as product_name, p.image as product_image FROM orders o LEFT JOIN products p ON o.product_id=p.id WHERE o.user_id=? ORDER BY o.created_at DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $orders = $stmt->fetchAll();
}

// Single order for payment page
$order = null;
if($page === 'payment' && isset($_GET['order_id'])){
    $stmt = $pdo->prepare("SELECT o.*, p.name as product_name, p.image as product_image, p.price FROM orders o LEFT JOIN products p ON o.product_id=p.id WHERE o.id=? AND o.user_id=?");
    $stmt->execute([(int)$_GET['order_id'], $_SESSION['user_id'] ?? 0]);
    $order = $stmt->fetch();
}

// Settings
$settings = [];
$rows = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
foreach($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];
$site_name      = $settings['site_name']      ?? 'ShopNest';
$easypaisa_num  = $settings['easypaisa_num']  ?? '03001234567';
$announcement   = $settings['announcement']   ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($site_name) ?> — Premium Online Store</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ═══════════════════════════════════════════
   ROOT VARIABLES
═══════════════════════════════════════════ */
:root{
  --white:      #ffffff;
  --off-white:  #f8f8f6;
  --light:      #f2f1ef;
  --border:     #e8e6e1;
  --text-dark:  #1a1a1a;
  --text-mid:   #555550;
  --text-light: #999990;
  --accent:     #1a1a1a;
  --accent-2:   #c8a96e;
  --success:    #2d7a4f;
  --danger:     #c0392b;
  --warning:    #e67e22;
  --shadow-sm:  0 1px 3px rgba(0,0,0,.06);
  --shadow-md:  0 4px 20px rgba(0,0,0,.08);
  --shadow-lg:  0 12px 40px rgba(0,0,0,.12);
  --radius:     12px;
  --radius-lg:  20px;
  --font-head:  'Playfair Display', serif;
  --font-body:  'DM Sans', sans-serif;
  --transition: all .3s cubic-bezier(.4,0,.2,1);
}

/* ═══════════════════════════════════════════
   RESET & BASE
═══════════════════════════════════════════ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:var(--font-body);background:var(--white);color:var(--text-dark);line-height:1.6;font-size:15px;-webkit-font-smoothing:antialiased}
a{text-decoration:none;color:inherit;transition:var(--transition)}
img{max-width:100%;height:auto;display:block}
ul{list-style:none}
input,textarea,select,button{font-family:var(--font-body);outline:none;border:none}

/* ═══════════════════════════════════════════
   SCROLLBAR
═══════════════════════════════════════════ */
::-webkit-scrollbar{width:6px}
::-webkit-scrollbar-track{background:var(--light)}
::-webkit-scrollbar-thumb{background:var(--border);border-radius:3px}

/* ═══════════════════════════════════════════
   ANNOUNCEMENT BAR
═══════════════════════════════════════════ */
.announcement-bar{
  background:var(--text-dark);color:var(--white);
  text-align:center;padding:10px 20px;font-size:13px;
  letter-spacing:.5px;font-weight:500;
}
.announcement-bar i{margin-right:6px;color:var(--accent-2)}

/* ═══════════════════════════════════════════
   HEADER
═══════════════════════════════════════════ */
.header{
  background:var(--white);border-bottom:1px solid var(--border);
  position:sticky;top:0;z-index:1000;
  box-shadow:var(--shadow-sm);
}
.header-inner{
  max-width:1280px;margin:0 auto;padding:0 24px;
  display:flex;align-items:center;justify-content:space-between;
  height:72px;gap:24px;
}
.logo{
  font-family:var(--font-head);font-size:26px;font-weight:700;
  color:var(--text-dark);letter-spacing:-.5px;white-space:nowrap;
}
.logo span{color:var(--accent-2)}
.search-bar{
  flex:1;max-width:480px;position:relative;
}
.search-bar input{
  width:100%;padding:11px 48px 11px 18px;
  border:1.5px solid var(--border);border-radius:50px;
  background:var(--off-white);font-size:14px;color:var(--text-dark);
  transition:var(--transition);
}
.search-bar input:focus{border-color:var(--text-dark);background:var(--white)}
.search-bar button{
  position:absolute;right:4px;top:50%;transform:translateY(-50%);
  background:var(--text-dark);color:var(--white);border-radius:50px;
  padding:7px 16px;font-size:13px;cursor:pointer;transition:var(--transition);
}
.search-bar button:hover{background:var(--accent-2)}
.header-actions{display:flex;align-items:center;gap:8px}
.header-btn{
  display:flex;align-items:center;gap:7px;padding:9px 16px;
  border-radius:50px;font-size:13px;font-weight:500;cursor:pointer;
  transition:var(--transition);white-space:nowrap;
}
.header-btn.outline{border:1.5px solid var(--border);color:var(--text-mid)}
.header-btn.outline:hover{border-color:var(--text-dark);color:var(--text-dark)}
.header-btn.solid{background:var(--text-dark);color:var(--white)}
.header-btn.solid:hover{background:var(--accent-2)}
.header-btn i{font-size:14px}

/* ═══════════════════════════════════════════
   NAV
═══════════════════════════════════════════ */
.nav{background:var(--white);border-bottom:1px solid var(--border)}
.nav-inner{
  max-width:1280px;margin:0 auto;padding:0 24px;
  display:flex;align-items:center;gap:4px;overflow-x:auto;
  scrollbar-width:none;
}
.nav-inner::-webkit-scrollbar{display:none}
.nav-link{
  padding:14px 16px;font-size:13.5px;font-weight:500;
  color:var(--text-mid);white-space:nowrap;border-bottom:2px solid transparent;
  transition:var(--transition);
}
.nav-link:hover,.nav-link.active{color:var(--text-dark);border-bottom-color:var(--text-dark)}

/* ═══════════════════════════════════════════
   MAIN CONTAINER
═══════════════════════════════════════════ */
.main{max-width:1280px;margin:0 auto;padding:40px 24px;min-height:70vh}

/* ═══════════════════════════════════════════
   HERO SECTION
═══════════════════════════════════════════ */
.hero{
  background:var(--text-dark);border-radius:var(--radius-lg);
  padding:72px 56px;margin-bottom:56px;position:relative;overflow:hidden;
  display:flex;align-items:center;justify-content:space-between;
}
.hero::before{
  content:'';position:absolute;top:-80px;right:-80px;
  width:400px;height:400px;border-radius:50%;
  background:radial-gradient(circle, rgba(200,169,110,.2) 0%, transparent 70%);
}
.hero::after{
  content:'';position:absolute;bottom:-60px;left:30%;
  width:300px;height:300px;border-radius:50%;
  background:radial-gradient(circle, rgba(200,169,110,.1) 0%, transparent 70%);
}
.hero-content{position:relative;z-index:1;max-width:520px}
.hero-badge{
  display:inline-flex;align-items:center;gap:8px;
  background:rgba(200,169,110,.15);color:var(--accent-2);
  padding:6px 14px;border-radius:50px;font-size:12px;font-weight:600;
  letter-spacing:.8px;text-transform:uppercase;margin-bottom:20px;
  border:1px solid rgba(200,169,110,.3);
}
.hero h1{
  font-family:var(--font-head);font-size:48px;font-weight:700;
  color:var(--white);line-height:1.15;margin-bottom:16px;
}
.hero h1 span{color:var(--accent-2)}
.hero p{color:rgba(255,255,255,.65);font-size:16px;margin-bottom:32px;line-height:1.7}
.hero-cta{
  display:inline-flex;align-items:center;gap:10px;
  background:var(--accent-2);color:var(--white);
  padding:14px 28px;border-radius:50px;font-weight:600;font-size:15px;
  transition:var(--transition);
}
.hero-cta:hover{background:var(--white);color:var(--text-dark);transform:translateY(-2px)}
.hero-stats{
  position:relative;z-index:1;display:flex;flex-direction:column;gap:20px;
}
.hero-stat{
  background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.1);
  border-radius:var(--radius);padding:20px 28px;text-align:center;
  backdrop-filter:blur(10px);
}
.hero-stat .num{
  font-family:var(--font-head);font-size:32px;font-weight:700;
  color:var(--accent-2);display:block;
}
.hero-stat .label{color:rgba(255,255,255,.5);font-size:12px;letter-spacing:.5px;text-transform:uppercase}

/* ═══════════════════════════════════════════
   SECTION HEADER
═══════════════════════════════════════════ */
.section-header{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:28px}
.section-title{font-family:var(--font-head);font-size:28px;font-weight:700;color:var(--text-dark)}
.section-subtitle{font-size:14px;color:var(--text-light);margin-top:4px}
.view-all{font-size:13px;font-weight:600;color:var(--text-mid);display:flex;align-items:center;gap:6px;transition:var(--transition)}
.view-all:hover{color:var(--text-dark)}

/* ═══════════════════════════════════════════
   CATEGORY CHIPS
═══════════════════════════════════════════ */
.category-chips{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:36px}
.chip{
  padding:8px 18px;border-radius:50px;font-size:13px;font-weight:500;
  border:1.5px solid var(--border);color:var(--text-mid);cursor:pointer;
  transition:var(--transition);display:flex;align-items:center;gap:7px;
}
.chip:hover,.chip.active{background:var(--text-dark);color:var(--white);border-color:var(--text-dark)}
.chip i{font-size:13px}

/* ═══════════════════════════════════════════
   PRODUCT GRID
═══════════════════════════════════════════ */
.product-grid{
  display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));
  gap:24px;
}
.product-card{
  background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);
  overflow:hidden;transition:var(--transition);cursor:pointer;
  animation:fadeInUp .5s ease both;
}
.product-card:hover{box-shadow:var(--shadow-lg);transform:translateY(-4px);border-color:transparent}
@keyframes fadeInUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
.product-card:nth-child(1){animation-delay:.05s}
.product-card:nth-child(2){animation-delay:.1s}
.product-card:nth-child(3){animation-delay:.15s}
.product-card:nth-child(4){animation-delay:.2s}
.product-card:nth-child(5){animation-delay:.25s}
.product-card:nth-child(6){animation-delay:.3s}
.product-img{
  width:100%;height:220px;object-fit:cover;background:var(--light);
  transition:var(--transition);
}
.product-card:hover .product-img{transform:scale(1.03)}
.product-img-placeholder{
  width:100%;height:220px;background:var(--light);
  display:flex;align-items:center;justify-content:center;
  color:var(--border);font-size:48px;
}
.product-body{padding:18px}
.product-category{
  font-size:11px;font-weight:600;letter-spacing:.8px;text-transform:uppercase;
  color:var(--accent-2);margin-bottom:6px;
}
.product-name{font-family:var(--font-head);font-size:17px;font-weight:600;color:var(--text-dark);margin-bottom:8px;line-height:1.3}
.product-desc{font-size:13px;color:var(--text-light);margin-bottom:14px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.product-footer{display:flex;align-items:center;justify-content:space-between}
.product-price{font-family:var(--font-head);font-size:20px;font-weight:700;color:var(--text-dark)}
.product-price span{font-size:12px;color:var(--text-light);font-family:var(--font-body);font-weight:400}
.btn-buy{
  background:var(--text-dark);color:var(--white);padding:9px 18px;
  border-radius:50px;font-size:13px;font-weight:600;cursor:pointer;
  transition:var(--transition);display:flex;align-items:center;gap:6px;
}
.btn-buy:hover{background:var(--accent-2)}

/* ═══════════════════════════════════════════
   PRODUCT DETAIL PAGE
═══════════════════════════════════════════ */
.product-detail{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:start}
.detail-img-wrap{border-radius:var(--radius-lg);overflow:hidden;border:1px solid var(--border)}
.detail-img{width:100%;height:480px;object-fit:cover}
.detail-content{}
.detail-badge{
  display:inline-flex;align-items:center;gap:6px;
  background:var(--light);color:var(--text-mid);
  padding:5px 12px;border-radius:50px;font-size:12px;font-weight:500;margin-bottom:14px;
}
.detail-name{font-family:var(--font-head);font-size:36px;font-weight:700;margin-bottom:12px;line-height:1.2}
.detail-price-wrap{display:flex;align-items:baseline;gap:10px;margin-bottom:20px}
.detail-price{font-family:var(--font-head);font-size:32px;font-weight:700;color:var(--text-dark)}
.advance-note{
  background:linear-gradient(135deg,#fff8ee,#fef3e2);
  border:1px solid #f0d090;border-radius:var(--radius);padding:16px 20px;margin-bottom:24px;
}
.advance-note .title{font-weight:600;font-size:14px;color:#b8860b;display:flex;align-items:center;gap:8px;margin-bottom:6px}
.advance-note p{font-size:13px;color:var(--text-mid);line-height:1.6}
.advance-note strong{color:var(--text-dark)}
.detail-desc{color:var(--text-mid);font-size:15px;line-height:1.8;margin-bottom:28px}
.order-form{}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px}
.form-group{margin-bottom:16px}
.form-group label{display:block;font-size:13px;font-weight:600;color:var(--text-dark);margin-bottom:7px;letter-spacing:.3px}
.form-group input,.form-group textarea,.form-group select{
  width:100%;padding:12px 16px;border:1.5px solid var(--border);border-radius:var(--radius);
  font-size:14px;color:var(--text-dark);background:var(--white);transition:var(--transition);
}
.form-group input:focus,.form-group textarea:focus{border-color:var(--text-dark);box-shadow:0 0 0 3px rgba(26,26,26,.06)}
.btn-primary{
  width:100%;padding:15px;background:var(--text-dark);color:var(--white);
  border-radius:50px;font-size:15px;font-weight:600;cursor:pointer;
  transition:var(--transition);display:flex;align-items:center;justify-content:center;gap:10px;
  border:none;
}
.btn-primary:hover{background:var(--accent-2);transform:translateY(-1px);box-shadow:var(--shadow-md)}

/* ═══════════════════════════════════════════
   PAYMENT PAGE
═══════════════════════════════════════════ */
.payment-card{
  max-width:560px;margin:0 auto;
  background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;
  box-shadow:var(--shadow-md);
}
.payment-header{
  background:var(--text-dark);padding:28px 32px;
  display:flex;align-items:center;gap:16px;
}
.payment-header i{font-size:28px;color:var(--accent-2)}
.payment-header h2{font-family:var(--font-head);font-size:22px;color:var(--white);font-weight:600}
.payment-header p{color:rgba(255,255,255,.5);font-size:13px;margin-top:2px}
.payment-body{padding:32px}
.payment-amount-box{
  background:linear-gradient(135deg,#1a1a1a,#2d2d2d);
  border-radius:var(--radius);padding:24px;text-align:center;margin-bottom:24px;
}
.payment-amount-box .label{color:rgba(255,255,255,.5);font-size:12px;letter-spacing:.8px;text-transform:uppercase;margin-bottom:6px}
.payment-amount-box .amount{font-family:var(--font-head);font-size:40px;font-weight:700;color:var(--accent-2)}
.payment-amount-box .sub{color:rgba(255,255,255,.4);font-size:12px;margin-top:4px}
.easypaisa-box{
  background:var(--off-white);border:1.5px dashed var(--border);
  border-radius:var(--radius);padding:20px;margin-bottom:24px;
  display:flex;align-items:center;gap:16px;
}
.easypaisa-icon{
  width:52px;height:52px;background:#00a651;border-radius:12px;
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
}
.easypaisa-icon i{color:var(--white);font-size:22px}
.easypaisa-info .label{font-size:12px;color:var(--text-light);font-weight:500;margin-bottom:3px}
.easypaisa-info .number{font-family:var(--font-head);font-size:22px;font-weight:700;color:var(--text-dark);letter-spacing:1px}
.easypaisa-info .copy-btn{
  font-size:12px;color:var(--accent-2);cursor:pointer;font-weight:600;
  display:flex;align-items:center;gap:4px;margin-top:3px;
}
.steps-list{margin-bottom:24px}
.step-item{
  display:flex;align-items:flex-start;gap:14px;padding:12px 0;
  border-bottom:1px solid var(--border);
}
.step-item:last-child{border-bottom:none}
.step-num{
  width:28px;height:28px;border-radius:50%;background:var(--text-dark);
  color:var(--white);display:flex;align-items:center;justify-content:center;
  font-size:12px;font-weight:700;flex-shrink:0;margin-top:1px;
}
.step-text{font-size:13.5px;color:var(--text-mid);line-height:1.6}
.step-text strong{color:var(--text-dark)}
.txn-form .form-group{margin-bottom:20px}
.btn-verify{
  width:100%;padding:15px;background:var(--text-dark);color:var(--white);
  border-radius:50px;font-size:15px;font-weight:600;cursor:pointer;
  transition:var(--transition);border:none;display:flex;align-items:center;
  justify-content:center;gap:10px;
}
.btn-verify:hover{background:var(--accent-2)}
.verifying-overlay{
  display:none;position:fixed;inset:0;background:rgba(26,26,26,.7);
  z-index:9999;align-items:center;justify-content:center;
  backdrop-filter:blur(4px);
}
.verifying-overlay.active{display:flex}
.verifying-box{
  background:var(--white);border-radius:var(--radius-lg);padding:48px;
  text-align:center;max-width:360px;width:90%;
  animation:scaleIn .3s ease;
}
@keyframes scaleIn{from{transform:scale(.9);opacity:0}to{transform:scale(1);opacity:1}}
.spinner{
  width:56px;height:56px;border:3px solid var(--border);
  border-top-color:var(--text-dark);border-radius:50%;
  animation:spin 1s linear infinite;margin:0 auto 20px;
}
@keyframes spin{to{transform:rotate(360deg)}}
.verifying-box h3{font-family:var(--font-head);font-size:22px;margin-bottom:8px}
.verifying-box p{color:var(--text-light);font-size:14px}

/* ═══════════════════════════════════════════
   USER DASHBOARD
═══════════════════════════════════════════ */
.dashboard-header{margin-bottom:36px}
.dashboard-header h1{font-family:var(--font-head);font-size:32px;font-weight:700;margin-bottom:6px}
.dashboard-header p{color:var(--text-light);font-size:15px}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:20px;margin-bottom:40px}
.stat-card{
  background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);
  padding:24px;transition:var(--transition);
}
.stat-card:hover{box-shadow:var(--shadow-md);transform:translateY(-2px)}
.stat-icon{
  width:44px;height:44px;border-radius:10px;
  display:flex;align-items:center;justify-content:center;font-size:18px;margin-bottom:14px;
}
.stat-icon.dark{background:var(--text-dark);color:var(--white)}
.stat-icon.gold{background:linear-gradient(135deg,#c8a96e,#e8c97e);color:var(--white)}
.stat-icon.green{background:linear-gradient(135deg,#2d7a4f,#3da066);color:var(--white)}
.stat-num{font-family:var(--font-head);font-size:28px;font-weight:700;margin-bottom:3px}
.stat-label{font-size:12px;color:var(--text-light);font-weight:500;letter-spacing:.3px}

/* ═══════════════════════════════════════════
   ORDERS TABLE / CARDS
═══════════════════════════════════════════ */
.orders-section h2{font-family:var(--font-head);font-size:22px;margin-bottom:20px}
.order-card{
  background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);
  padding:20px 24px;margin-bottom:16px;display:flex;align-items:center;gap:20px;
  transition:var(--transition);animation:fadeInUp .4s ease both;
}
.order-card:hover{box-shadow:var(--shadow-md)}
.order-product-img{
  width:72px;height:72px;border-radius:10px;object-fit:cover;
  background:var(--light);flex-shrink:0;
}
.order-info{flex:1}
.order-name{font-weight:600;font-size:15px;margin-bottom:4px}
.order-meta{font-size:13px;color:var(--text-light);display:flex;gap:16px;flex-wrap:wrap}
.order-meta span{display:flex;align-items:center;gap:5px}
.order-status{flex-shrink:0;text-align:right}
.badge{
  display:inline-flex;align-items:center;gap:5px;
  padding:5px 12px;border-radius:50px;font-size:12px;font-weight:600;
  letter-spacing:.3px;
}
.badge.pending{background:#fff8e1;color:#f09000}
.badge.confirmed{background:#e8f5e9;color:#2d7a4f}
.badge.dispatched{background:#e3f2fd;color:#1565c0}
.badge.delivered{background:#e8f5e9;color:#1b5e20}
.badge.cancelled{background:#fce4ec;color:#c62828}
.badge.unpaid{background:#fff3e0;color:#e65100}
.badge.paid{background:#e8f5e9;color:#2d7a4f}
.badge.verifying{background:#e8eaf6;color:#3949ab}

/* ═══════════════════════════════════════════
   PROGRESS TRACKER
═══════════════════════════════════════════ */
.progress-tracker{
  display:flex;align-items:center;margin-top:12px;
}
.tracker-step{
  display:flex;flex-direction:column;align-items:center;gap:5px;flex:1;
  position:relative;
}
.tracker-step::before{
  content:'';position:absolute;top:14px;left:50%;right:-50%;
  height:2px;background:var(--border);z-index:0;
}
.tracker-step:last-child::before{display:none}
.tracker-dot{
  width:28px;height:28px;border-radius:50%;background:var(--border);
  display:flex;align-items:center;justify-content:center;font-size:11px;
  color:var(--text-light);z-index:1;position:relative;transition:var(--transition);
}
.tracker-dot.done{background:var(--text-dark);color:var(--white)}
.tracker-dot.active{background:var(--accent-2);color:var(--white);box-shadow:0 0 0 4px rgba(200,169,110,.2)}
.tracker-label{font-size:10px;color:var(--text-light);text-align:center;font-weight:500}

/* ═══════════════════════════════════════════
   AUTH PAGES
═══════════════════════════════════════════ */
.auth-wrap{max-width:440px;margin:0 auto}
.auth-card{
  background:var(--white);border:1px solid var(--border);border-radius:var(--radius-lg);
  padding:40px;box-shadow:var(--shadow-md);
}
.auth-title{font-family:var(--font-head);font-size:28px;font-weight:700;margin-bottom:6px}
.auth-sub{color:var(--text-light);font-size:14px;margin-bottom:28px}
.auth-footer{text-align:center;margin-top:20px;font-size:13px;color:var(--text-light)}
.auth-footer a{color:var(--text-dark);font-weight:600}

/* ═══════════════════════════════════════════
   ALERTS
═══════════════════════════════════════════ */
.alert{
  padding:14px 20px;border-radius:var(--radius);margin-bottom:20px;
  display:flex;align-items:center;gap:10px;font-size:14px;font-weight:500;
}
.alert.success{background:#e8f5e9;color:#2d7a4f;border:1px solid #c8e6c9}
.alert.error{background:#fce4ec;color:#c62828;border:1px solid #ffcdd2}
.alert.warning{background:#fff8e1;color:#f57f17;border:1px solid #ffe082}

/* ═══════════════════════════════════════════
   EMPTY STATE
═══════════════════════════════════════════ */
.empty-state{text-align:center;padding:80px 20px}
.empty-state i{font-size:56px;color:var(--border);margin-bottom:20px;display:block}
.empty-state h3{font-family:var(--font-head);font-size:22px;margin-bottom:8px}
.empty-state p{color:var(--text-light);font-size:14px}

/* ═══════════════════════════════════════════
   FOOTER
═══════════════════════════════════════════ */
.footer{background:var(--text-dark);color:var(--white);padding:56px 0 24px;margin-top:80px}
.footer-inner{max-width:1280px;margin:0 auto;padding:0 24px}
.footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:40px;margin-bottom:48px}
.footer-brand .logo{margin-bottom:12px}
.footer-brand p{color:rgba(255,255,255,.45);font-size:13.5px;line-height:1.8;max-width:260px}
.footer-col h4{font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:rgba(255,255,255,.5);margin-bottom:16px}
.footer-col ul{display:flex;flex-direction:column;gap:10px}
.footer-col ul li a{font-size:13.5px;color:rgba(255,255,255,.6);transition:var(--transition)}
.footer-col ul li a:hover{color:var(--accent-2)}
.footer-bottom{border-top:1px solid rgba(255,255,255,.08);padding-top:24px;display:flex;align-items:center;justify-content:space-between;font-size:13px;color:rgba(255,255,255,.3)}
.footer-bottom a{color:rgba(255,255,255,.5);transition:var(--transition)}
.footer-bottom a:hover{color:var(--accent-2)}

/* ═══════════════════════════════════════════
   TOAST NOTIFICATION
═══════════════════════════════════════════ */
.toast-container{position:fixed;top:24px;right:24px;z-index:9999;display:flex;flex-direction:column;gap:10px}
.toast{
  background:var(--text-dark);color:var(--white);
  padding:14px 20px;border-radius:var(--radius);
  display:flex;align-items:center;gap:12px;
  box-shadow:var(--shadow-lg);font-size:14px;font-weight:500;
  animation:slideInRight .3s ease;min-width:280px;
}
@keyframes slideInRight{from{transform:translateX(100%);opacity:0}to{transform:translateX(0);opacity:1}}
.toast.success{border-left:4px solid #2d7a4f}
.toast.error{border-left:4px solid #c62828}
.toast i{font-size:16px}
.toast.success i{color:#4caf50}
.toast.error i{color:#ef5350}

/* ═══════════════════════════════════════════
   RESPONSIVE
═══════════════════════════════════════════ */
@media(max-width:900px){
  .hero{padding:48px 32px;flex-direction:column;gap:32px}
  .hero h1{font-size:34px}
  .hero-stats{flex-direction:row}
  .product-detail{grid-template-columns:1fr}
  .footer-grid{grid-template-columns:1fr 1fr}
}
@media(max-width:640px){
  .header-inner{height:60px;gap:12px}
  .logo{font-size:20px}
  .search-bar{display:none}
  .hero{padding:32px 20px}
  .hero h1{font-size:28px}
  .product-grid{grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:14px}
  .main{padding:24px 16px}
  .footer-grid{grid-template-columns:1fr}
}
</style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Verifying Overlay -->
<div class="verifying-overlay" id="verifyingOverlay">
  <div class="verifying-box">
    <div class="spinner"></div>
    <h3>Verifying Payment</h3>
    <p>Please wait while we confirm your transaction...</p>
  </div>
</div>

<?php if($announcement): ?>
<div class="announcement-bar">
  <i class="fas fa-bolt"></i>
  <?= htmlspecialchars($announcement) ?>
</div>
<?php endif; ?>

<!-- HEADER -->
<header class="header">
  <div class="header-inner">
    <a href="index.php" class="logo"><?= htmlspecialchars($site_name) ?><span>.</span></a>

    <form action="index.php" method="GET" class="search-bar">
      <input type="hidden" name="page" value="home">
      <input type="text" name="search" placeholder="Search products..." value="<?= htmlspecialchars($search_query) ?>">
      <button type="submit"><i class="fas fa-search"></i></button>
    </form>

    <div class="header-actions">
      <?php if(isLoggedIn()): ?>
        <a href="index.php?page=dashboard" class="header-btn outline">
          <i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['user_name']) ?>
        </a>
        <a href="index.php?action=logout" class="header-btn solid">
          <i class="fas fa-sign-out-alt"></i> Logout
        </a>
      <?php else: ?>
        <a href="index.php?page=login" class="header-btn outline">
          <i class="fas fa-sign-in-alt"></i> Login
        </a>
        <a href="index.php?page=register" class="header-btn solid">
          <i class="fas fa-user-plus"></i> Register
        </a>
      <?php endif; ?>
    </div>
  </div>
</header>

<!-- NAV -->
<nav class="nav">
  <div class="nav-inner">
    <a href="index.php" class="nav-link <?= $page==='home'&&!$category_filter?'active':'' ?>">
      <i class="fas fa-home" style="margin-right:5px;font-size:12px"></i> Home
    </a>
    <a href="index.php?page=home" class="nav-link <?= $page==='home'&&!$category_filter?'':''; ?>">All Products</a>
    <?php foreach($categories as $cat): ?>
    <a href="index.php?page=home&category=<?= urlencode($cat['slug']) ?>" class="nav-link <?= $category_filter===$cat['slug']?'active':'' ?>">
      <?= htmlspecialchars($cat['name']) ?>
    </a>
    <?php endforeach; ?>
  </div>
</nav>

<!-- MAIN -->
<main class="main">
<?php

// ── SESSION ALERTS ──────────────────────────────────────────
if(isset($_SESSION['error'])){
  echo '<div class="alert error"><i class="fas fa-exclamation-circle"></i>'.htmlspecialchars($_SESSION['error']).'</div>';
  unset($_SESSION['error']);
}
if(isset($_SESSION['reg_success'])){
  echo '<div class="alert success"><i class="fas fa-check-circle"></i>Account created successfully! Please login.</div>';
  unset($_SESSION['reg_success']);
}
if(isset($_GET['payment']) && $_GET['payment']==='success'){
  echo '<div class="alert success"><i class="fas fa-check-circle"></i>Payment verified! Your order has been confirmed.</div>';
}

// ════════════════════════════════════
// PAGE: HOME
// ════════════════════════════════════
if($page === 'home' || $page === ''):
?>

<?php if(!$search_query && !$category_filter): ?>
<!-- HERO -->
<section class="hero">
  <div class="hero-content">
    <div class="hero-badge"><i class="fas fa-star"></i> Premium Quality Products</div>
    <h1>Discover <span>Exceptional</span> Products Delivered to You</h1>
    <p>Browse thousands of curated products from top brands. Simple ordering, secure payment, and reliable delivery.</p>
    <a href="#products" class="hero-cta">
      <i class="fas fa-arrow-down"></i> Explore Collection
    </a>
  </div>
  <div class="hero-stats">
    <div class="hero-stat">
      <span class="num">500+</span>
      <span class="label">Products</span>
    </div>
    <div class="hero-stat">
      <span class="num">2K+</span>
      <span class="label">Happy Customers</span>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- CATEGORY CHIPS -->
<div class="category-chips">
  <a href="index.php?page=home" class="chip <?= !$category_filter?'active':'' ?>">
    <i class="fas fa-th-large"></i> All
  </a>
  <?php foreach($categories as $cat): ?>
  <a href="index.php?page=home&category=<?= urlencode($cat['slug']) ?>" class="chip <?= $category_filter===$cat['slug']?'active':'' ?>">
    <?php
      $icons = ['electronics'=>'fa-microchip','beauty'=>'fa-spa','fashion'=>'fa-tshirt','home'=>'fa-home','sports'=>'fa-running','toys'=>'fa-gamepad','books'=>'fa-book','food'=>'fa-utensils'];
      $slug  = $cat['slug'];
      $icon  = $icons[$slug] ?? 'fa-tag';
    ?>
    <i class="fas <?= $icon ?>"></i> <?= htmlspecialchars($cat['name']) ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- PRODUCTS -->
<div id="products">
  <div class="section-header">
    <div>
      <div class="section-title">
        <?= $search_query ? 'Search Results for "'.htmlspecialchars($search_query).'"' : ($category_filter ? htmlspecialchars(ucfirst($category_filter)) : 'Featured Products') ?>
      </div>
      <div class="section-subtitle"><?= count($products) ?> products found</div>
    </div>
  </div>

  <?php if(empty($products)): ?>
  <div class="empty-state">
    <i class="fas fa-box-open"></i>
    <h3>No Products Found</h3>
    <p>Try a different search or category.</p>
  </div>
  <?php else: ?>
  <div class="product-grid">
    <?php foreach($products as $p): ?>
    <div class="product-card" onclick="window.location='index.php?page=product&id=<?= $p['id'] ?>'">
      <?php if($p['image']): ?>
        <img src="<?= htmlspecialchars($p['image']) ?>" alt="<?= htmlspecialchars($p['name']) ?>" class="product-img">
      <?php else: ?>
        <div class="product-img-placeholder"><i class="fas fa-image"></i></div>
      <?php endif; ?>
      <div class="product-body">
        <div class="product-category"><?= htmlspecialchars($p['cat_name'] ?? '') ?></div>
        <div class="product-name"><?= htmlspecialchars($p['name']) ?></div>
        <div class="product-desc"><?= htmlspecialchars($p['description']) ?></div>
        <div class="product-footer">
          <div class="product-price">Rs. <?= number_format($p['price']) ?> <span>+250 advance</span></div>
          <a href="index.php?page=product&id=<?= $p['id'] ?>" class="btn-buy" onclick="event.stopPropagation()">
            <i class="fas fa-shopping-bag"></i> Buy
          </a>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php
// ════════════════════════════════════
// PAGE: PRODUCT DETAIL
// ════════════════════════════════════
elseif($page === 'product'):
  if(!$product){ echo '<div class="alert error"><i class="fas fa-exclamation-circle"></i> Product not found.</div>'; }
  else:
?>
<div class="product-detail">
  <div class="detail-img-wrap">
    <?php if($product['image']): ?>
      <img src="<?= htmlspecialchars($product['image']) ?>" class="detail-img" alt="<?= htmlspecialchars($product['name']) ?>">
    <?php else: ?>
      <div class="product-img-placeholder" style="height:480px"><i class="fas fa-image"></i></div>
    <?php endif; ?>
  </div>
  <div class="detail-content">
    <div class="detail-badge"><i class="fas fa-tag"></i> <?= htmlspecialchars($product['cat_name'] ?? 'Product') ?></div>
    <h1 class="detail-name"><?= htmlspecialchars($product['name']) ?></h1>
    <div class="detail-price-wrap">
      <div class="detail-price">Rs. <?= number_format($product['price']) ?></div>
    </div>

    <div class="advance-note">
      <div class="title"><i class="fas fa-info-circle"></i> Advance Payment Required</div>
      <p>A <strong>Rs. 250 advance</strong> is required to confirm your order. This amount will be adjusted in your delivery charges. The remaining balance will be collected at the time of delivery.</p>
    </div>

    <p class="detail-desc"><?= nl2br(htmlspecialchars($product['description'])) ?></p>

    <?php if(!isLoggedIn()): ?>
      <div class="alert warning"><i class="fas fa-lock"></i> Please <a href="index.php?page=login" style="color:inherit;font-weight:700;text-decoration:underline">login</a> to place an order.</div>
    <?php else: ?>
    <form action="index.php" method="POST" class="order-form">
      <input type="hidden" name="action" value="place_order">
      <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
      <div class="form-row">
        <div class="form-group">
          <label><i class="fas fa-phone" style="margin-right:6px"></i>Phone Number</label>
          <input type="text" name="phone" placeholder="03XX-XXXXXXX" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-city" style="margin-right:6px"></i>City</label>
          <input type="text" name="city" placeholder="Your city" required>
        </div>
      </div>
      <div class="form-group">
        <label><i class="fas fa-map-marker-alt" style="margin-right:6px"></i>Delivery Address</label>
        <textarea name="address" rows="3" placeholder="Full delivery address..." required></textarea>
      </div>
      <button type="submit" class="btn-primary">
        <i class="fas fa-shopping-cart"></i> Place Order — Rs. 250 Advance
      </button>
    </form>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php
// ════════════════════════════════════
// PAGE: PAYMENT
// ════════════════════════════════════
elseif($page === 'payment'):
  if(!$order){ echo '<div class="alert error"><i class="fas fa-exclamation-circle"></i> Order not found.</div>'; }
  else:
    $status = $_GET['status'] ?? '';
?>
<div class="payment-card">
  <div class="payment-header">
    <i class="fas fa-mobile-alt"></i>
    <div>
      <h2>Complete Payment</h2>
      <p>Order #<?= str_pad($order['id'],5,'0',STR_PAD_LEFT) ?> — <?= htmlspecialchars($order['product_name']) ?></p>
    </div>
  </div>
  <div class="payment-body">
    <?php if($status === 'pending'): ?>
    <div class="alert warning"><i class="fas fa-clock"></i> Payment not verified yet. Please check your TXN ID and try again.</div>
    <?php endif; ?>

    <div class="payment-amount-box">
      <div class="label">Advance Amount to Pay</div>
      <div class="amount">Rs. 250</div>
      <div class="sub">Remaining balance collected on delivery</div>
    </div>

    <div class="easypaisa-box">
      <div class="easypaisa-icon"><i class="fas fa-wallet"></i></div>
      <div class="easypaisa-info">
        <div class="label">Send to EasyPaisa Number</div>
        <div class="number"><?= htmlspecialchars($easypaisa_num) ?></div>
        <div class="copy-btn" onclick="copyNumber()">
          <i class="fas fa-copy"></i> Copy Number
        </div>
      </div>
    </div>

    <div class="steps-list">
      <div class="step-item">
        <div class="step-num">1</div>
        <div class="step-text">Open your <strong>EasyPaisa</strong> app and send exactly <strong>Rs. 250</strong> to the number above.</div>
      </div>
      <div class="step-item">
        <div class="step-num">2</div>
        <div class="step-text">After payment, note the <strong>Transaction ID (TXN ID)</strong> from your EasyPaisa confirmation.</div>
      </div>
      <div class="step-item">
        <div class="step-num">3</div>
        <div class="step-text">Enter the TXN ID below and click <strong>Verify Payment</strong> — your order will be confirmed instantly.</div>
      </div>
    </div>

    <form action="index.php" method="POST" class="txn-form" onsubmit="showVerifying()">
      <input type="hidden" name="action" value="submit_txn">
      <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
      <div class="form-group">
        <label><i class="fas fa-hashtag" style="margin-right:6px"></i>Transaction ID (TXN ID)</label>
        <input type="text" name="txn_id" placeholder="Enter your EasyPaisa transaction ID" required>
      </div>
      <button type="submit" class="btn-verify">
        <i class="fas fa-shield-alt"></i> Verify Payment & Confirm Order
      </button>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
// ════════════════════════════════════
// PAGE: DASHBOARD
// ════════════════════════════════════
elseif($page === 'dashboard'):
  if(!isLoggedIn()){ redirect('index.php?page=login'); }
  $total    = count($orders);
  $pending  = count(array_filter($orders, fn($o)=>$o['status']==='pending'));
  $delivered= count(array_filter($orders, fn($o)=>$o['status']==='delivered'));
?>
<div class="dashboard-header">
  <h1>Welcome back, <?= htmlspecialchars($_SESSION['user_name']) ?></h1>
  <p>Manage your orders and track deliveries from your personal dashboard.</p>
</div>

<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-icon dark"><i class="fas fa-shopping-bag"></i></div>
    <div class="stat-num"><?= $total ?></div>
    <div class="stat-label">Total Orders</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon gold"><i class="fas fa-clock"></i></div>
    <div class="stat-num"><?= $pending ?></div>
    <div class="stat-label">Pending Orders</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
    <div class="stat-num"><?= $delivered ?></div>
    <div class="stat-label">Delivered</div>
  </div>
</div>

<div class="orders-section">
  <h2>Your Orders</h2>
  <?php if(empty($orders)): ?>
  <div class="empty-state">
    <i class="fas fa-box-open"></i>
    <h3>No Orders Yet</h3>
    <p>Start shopping to see your orders here.</p>
    <a href="index.php" style="display:inline-flex;align-items:center;gap:8px;margin-top:20px;background:var(--text-dark);color:var(--white);padding:12px 24px;border-radius:50px;font-weight:600;font-size:14px"><i class="fas fa-shopping-bag"></i> Shop Now</a>
  </div>
  <?php else: ?>
  <?php foreach($orders as $o): ?>
  <div class="order-card">
    <?php if($o['product_image']): ?>
      <img src="<?= htmlspecialchars($o['product_image']) ?>" class="order-product-img" alt="">
    <?php else: ?>
      <div class="order-product-img" style="display:flex;align-items:center;justify-content:center;color:var(--border)"><i class="fas fa-image" style="font-size:24px"></i></div>
    <?php endif; ?>
    <div class="order-info">
      <div class="order-name"><?= htmlspecialchars($o['product_name']) ?></div>
      <div class="order-meta">
        <span><i class="fas fa-calendar-alt"></i> <?= date('M d, Y', strtotime($o['created_at'])) ?></span>
        <span><i class="fas fa-money-bill-wave"></i> Rs. <?= number_format($o['total_amount']) ?></span>
        <span><i class="fas fa-wallet"></i> Advance: Rs. <?= number_format($o['advance_amount']) ?></span>
        <?php if($o['tracking_number']): ?>
        <span><i class="fas fa-truck"></i> <?= htmlspecialchars($o['tracking_number']) ?></span>
        <?php endif; ?>
      </div>
      <?php
        $steps = ['pending','confirmed','dispatched','delivered'];
        $current = array_search($o['status'], $steps);
      ?>
      <div class="progress-tracker" style="margin-top:14px">
        <?php foreach($steps as $i=>$s): ?>
        <div class="tracker-step">
          <div class="tracker-dot <?= $i<$current?'done':($i===$current?'active':'') ?>">
            <?php if($i<$current): ?><i class="fas fa-check" style="font-size:10px"></i><?php else: ?><?= $i+1 ?><?php endif; ?>
          </div>
          <div class="tracker-label"><?= ucfirst($s) ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="order-status">
      <div class="badge <?= $o['status'] ?>"><?= ucfirst($o['status']) ?></div>
      <div style="margin-top:6px"><span class="badge <?= $o['payment_status'] ?>"><?= ucfirst($o['payment_status']) ?></span></div>
      <?php if($o['payment_status']==='unpaid'): ?>
      <a href="index.php?page=payment&order_id=<?= $o['id'] ?>" style="display:inline-flex;align-items:center;gap:5px;margin-top:10px;background:var(--accent-2);color:var(--white);padding:7px 14px;border-radius:50px;font-size:12px;font-weight:600">
        <i class="fas fa-credit-card"></i> Pay Now
      </a>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php
// ════════════════════════════════════
// PAGE: LOGIN
// ════════════════════════════════════
elseif($page === 'login'):
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h2 class="auth-title">Welcome Back</h2>
    <p class="auth-sub">Sign in to your account to continue shopping.</p>
    <form action="index.php" method="POST">
      <input type="hidden" name="action" value="login">
      <div class="form-group">
        <label>Email Address</label>
        <input type="email" name="email" placeholder="you@example.com" required>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" name="password" placeholder="Your password" required>
      </div>
      <button type="submit" class="btn-primary">
        <i class="fas fa-sign-in-alt"></i> Sign In
      </button>
    </form>
    <div class="auth-footer">Don't have an account? <a href="index.php?page=register">Create one</a></div>
  </div>
</div>

<?php
// ════════════════════════════════════
// PAGE: REGISTER
// ════════════════════════════════════
elseif($page === 'register'):
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h2 class="auth-title">Create Account</h2>
    <p class="auth-sub">Join thousands of happy customers today.</p>
    <form action="index.php" method="POST">
      <input type="hidden" name="action" value="register">
      <div class="form-row">
        <div class="form-group">
          <label>Full Name</label>
          <input type="text" name="name" placeholder="Your name" required>
        </div>
        <div class="form-group">
          <label>Phone</label>
          <input type="text" name="phone" placeholder="03XX-XXXXXXX" required>
        </div>
      </div>
      <div class="form-group">
        <label>Email Address</label>
        <input type="email" name="email" placeholder="you@example.com" required>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" name="password" placeholder="Choose a password" required>
      </div>
      <div class="form-group">
        <label>Default Delivery Address</label>
        <textarea name="address" rows="2" placeholder="Your default address..."></textarea>
      </div>
      <button type="submit" class="btn-primary">
        <i class="fas fa-user-plus"></i> Create Account
      </button>
    </form>
    <div class="auth-footer">Already have an account? <a href="index.php?page=login">Sign in</a></div>
  </div>
</div>
<?php endif; ?>
</main>

<!-- FOOTER -->
<footer class="footer">
  <div class="footer-inner">
    <div class="footer-grid">
      <div class="footer-brand">
        <div class="logo" style="color:var(--white)"><?= htmlspecialchars($site_name) ?><span>.</span></div>
        <p>Your trusted online shopping destination. Quality products, secure payments, and reliable delivery.</p>
      </div>
      <div class="footer-col">
        <h4>Shop</h4>
        <ul>
          <li><a href="index.php">All Products</a></li>
          <?php foreach(array_slice($categories,0,4) as $cat): ?>
          <li><a href="index.php?page=home&category=<?= urlencode($cat['slug']) ?>"><?= htmlspecialchars($cat['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="footer-col">
        <h4>Account</h4>
        <ul>
          <li><a href="index.php?page=login">Login</a></li>
          <li><a href="index.php?page=register">Register</a></li>
          <li><a href="index.php?page=dashboard">My Orders</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h4>Support</h4>
        <ul>
          <li><a href="#">How to Order</a></li>
          <li><a href="#">Payment Guide</a></li>
          <li><a href="#">Return Policy</a></li>
          <li><a href="#">Contact Us</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= htmlspecialchars($site_name) ?>. All rights reserved.</span>
      <span>Built with <i class="fas fa-heart" style="color:#c62828;margin:0 2px"></i> for Pakistan</span>
    </div>
  </div>
</footer>

<script>
function copyNumber(){
  navigator.clipboard.writeText('<?= $easypaisa_num ?>');
  showToast('EasyPaisa number copied!', 'success');
}
function showVerifying(){
  document.getElementById('verifyingOverlay').classList.add('active');
}
function showToast(msg, type='success'){
  const c = document.getElementById('toastContainer');
  const t = document.createElement('div');
  t.className = `toast ${type}`;
  t.innerHTML = `<i class="fas fa-${type==='success'?'check-circle':'exclamation-circle'}"></i> ${msg}`;
  c.appendChild(t);
  setTimeout(()=>t.remove(), 4000);
}
<?php if(isset($_GET['payment']) && $_GET['payment']==='success'): ?>
setTimeout(()=>showToast('Payment verified! Order confirmed.','success'), 500);
<?php endif; ?>
</script>
</body>
</html>
