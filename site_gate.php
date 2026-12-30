<?php
declare(strict_types=1);

require_once __DIR__ . '/config/helpers.php';

$pdo = getPDO();
$settings = getSiteSettings($pdo, true);
$gateEnabled = (int)($settings['site_gate_enabled'] ?? 1) === 1;
$requiredVer = max(1, (int)($settings['site_gate_version'] ?? 1));
$nextSafe = sanitizeSiteGateNextUrl($_GET['next'] ?? ($_POST['next'] ?? ''));

$redirectAfterUnlock = static function () use ($nextSafe): void {
    if ($nextSafe !== '') {
        header('Location: ' . $nextSafe);
        exit;
    }
    redirect('index.php');
};

if (!$gateEnabled) {
    $redirectAfterUnlock();
}

// รองรับการล็อกหน้าเว็บชั่วคราว (เช่น แอดมินกดปุ่มทดสอบหน้าล็อก)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'lock_gate') {
    verifyCsrf();
    unset($_SESSION['site_gate_ver']);
    setFlash('info', 'ล็อกหน้าเว็บไซต์ในเบราว์เซอร์นี้เรียบร้อยแล้ว');
    redirect('site_gate.php');
}

if ((int)($_SESSION['site_gate_ver'] ?? 0) === $requiredVer) {
    $redirectAfterUnlock();
}

