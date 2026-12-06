<?php
/**
 * Copies the table structure (no data, except the migrations list) of the dev database
 * into the test database. The project's older migrations can't run on an empty database
 * (guest_notes is created twice), so tests start from the dev schema instead.
 *
 * Usage: php tests/Support/clone-schema.php [source_db] [target_db]
 * Then:  DB_DATABASE=bellevie_claude_test php artisan migrate --force
 */
$source = $argv[1] ?? 'bellevie_claude';
$target = $argv[2] ?? 'bellevie_claude_test';

$pdo = new PDO('mysql:host=127.0.0.1;port=3306', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS `$target`");
$pdo->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');

$tables = $pdo->query("SHOW FULL TABLES FROM `$source` WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $create = $pdo->query("SHOW CREATE TABLE `$source`.`$table`")->fetch(PDO::FETCH_NUM)[1];
    $pdo->exec("USE `$target`");
    $pdo->exec($create);
}
$pdo->exec("INSERT INTO `$target`.`migrations` SELECT * FROM `$source`.`migrations`");
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
echo count($tables) . " tables copied to $target\n";
