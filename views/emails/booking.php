<!doctype html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $escape($title) ?></title>
</head>
<body style="margin:0;background:#f3f1eb;color:#1a302b;font:16px/1.6 Arial,sans-serif">
<div style="display:none;max-height:0;overflow:hidden"><?= $escape($message) ?></div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f1eb">
<tr><td align="center" style="padding:22px 10px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:white;border-radius:14px;overflow:hidden">
    <tr><td align="center" style="background:#10352c;color:#fff9eb;border-bottom:3px solid #c09c63;padding:22px">
        <div style="font:32px Georgia,serif">Hotel Erdi</div>
        <div style="margin-top:5px;font-size:10px;letter-spacing:4px;color:#ecd19d">LUXURY STAY</div>
    </td></tr>
    <tr><td style="padding:26px 6%;overflow-wrap:anywhere">
        <h1 style="margin:0 0 20px;font:normal 27px/1.25 Georgia,serif;color:#123d32"><?= $escape($title) ?></h1>
        <p style="margin:0 0 10px"><?= $escape($greeting) ?></p>
        <p style="margin:0 0 20px"><?= $escape($message) ?></p>
        <?php if ($reason !== ''): ?>
            <div style="margin-bottom:20px;background:#fcf5ea;border-left:4px solid #b38345;padding:14px 16px;color:#503715">
                <strong><?= $escape($reasonLabel) ?></strong><br>
                <?= nl2br($escape($reason)) ?>
            </div>
        <?php endif; ?>
        <table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f7f4;border-radius:8px;font-size:14px;table-layout:fixed">
            <?php foreach ($rows as $label => $value): ?>
                <tr>
                    <th scope="row" align="left" width="40%" style="font-weight:normal;color:#456055;padding:10px 12px;border-bottom:1px solid #dbe5de"><?= $escape($label) ?></th>
                    <td align="right" style="font-weight:bold;color:#133529;padding:10px 12px;border-bottom:1px solid #dbe5de;word-wrap:break-word"><?= $escape($value) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <p style="margin:22px 0"><?= $escape($help) ?></p>
        <p style="margin:0"><?= $escape($regards) ?><br><strong><?= $escape($team) ?></strong></p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