$customLogoUrl = siteLogoUrl($pdo, $settings['logo_path'] ?? null);
$appName = (string)($settings['app_name'] ?? 'สุขใจใกล้บ้าน');
$appSubtitle = (string)($settings['app_subtitle'] ?? 'ทต.รังกาใหญ่ อ.พิมาย');
$appFullTitle = (string)($settings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน');
$gateTitle = trim((string)($settings['site_gate_title'] ?? '')) ?: 'จำกัดสิทธิ์การเข้าถึงเว็บไซต์';
$gateMessage = trim((string)($settings['site_gate_message'] ?? '')) ?: 'เว็บไซต์นี้อยู่ระหว่างการจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านสำหรับเข้าชมเว็บไซต์';
$gateHint = trim((string)($settings['site_gate_hint'] ?? ''));

$error = '';
$nowTs = time();
$lockUntil = (int)($_SESSION['site_gate_lock_until'] ?? 0);
$failCount = (int)($_SESSION['site_gate_fail_count'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if ($lockUntil > $nowTs) {
        $waitSec = $lockUntil - $nowTs;
        $error = "กรอกรหัสผ่านผิดหลายครั้ง กรุณารอ {$waitSec} วินาที แล้วลองใหม่อีกครั้ง";
    } else {
        $inputCode = trim((string)($_POST['gate_password'] ?? ''));
        $storedHash = (string)($settings['site_gate_password_hash'] ?? '');
        if ($storedHash === '') {
            $storedHash = password_hash('sukjai-2570', PASSWORD_DEFAULT);
        }

        if ($inputCode !== '' && password_verify($inputCode, $storedHash)) {
            unset($_SESSION['site_gate_fail_count'], $_SESSION['site_gate_lock_until']);
            session_regenerate_id(true);
            $_SESSION['site_gate_ver'] = $requiredVer;
            $redirectAfterUnlock();
        } else {
            $failCount++;
            $_SESSION['site_gate_fail_count'] = $failCount;
            if ($failCount >= 5) {
                $lockUntil = $nowTs + 60;
                $_SESSION['site_gate_lock_until'] = $lockUntil;
                $_SESSION['site_gate_fail_count'] = 0;
                $error = 'กรอกรหัสผ่านไม่ถูกต้องครบ 5 ครั้ง ระบบล็อกชั่วคราว 60 วินาที เพื่อความปลอดภัย';
            } else {
                $remainTries = 5 - $failCount;
                $error = "รหัสผ่านเข้าเว็บไซต์ไม่ถูกต้อง (เหลือโอกาสอีก {$remainTries} ครั้ง)";
            }
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0B2D5C">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= e(baseUrl('assets/img/icon-192.png')) ?>">
    <title><?= e($gateTitle) ?> | <?= e($appFullTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Prompt', sans-serif;
            min-height: 100vh;
            margin: 0;
            background: radial-gradient(circle at top right, rgba(212, 175, 55, 0.2), transparent 45%),
                        linear-gradient(145deg, #071F40 0%, #0B2D5C 52%, #133F7B 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            color: #1E293B;
        }
        .sk-gate-card {
            width: 100%;
            max-width: 460px;
            background: #FFFFFF;
            border-radius: 22px;
            border-top: 5px solid #D4AF37;
            box-shadow: 0 24px 60px rgba(4, 15, 34, 0.45);
            overflow: hidden;
        }
        .sk-gate-brand {
            background: linear-gradient(180deg, #F8FAFC 0%, #FFFFFF 100%);
            border-bottom: 1px solid #E2E8F0;
            padding: 1.5rem 1.75rem 1.25rem;
            text-align: center;
        }
        .sk-gate-logo {
            width: 64px;
            height: 64px;
            object-fit: contain;
            border-radius: 16px;
            background: #FFFFFF;
            padding: 6px;
            box-shadow: 0 6px 18px rgba(11, 45, 92, 0.14);
        }
        .sk-gate-shield {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: linear-gradient(135deg, #0B2D5C, #1D4ED8);
            color: #FDE047;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            box-shadow: 0 10px 24px rgba(11, 45, 92, 0.28);
        }
        .btn-gate-submit {
            background: linear-gradient(135deg, #D4AF37 0%, #B8901F 100%);
            border: none;
            color: #0B2D5C;
            font-weight: 600;
            border-radius: 12px;
            padding: 0.78rem 1.25rem;
            transition: transform 150ms ease, box-shadow 150ms ease;
        }
        .btn-gate-submit:hover, .btn-gate-submit:focus {
            background: linear-gradient(135deg, #E2BE46 0%, #C79D27 100%);
            color: #0B2D5C;
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(212, 175, 55, 0.36);
        }
        .sk-gate-input-wrap .form-control {
            border-radius: 12px 0 0 12px;
            padding: 0.75rem 1rem;
            border-color: #CBD5E1;
            font-family: 'JetBrains Mono', 'Prompt', monospace;
        }
        .sk-gate-input-wrap .form-control:focus {
            border-color: #0B2D5C;
            box-shadow: 0 0 0 0.2rem rgba(11, 45, 92, 0.14);
        }
        .sk-gate-input-wrap .btn-eye {
            border-radius: 0 12px 12px 0;
            border-color: #CBD5E1;
            background: #F8FAFC;
            color: #475569;
        }
    </style>
</head>
<body>
    <main class="sk-gate-card">
        <div class="sk-gate-brand">
            <div class="d-flex justify-content-center align-items-center gap-3 mb-2">
                <?php if ($customLogoUrl): ?>
                    <img src="<?= e($customLogoUrl) ?>" alt="โลโก้ <?= e($appName) ?>" class="sk-gate-logo">
                <?php else: ?>
                    <div class="sk-gate-shield"><i class="bi bi-shield-lock-fill"></i></div>
                <?php endif; ?>
            </div>
            <div class="fw-bold fs-5" style="color:#0B2D5C;"><?= e($appName) ?></div>
            <div class="small text-secondary"><?= e($appSubtitle) ?></div>
        </div>

        <div class="p-4 p-md-4">
            <div class="text-center mb-3">
                <span class="badge rounded-pill px-3 py-2 mb-2" style="background:#EFF6FF;color:#0B2D5C;border:1px solid #BFDBFE;">
                    <i class="bi bi-lock-fill me-1 text-warning"></i>ระบบป้องกันการเข้าถึงเว็บไซต์
                </span>
                <h1 class="h5 fw-bold mb-1" style="color:#0B2D5C;"><?= e($gateTitle) ?></h1>
                <p class="small text-secondary mb-0"><?= e($gateMessage) ?></p>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type'] === 'danger' ? 'danger' : ($flash['type'] === 'info' ? 'info' : 'warning')) ?> py-2 px-3 small rounded-3 mb-3">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger border-0 py-2 px-3 small rounded-3 mb-3" style="background:#FEF2F2;color:#B91C1C;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($gateHint !== ''): ?>
                <div class="p-2 px-3 rounded-3 small mb-3" style="background:#FEFCE8;border:1px solid #FDE68A;color:#854D0E;">
                    <i class="bi bi-info-circle-fill me-1"></i><?= e($gateHint) ?>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= csrfField() ?>
                <input type="hidden" name="next" value="<?= e($nextSafe) ?>">

                <div class="mb-3">
                    <label for="gatePasswordInput" class="form-label small fw-semibold" style="color:#0B2D5C;">
                        รหัสผ่านเข้าเว็บไซต์
                    </label>
                    <div class="input-group sk-gate-input-wrap">
                        <input type="password"
                               id="gatePasswordInput"
                               name="gate_password"
                               class="form-control"
                               placeholder="กรอกรหัสผ่านเข้าชมเว็บไซต์..."
                               required
                               autofocus>
                        <button type="button" class="btn btn-outline-secondary btn-eye" id="toggleGateEye" title="แสดง / ซ่อนรหัสผ่าน">
                            <i class="bi bi-eye" id="toggleGateEyeIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-gate-submit w-100 d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-unlock-fill"></i>
                    <span>ยืนยันรหัสผ่านเข้าสู่เว็บไซต์</span>
                </button>
            </form>

            <div class="text-center mt-3 pt-3 border-top">
                <small class="text-muted" style="font-size:0.76rem;">
                    <?= e($appFullTitle) ?> &bull; ป้องกันข้อมูลส่วนบุคคลและผู้รับบริการ
                </small>
            </div>
        </div>
    </main>

    <script>
        document.getElementById('toggleGateEye')?.addEventListener('click', () => {
            const inp = document.getElementById('gatePasswordInput');
            const ico = document.getElementById('toggleGateEyeIcon');
            if (!inp || !ico) return;
            const show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            ico.classList.toggle('bi-eye', !show);
            ico.classList.toggle('bi-eye-slash', show);
        });
    </script>
</body>
</html>
