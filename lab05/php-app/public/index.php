<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Calculator.php';
require_once __DIR__ . '/../src/StringHelper.php';

use App\Calculator;
use App\StringHelper;

$calculator = new Calculator();
$helper = new StringHelper();

$a = $_GET['a'] ?? '10';
$b = $_GET['b'] ?? '4';
$op = $_GET['op'] ?? 'divide';
$text = $_GET['text'] ?? 'Salut Jenkins și Ansible!';

$operations = [
    'add' => '+',
    'subtract' => '−',
    'multiply' => '×',
    'divide' => '÷',
];

$result = null;
$error = null;

if (!is_numeric($a) || !is_numeric($b)) {
    $error = 'Introduceți două numere.';
} elseif (!isset($operations[$op])) {
    $error = 'Operație necunoscută.';
} else {
    try {
        $result = $calculator->{$op}((float) $a, (float) $b);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}

$version = @file_get_contents(__DIR__ . '/version.txt') ?: 'încă nu a fost făcut deploy';

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PHP App – Calculator (lab05 Marcu Loredana) </title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f6f8; color: #1f2933; margin: 0; padding: 32px 16px; }
        main { max-width: 640px; margin: 0 auto; }
        h1 { margin: 0 0 4px; }
        .sub { color: #616e7c; margin: 0 0 24px; }
        .card { background: #fff; border: 1px solid #d9e2ec; border-radius: 10px; padding: 20px; margin-bottom: 16px; }
        form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        input, select, button { font: inherit; padding: 8px 10px; border: 1px solid #bcccdc; border-radius: 6px; }
        input[type=number] { width: 110px; }
        input[type=text] { flex: 1; min-width: 200px; }
        button { background: #2563eb; color: #fff; border-color: #2563eb; cursor: pointer; }
        .result { font-size: 1.4em; font-weight: 600; margin-top: 14px; }
        .error { color: #b91c1c; margin-top: 14px; }
        table { border-collapse: collapse; width: 100%; margin-top: 14px; }
        td { padding: 6px 0; border-bottom: 1px solid #eef2f6; }
        td:first-child { color: #616e7c; width: 45%; }
        pre { background: #f0f4f8; padding: 10px; border-radius: 6px; margin: 0; white-space: pre-wrap; }
    </style>
</head>
<body>
<main>
    <h1>Calculator PHP</h1>
    <p class="sub">Aplicația din lab05, instalată pe serverul de test cu Jenkins + Ansible.</p>

    <section class="card">
        <h2>Calculator</h2>
        <form method="get">
            <input type="number" step="any" name="a" value="<?= e((string) $a) ?>">
            <select name="op">
                <?php foreach ($operations as $key => $symbol): ?>
                    <option value="<?= $key ?>" <?= $key === $op ? 'selected' : '' ?>><?= $symbol ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" step="any" name="b" value="<?= e((string) $b) ?>">
            <input type="hidden" name="text" value="<?= e($text) ?>">
            <button type="submit">Calculează</button>
        </form>
        <?php if ($error !== null): ?>
            <div class="error"><?= e($error) ?></div>
        <?php else: ?>
            <div class="result"><?= e((string) $a) ?> <?= $operations[$op] ?> <?= e((string) $b) ?> = <?= e((string) $result) ?></div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Text</h2>
        <form method="get">
            <input type="hidden" name="a" value="<?= e((string) $a) ?>">
            <input type="hidden" name="b" value="<?= e((string) $b) ?>">
            <input type="hidden" name="op" value="<?= e($op) ?>">
            <input type="text" name="text" value="<?= e($text) ?>">
            <button type="submit">Analizează</button>
        </form>
        <table>
            <tr><td>Slug</td><td><?= e($helper->slugify($text)) ?></td></tr>
            <tr><td>Număr de cuvinte</td><td><?= $helper->wordCount($text) ?></td></tr>
            <tr><td>Palindrom?</td><td><?= $helper->isPalindrome($text) ? 'da' : 'nu' ?></td></tr>
        </table>
    </section>

    <section class="card">
        <h2>Server</h2>
        <table>
            <tr><td>Versiune PHP</td><td><?= PHP_VERSION ?></td></tr>
            <tr><td>Server web</td><td><?= e($_SERVER['SERVER_SOFTWARE'] ?? 'necunoscut') ?></td></tr>
            <tr><td>Hostname</td><td><?= e(gethostname() ?: '') ?></td></tr>
        </table>
        <p>Ultimul deploy:</p>
        <pre><?= e(trim($version)) ?></pre>
    </section>
</main>
</body>
</html>
