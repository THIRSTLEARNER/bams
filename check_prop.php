<?php
$c = require "bamstayex/config.php";
$pdo = new PDO(
    "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset={$c['charset']}",
    $c['username'],
    $c['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$t = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_ASSOC);
foreach ($t as $r) {
    $name = $r['Tables_in_bamstay_onboarding'];
    if (strpos($name, "property") !== false || strpos($name, "cleaning") !== false || 
        strpos($name, "maintenance") !== false || strpos($name, "announcement") !== false ||
        strpos($name, "house_rule") !== false || strpos($name, "tenant_feedback") !== false) {
        echo $name . "\n";
    }
}