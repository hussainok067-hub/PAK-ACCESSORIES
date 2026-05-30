<?php
// ═══════════════════════════════════════════════════════════
// gmail_auth.php — Run this ONCE to get your Refresh Token
// After getting token, DELETE this file from server!
// ═══════════════════════════════════════════════════════════

// Step 1: Fill these from Google Cloud Console
$client_id     = 'YOUR_CLIENT_ID_HERE';
$client_secret = 'YOUR_CLIENT_SECRET_HERE';
$redirect_uri  = 'http://' . $_SERVER['HTTP_HOST'] . '/gmail_auth.php';

// Step 2: If no code yet — redirect to Google login
if(!isset($_GET['code'])){
    $auth_url = 'https://accounts.google.com/o/oauth2/auth?' . http_build_query([
        'client_id'     => $client_id,
        'redirect_uri'  => $redirect_uri,
        'response_type' => 'code',
        'scope'         => 'https://www.googleapis.com/auth/gmail.readonly',
        'access_type'   => 'offline',
        'prompt'        => 'consent',
    ]);
    header('Location: ' . $auth_url);
    exit;
}

// Step 3: Exchange code for tokens
$code = $_GET['code'];
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $code,
        'client_id'     => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri'  => $redirect_uri,
        'grant_type'    => 'authorization_code',
    ]),
    CURLOPT_SSL_VERIFYPEER => false,
]);
$response = curl_exec($ch);
curl_close($ch);
$data = json_decode($response, true);
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Gmail Auth Setup</title>
<style>
  body{font-family:sans-serif;background:#f5f5f5;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
  .box{background:#fff;border-radius:12px;padding:40px;max-width:600px;width:90%;box-shadow:0 4px 20px rgba(0,0,0,.1)}
  h2{margin-bottom:16px;color:#1a1a1a}
  .token-box{background:#1a1a1a;color:#c8a96e;padding:20px;border-radius:8px;font-family:monospace;font-size:13px;word-break:break-all;margin:16px 0}
  .step{background:#e8f5e9;border-left:4px solid #2d7a4f;padding:14px 18px;border-radius:0 8px 8px 0;margin:10px 0;font-size:14px;color:#1b5e20}
  .warn{background:#fff8e1;border-left:4px solid #f57f17;padding:14px 18px;border-radius:0 8px 8px 0;margin:10px 0;font-size:14px;color:#e65100}
  .error{background:#fce4ec;border-left:4px solid #c62828;padding:14px 18px;border-radius:0 8px 8px 0;font-size:14px;color:#c62828}
</style>
</head>
<body>
<div class="box">
  <?php if(!empty($data['refresh_token'])): ?>
    <h2>Gmail Auth Successful!</h2>
    <div class="step">Copy this Refresh Token and paste it in your <strong>db.php</strong> file.</div>
    <div class="token-box"><?= htmlspecialchars($data['refresh_token']) ?></div>
    <div class="step">
      In <strong>db.php</strong>, set:<br><br>
      <code>define('GMAIL_REFRESH_TOKEN', '<?= htmlspecialchars($data['refresh_token']) ?>');</code>
    </div>
    <div class="warn">
      <strong>Important:</strong> Delete this file (gmail_auth.php) from your server immediately after copying the token!
    </div>
  <?php elseif(!empty($data['access_token'])): ?>
    <h2>Partial Success</h2>
    <div class="warn">Access token received but no refresh token. Please go back and try again — make sure you clicked "Allow" on Google consent screen.</div>
    <div class="token-box"><?= htmlspecialchars(json_encode($data, JSON_PRETTY_PRINT)) ?></div>
  <?php else: ?>
    <h2>Something went wrong</h2>
    <div class="error">Could not get tokens. Check your Client ID and Secret.</div>
    <div class="token-box"><?= htmlspecialchars(json_encode($data, JSON_PRETTY_PRINT)) ?></div>
  <?php endif; ?>
</div>
</body>
</html>
