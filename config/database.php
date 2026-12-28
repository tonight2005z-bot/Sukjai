<?php
declare(strict_types=1);

define('DB_HOST', getenv('DB_HOST') ?: 'db.fr-roub1.bengt.wasmernet.com');
define('DB_PORT', getenv('DB_PORT') ?: '20184');
define('DB_NAME', getenv('DB_NAME') ?: 'db_f435951a');
define('DB_USER', getenv('DB_USERNAME') ?: 'user_20d0adc0');
define('DB_PASS', getenv('DB_PASSWORD') ?: 'pw_4mhwtOJGSSwn0G0DeQE20ubXHjofOrvK');

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        // เชื่อมต่อ MySQL Server ก่อน เพื่อสร้าง/อัปเดตฐานข้อมูลอัตโนมัติหากยังไม่มีหรือเป็นเวอร์ชันเก่า
        $rootDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
        $pdo = new PDO($rootDsn, DB_USER, DB_PASS, $options);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            $pdo->exec("SET time_zone = '+07:00'");
        } catch (Throwable $tzEx) {
            // คงการทำงานต่อหากเซิร์ฟเวอร์ไม่รองรับการตั้ง time_zone ระดับ session
        }

        $dbExists = (bool)$pdo->query("SHOW DATABASES LIKE '" . DB_NAME . "'")->fetchColumn();
        $needsSeed = !$dbExists;

        if ($dbExists) {
            $pdo->exec('USE `' . DB_NAME . '`');
            $hasCol = (bool)$pdo->query("SHOW COLUMNS FROM `services` LIKE 'daily_limit'")->fetchColumn();
            if (!$hasCol) {
                $needsSeed = true;
            }
        }

        if ($needsSeed) {
            $schemaPath = __DIR__ . '/../database/schema.sql';
            if (is_file($schemaPath)) {
                $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, '', (int)DB_PORT);
                $mysqli->set_charset('utf8mb4');
                $sql = file_get_contents($schemaPath);
                if ($sql !== false && $mysqli->multi_query($sql)) {
                    while ($mysqli->more_results() && $mysqli->next_result()) {
                        // ล้างผลลัพธ์แต่ละคำสั่ง
                    }
                }
                $mysqli->close();
            }
        }

        $pdo->exec('USE `' . DB_NAME . '`');
        if (function_exists('autoCancelNoShowBookings')) {
            autoCancelNoShowBookings($pdo);
        }
        return $pdo;
    } catch (Throwable $e) {
        http_response_code(500);
        die(
            '<div style="font-family:Prompt,Sarabun,sans-serif;max-width:640px;margin:40px auto;padding:24px;border:1px solid #DCE4EE;background:#FFFFFF;border-top:4px solid #0B2D5C;border-radius:12px;box-shadow:0 4px 16px rgba(11,45,92,0.08);">'
            . '<h3 style="color:#0B2D5C;margin-top:0;">ไม่สามารถเชื่อมต่อฐานข้อมูล MySQL ได้</h3>'
            . '<p style="color:#475569;">กรุณาเปิดโปรแกรม <strong>XAMPP Control Panel</strong> แล้วกดปุ่ม <strong>Start</strong> ที่แถว <strong>MySQL</strong> จากนั้นรีเฟรชหน้านี้อีกครั้ง (ระบบจะสร้างและอัปเดตฐานข้อมูลให้อัตโนมัติ)</p>'
            . '<small style="color:#64748B;">รายละเอียด: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</small>'
            . '</div>'
        );
    }
}
