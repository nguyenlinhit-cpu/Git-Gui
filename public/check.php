<?php

declare(strict_types=1);

use App\Git\GitException;
use App\Git\GitLocator;
use App\Git\GitRunner;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$config = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

// Hàm escape đầu ra HTML.
function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$rows = [];
$error = null;

try {
    $locator = new GitLocator($config);
    $gitPath = $locator->locate();
    $runner = new GitRunner($gitPath, (int) $config['git_timeout']);
    $cwd = getcwd() ?: '.';

    $rows['Đường dẫn git'] = $gitPath;
    $rows['Phiên bản'] = $locator->version();
    $rows['Thư mục hiện tại'] = $cwd;
    $rows['Là repo git?'] = $runner->isRepository($cwd) ? 'Có' : 'Không';
} catch (GitException $ex) {
    $error = $ex->getMessage();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Kiểm tra git</title>
</head>
<body>
    <h1>Kiểm tra git</h1>
    <?php if ($error !== null): ?>
        <pre style="color:#b00"><?= e($error) ?></pre>
    <?php else: ?>
        <table border="1" cellpadding="6">
            <?php foreach ($rows as $label => $value): ?>
                <tr><th align="left"><?= e($label) ?></th><td><?= e($value) ?></td></tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</body>
</html>
