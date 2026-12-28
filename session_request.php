<?php
// "Ask the customer for a remote session" — opened from the duplicate-activation alert email.
// GET shows what will be sent and a Send button; only the POST sends. (Mail scanners such as
// Outlook Safe Links open links in emails, so a GET must never send anything.)
// Sending also needs a 6-digit code from the authenticator app (the same entry as forms.solidcam.com/licenses/;
// C:/Global/totp.php: each code works once, 10 wrong codes lock it for 15 minutes). Added 28 Dec 2026.
// Links are signed with the secret in C:/wamp64/auth/lm_session_secret.php and expire after 14 days.

require_once __DIR__ . '/../LM/dup_alert.php';
require_once 'C:/Global/totp.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$src  = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$key  = strtoupper(trim((string)($src['key'] ?? '')));
$comp = (string)($src['comp'] ?? '');
$ts   = (string)($src['ts'] ?? '');
$sig  = (string)($src['sig'] ?? '');

$error  = lm_session_check($key, $comp, $ts, $sig);
$result = null;
$info   = [];
$to     = [];
$sent   = null;
$codeError = '';

if ($error === '') {
    $info = lm_key_info($key);
    $log  = lm_session_sent_log();
    $sent = $log[$key . '|' . $comp . '|' . (int)$ts] ?? null;
    $to   = $sent ? $sent['to'] : lm_session_recipients($key, (int)$ts);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$sent && $to) {
        $code = $src['code'] ?? '';
        $code = is_string($code) ? preg_replace('/\s+/', '', $code) : '';
        if ($code === '') {
            $codeError = 'Enter the 6-digit code from your authenticator app.';
        } elseif (totp_check($code) !== true) {
            $codeError = 'Not sent: the code is wrong or was already used. Wait for the next code and try again. After 10 wrong codes, wait 15 minutes.';
        } else {
            $result = lm_send_session_request($key, $comp, (int)$ts);
            $to = $result['to'];
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Remote session request</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #f3f5f8; color: #243247; font: 16px/1.55 Arial, Helvetica, sans-serif; }
  main { max-width: 640px; margin: 40px auto; padding: 32px 36px; background: #fff; border-top: 6px solid #c82c35; border-radius: 8px; box-shadow: 0 6px 28px #172b4d0d; }
  h1 { margin: 0 0 16px; font-size: 24px; color: #172b4d; }
  .row { margin: 4px 0; } .label { color: #536174; display: inline-block; min-width: 90px; }
  .preview { margin: 18px 0; padding: 14px 16px; background: #f7f9fc; border: 1px solid #dce2ea; border-radius: 6px; font-size: 14px; }
  button { padding: 12px 22px; border: 0; border-radius: 5px; background: #155ca2; color: #fff; font-size: 16px; font-weight: bold; cursor: pointer; }
  .code { display: block; width: 180px; margin: 6px 0 16px; padding: 10px 12px; border: 1px solid #b9c4d3; border-radius: 5px; font-size: 22px; letter-spacing: 4px; }
  .ok { padding: 14px 16px; background: #e7f5ea; border: 1px solid #9fd3ab; border-radius: 6px; color: #1e5b2c; }
  .bad { padding: 14px 16px; background: #fdecec; border: 1px solid #f0b4b4; border-radius: 6px; color: #8a1f1f; }
  @media (max-width: 600px) { main { margin: 16px; padding: 24px 18px; } }
</style>
</head>
<body>
<main>
  <h1>Remote session request</h1>
<?php if ($error !== ''): ?>
  <div class="bad">Can't continue: <?= lm_h($error) ?>.</div>
<?php else: ?>
  <div class="row"><span class="label">Customer</span> <b><?= lm_h($info['COMPANY'] ?? '') ?></b></div>
  <div class="row"><span class="label">Key</span> <?= lm_h($key) ?></div>
  <div class="row"><span class="label">To</span> <?= lm_h($to ? implode(', ', $to) : '(no activation email found)') ?></div>
  <div class="row"><span class="label">Copy</span> <?= lm_h(LM_SESSION_BCC) ?></div>

  <?php if ($result !== null): ?>
    <?php if ($result['ok']): ?>
      <div class="ok" style="margin-top:18px">Sent to <?= lm_h(implode(', ', $result['to'])) ?>. You can close this page.</div>
    <?php else: ?>
      <div class="bad" style="margin-top:18px">Not sent: <?= lm_h($result['msg']) ?>.</div>
    <?php endif; ?>
  <?php elseif ($sent): ?>
    <div class="ok" style="margin-top:18px">Already sent on <?= lm_h($sent['at']) ?> to <?= lm_h(implode(', ', $sent['to'])) ?>.</div>
  <?php else: ?>
    <div class="preview">
      <b>Subject:</b> SolidCAM license – remote session<br><br>
      <?= lm_session_email_html($key) ?>
    </div>
    <?php if ($to): ?>
    <form method="post">
      <input type="hidden" name="key" value="<?= lm_h($key) ?>">
      <input type="hidden" name="comp" value="<?= lm_h($comp) ?>">
      <input type="hidden" name="ts" value="<?= lm_h($ts) ?>">
      <input type="hidden" name="sig" value="<?= lm_h($sig) ?>">
      <?php if ($codeError !== ''): ?><div class="bad" style="margin-bottom:14px"><?= lm_h($codeError) ?></div><?php endif; ?>
      <label for="code">Code from your authenticator app (SolidCAM Licenses)</label>
      <input class="code" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required<?= $codeError !== '' ? ' autofocus' : '' ?>>
      <button type="submit">Send to customer</button>
    </form>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
